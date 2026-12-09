<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Infrastructure\Gateway;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\GatewayException;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HttpClientPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\LoggerPort;
use Plugins\SchoolAiPlanner\Application\Contracts\ModelGateway;
use Plugins\SchoolAiPlanner\Application\Records\ModelReply;

/**
 * The OpenAI chat-completions adapter. THE ONLY CODE THAT KNOWS THE VENDOR.
 *
 * Gateway rules, in this layer: the vendor is reached through HttpClientPort and
 * nothing else (no database, no service, no business logic); every failure is
 * translated into a GatewayException; no vendor exception, vendor response body
 * or API key leaves this class.
 *
 * WHAT IS SENT. One system message holding the prompt the application built.
 * For a préparation that is a book's page text plus the teacher's own lesson
 * fields. For an évaluation it is the saved préparation's text. No pupil
 * identifier, name, mark or behaviour note is in either prompt (see docs/PORT.md
 * §4 for the audit and for the residual risk of free text).
 *
 * THE KEY. Held as a promoted constructor property with #[\SensitiveParameter],
 * so a stack trace shows it as redacted. It is never placed in an exception's
 * message or context, and never logged. GatewayTest asserts all three.
 *
 * RETRIES. None. `retry` is zero and this class does not retry: a retry doubles
 * the vendor cost and the teacher's wait for a request that already failed. A
 * timeout is reported once, and the teacher decides whether to try again.
 */
final readonly class OpenAiChatGateway implements ModelGateway
{
    public const LAYER = 'gateway.school_ai.chat';
    public const DEFAULT_BASE_URL = 'https://api.openai.com/v1';
    public const CONNECT_TIMEOUT_SECONDS = 10;

    /** Teacher-facing messages. Generic on purpose: none names the vendor body. */
    private const MESSAGES = [
        'transport'          => "Elimu IA n'a pas répondu à temps. Réessayez dans un instant.",
        'credentials_refused' => "Elimu IA a refusé l'accès. Prévenez l'administrateur.",
        'rate_limited'       => 'Elimu IA est saturé pour le moment. Réessayez dans une minute.',
        'provider_error'     => 'Elimu IA est indisponible pour le moment. Réessayez.',
        'refused'            => "Elimu IA a refusé la demande. Réessayez ou prévenez l'administrateur.",
        'unreadable'         => "Réponse vide ou illisible d'Elimu IA. Réessayez.",
    ];

    public function __construct(
        private HttpClientPort $http,
        #[\SensitiveParameter] private string $apiKey,
        private string $model,
        private string $baseUrl = self::DEFAULT_BASE_URL,
        private ?LoggerPort $logger = null,
    ) {
        if (trim($apiKey) === '') {
            // Names the setting, never its value.
            throw new \InvalidArgumentException('SCHOOL_AI_API_KEY est vide.');
        }
        if (!str_starts_with($baseUrl, 'https://')) {
            throw new \InvalidArgumentException('SCHOOL_AI_BASE_URL doit être une adresse https.');
        }
    }

    public function complete(string $systemPrompt, float $temperature, int $timeoutSeconds): ModelReply
    {
        $url = rtrim($this->baseUrl, '/') . '/chat/completions';

        try {
            $response = $this->http->request('POST', $url, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->apiKey,
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                ],
                'json' => [
                    'model'       => $this->model,
                    'messages'    => [['role' => 'system', 'content' => $systemPrompt]],
                    'temperature' => $temperature,
                ],
                'timeout'         => max(1, $timeoutSeconds),
                'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
                'retry'           => 0,
            ]);
        } catch (\Throwable $e) {
            // The adapter's own message may carry the request headers. It is
            // NOT copied into ours; the cause travels as `previous` only.
            $this->fail('transport', null, $e);
        }

        $status = $response->status();
        if ($status === 401 || $status === 403) {
            $this->fail('credentials_refused', $status);
        }
        if ($status === 429) {
            $this->fail('rate_limited', $status);
        }
        if ($status >= 500) {
            $this->fail('provider_error', $status);
        }
        if (!$response->ok()) {
            $this->fail('refused', $status);
        }

        $body = $response->json();
        if (!is_array($body) || isset($body['error'])) {
            $this->fail('refused', $status);
        }

        $content = $body['choices'][0]['message']['content'] ?? null;
        if (!is_string($content) || trim($content) === '') {
            $this->fail('unreadable', $status);
        }

        return new ModelReply(content: $content, model: $this->model);
    }

    /** @throws GatewayException always */
    private function fail(string $reason, ?int $status, ?\Throwable $previous = null): never
    {
        $this->logger?->warning('school_ai.model_failed', ['reason' => $reason, 'status' => $status]);

        throw new GatewayException(
            self::MESSAGES[$reason],
            layer:    self::LAYER,
            context:  ['reason' => $reason, 'status' => $status],
            previous: $previous,
        );
    }
}
