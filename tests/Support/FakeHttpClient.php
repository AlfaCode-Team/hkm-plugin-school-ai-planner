<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Support;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HttpClientPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HttpClientResponse;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\PendingRequestContract;

/**
 * The FAKE transport under the real OpenAiChatGateway. Nothing is sent anywhere.
 * It records each request, and answers with a scripted response or throws a
 * scripted exception, so the gateway's translation is what is under test.
 */
final class FakeHttpClient implements HttpClientPort
{
    /** @var list<HttpClientResponse|\Throwable> */
    public array $script = [];
    /** @var list<array{method:string, url:string, options:array<string,mixed>}> */
    public array $sent = [];

    public function respond(int $status, string $body, array $headers = []): self
    {
        $this->script[] = new HttpClientResponse($status, $body, $headers);
        return $this;
    }

    public function throws(\Throwable $e): self
    {
        $this->script[] = $e;
        return $this;
    }

    public function request(string $method, string $url, array $options = []): HttpClientResponse
    {
        $this->sent[] = ['method' => $method, 'url' => $url, 'options' => $options];
        if ($this->script === []) {
            throw new \LogicException('FakeHttpClient: no scripted response left.');
        }
        $next = array_shift($this->script);
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return $next;
    }

    public function get(string $url, array $query = []): HttpClientResponse
    {
        return $this->request('GET', $url, ['query' => $query]);
    }

    public function post(string $url, array $data = []): HttpClientResponse
    {
        return $this->request('POST', $url, ['json' => $data]);
    }

    public function put(string $url, array $data = []): HttpClientResponse
    {
        return $this->request('PUT', $url, ['json' => $data]);
    }

    public function patch(string $url, array $data = []): HttpClientResponse
    {
        return $this->request('PATCH', $url, ['json' => $data]);
    }

    public function delete(string $url, array $data = []): HttpClientResponse
    {
        return $this->request('DELETE', $url, ['json' => $data]);
    }

    public function pending(): PendingRequestContract
    {
        throw new \LogicException('FakeHttpClient: the gateway does not use the pending builder.');
    }
}
