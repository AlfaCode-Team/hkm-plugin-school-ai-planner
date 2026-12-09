<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Integration;

use AlfacodeTeam\Ground\Fakes\FakeLogger;
use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\GatewayException;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Infrastructure\Gateway\OpenAiChatGateway;
use Plugins\SchoolAiPlanner\Tests\Support\FakeHttpClient;

/**
 * THE GATEWAY, over a FAKE transport. The vendor is never reached: FakeHttpClient
 * answers from a script. What is under test is the translation the adapter does
 * on each answer, and that the key goes out in the header and nowhere else.
 *
 * The key below is a visibly fake placeholder, not a credential.
 */
final class GatewayTest extends TestCase
{
    private const FAKE_KEY = 'test-only-placeholder-key-0000';

    private FakeHttpClient $http;
    private FakeLogger $logger;

    protected function setUp(): void
    {
        $this->http   = new FakeHttpClient();
        $this->logger = new FakeLogger();
    }

    private function gateway(): OpenAiChatGateway
    {
        return new OpenAiChatGateway($this->http, self::FAKE_KEY, 'gpt-4o-mini', OpenAiChatGateway::DEFAULT_BASE_URL, $this->logger);
    }

    private function completion(string $content): string
    {
        return (string) json_encode(['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]], JSON_UNESCAPED_UNICODE);
    }

    /** Every place a secret could leak to: the message, the context, the log. */
    private function assertNoKeyLeaked(GatewayException $e): void
    {
        $surfaces = $e->getMessage() . ' ' . json_encode($e->context) . ' ' . json_encode($this->logger->records);
        self::assertStringNotContainsString(self::FAKE_KEY, $surfaces);
    }

    public function test_a_good_completion_is_returned_with_the_requested_model_name(): void
    {
        $this->http->respond(200, $this->completion('{"introduction": "ok"}'));

        $reply = $this->gateway()->complete('système', 0.4, 90);

        self::assertSame('{"introduction": "ok"}', $reply->content);
        self::assertSame('gpt-4o-mini', $reply->model, 'provenance names the model asked for, not a vendor snapshot');
    }

    public function test_the_request_is_a_single_system_message_with_timeout_and_no_retry(): void
    {
        $this->http->respond(200, $this->completion('x'));
        $this->gateway()->complete('le prompt', 0.5, 120);

        $sent = $this->http->sent[0];
        self::assertSame('POST', $sent['method']);
        self::assertStringEndsWith('/chat/completions', $sent['url']);
        self::assertSame(120, $sent['options']['timeout']);
        self::assertSame(0, $sent['options']['retry'], 'a retry would double the cost and the wait');
        self::assertSame([['role' => 'system', 'content' => 'le prompt']], $sent['options']['json']['messages']);
        self::assertSame(0.5, $sent['options']['json']['temperature']);
    }

    public function test_the_key_is_sent_in_the_authorization_header_only(): void
    {
        $this->http->respond(200, $this->completion('x'));
        $this->gateway()->complete('p', 0.4, 90);

        $sent = $this->http->sent[0];
        self::assertSame('Bearer ' . self::FAKE_KEY, $sent['options']['headers']['Authorization']);
        self::assertStringNotContainsString(self::FAKE_KEY, $sent['url']);
        self::assertStringNotContainsString(self::FAKE_KEY, (string) json_encode($sent['options']['json']));
    }

    public function test_a_refused_key_is_a_gateway_failure_with_a_generic_message(): void
    {
        foreach ([401, 403] as $status) {
            $this->http->respond($status, '{"error": {"message": "Incorrect API key provided: ' . self::FAKE_KEY . '"}}');
            try {
                $this->gateway()->complete('p', 0.4, 90);
                self::fail('expected a refusal');
            } catch (GatewayException $e) {
                self::assertSame('credentials_refused', $e->context['reason']);
                self::assertSame($status, $e->context['status']);
                $this->assertNoKeyLeaked($e);
            }
        }
    }

    public function test_the_vendor_error_body_is_never_copied_to_the_teacher(): void
    {
        $this->http->respond(400, '{"error": {"message": "secret vendor detail"}}');
        try {
            $this->gateway()->complete('p', 0.4, 90);
            self::fail('expected a refusal');
        } catch (GatewayException $e) {
            self::assertStringNotContainsString('secret vendor detail', $e->getMessage());
            self::assertSame('refused', $e->context['reason']);
        }
    }

    public function test_a_rate_limit_is_its_own_reason(): void
    {
        $this->http->respond(429, '{}');
        try {
            $this->gateway()->complete('p', 0.4, 90);
            self::fail('expected a refusal');
        } catch (GatewayException $e) {
            self::assertSame('rate_limited', $e->context['reason']);
        }
    }

    public function test_a_server_error_is_a_provider_failure(): void
    {
        $this->http->respond(503, 'maintenance');
        try {
            $this->gateway()->complete('p', 0.4, 90);
            self::fail('expected a failure');
        } catch (GatewayException $e) {
            self::assertSame('provider_error', $e->context['reason']);
        }
    }

    public function test_a_transport_exception_that_carries_the_key_is_translated_and_the_key_stays_out(): void
    {
        $vendor = new \RuntimeException('cURL error 28: Operation timed out; header Authorization: Bearer ' . self::FAKE_KEY);
        $this->http->throws($vendor);
        try {
            $this->gateway()->complete('p', 0.4, 90);
            self::fail('expected a translated failure');
        } catch (GatewayException $e) {
            self::assertSame('transport', $e->context['reason']);
            self::assertSame(OpenAiChatGateway::LAYER, $e->layer);
            self::assertSame($vendor, $e->getPrevious(), 'the cause travels as previous, for the error log');
            $this->assertNoKeyLeaked($e);
        }
    }

    public function test_a_body_that_is_not_json_is_refused(): void
    {
        $this->http->respond(200, '<html>maintenance</html>');
        try {
            $this->gateway()->complete('p', 0.4, 90);
            self::fail('expected a failure');
        } catch (GatewayException $e) {
            self::assertSame('refused', $e->context['reason'], 'a non-array body is treated as refused');
        }
    }

    public function test_an_error_object_inside_a_success_status_is_refused(): void
    {
        $this->http->respond(200, '{"error": {"message": "quota"}}');
        try {
            $this->gateway()->complete('p', 0.4, 90);
            self::fail('expected a refusal');
        } catch (GatewayException $e) {
            self::assertSame('refused', $e->context['reason']);
        }
    }

    public function test_an_envelope_without_choices_is_the_wrong_shape(): void
    {
        $this->http->respond(200, '{"id": "x", "object": "chat.completion"}');
        try {
            $this->gateway()->complete('p', 0.4, 90);
            self::fail('expected a failure');
        } catch (GatewayException $e) {
            self::assertSame('unreadable', $e->context['reason']);
        }
    }

    public function test_an_empty_completion_is_unreadable(): void
    {
        $this->http->respond(200, $this->completion('   '));
        try {
            $this->gateway()->complete('p', 0.4, 90);
            self::fail('expected a failure');
        } catch (GatewayException $e) {
            self::assertSame('unreadable', $e->context['reason']);
        }
    }

    public function test_a_content_that_is_not_a_string_is_unreadable(): void
    {
        $this->http->respond(200, '{"choices": [{"message": {"content": ["listé"]}}]}');
        try {
            $this->gateway()->complete('p', 0.4, 90);
            self::fail('expected a failure');
        } catch (GatewayException $e) {
            self::assertSame('unreadable', $e->context['reason']);
        }
    }

    public function test_a_failure_is_logged_with_its_reason_and_status_only(): void
    {
        $this->http->respond(429, '{}');
        try {
            $this->gateway()->complete('p', 0.4, 90);
        } catch (GatewayException) {
        }
        self::assertTrue($this->logger->logged('warning', 'school_ai.model_failed'));
        $context = $this->logger->at('warning')[0]['context'];
        self::assertSame(['reason', 'status'], array_keys($context));
    }

    public function test_an_empty_key_is_refused_at_construction_without_echoing_anything(): void
    {
        try {
            new OpenAiChatGateway($this->http, '   ', 'gpt-4o-mini');
            self::fail('expected a refusal');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('SCHOOL_AI_API_KEY', $e->getMessage());
        }
    }

    public function test_a_plain_http_base_url_is_refused_at_construction(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new OpenAiChatGateway($this->http, self::FAKE_KEY, 'gpt-4o-mini', 'http://modele.example.test/v1');
    }

    public function test_the_key_parameter_is_marked_sensitive_so_a_stack_trace_redacts_it(): void
    {
        $param = (new \ReflectionClass(OpenAiChatGateway::class))->getConstructor()->getParameters()[1];
        self::assertSame('apiKey', $param->getName());
        self::assertNotEmpty($param->getAttributes(\SensitiveParameter::class));
    }

    public function test_a_vendor_error_that_is_not_an_exception_is_still_translated(): void
    {
        $this->http->throws(new \TypeError('vendor fault, not a runtime one'));
        try {
            $this->gateway()->complete('p', 0.4, 90);
            self::fail('expected a translated failure');
        } catch (GatewayException $e) {
            self::assertSame('transport', $e->context['reason']);
            self::assertInstanceOf(\TypeError::class, $e->getPrevious());
        }
    }

    public function test_the_model_name_is_the_one_asked_for_even_when_the_vendor_echoes_another(): void
    {
        $this->http->respond(200, (string) json_encode([
            'model' => 'gpt-4o-mini-2099-01-01',
            'choices' => [['message' => ['content' => '{"a": 1}']]],
        ]));
        self::assertSame('gpt-4o-mini', $this->gateway()->complete('p', 0.4, 90)->model);
    }
}
