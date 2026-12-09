<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Support;

use Plugins\SchoolAiPlanner\Application\Contracts\ModelGateway;
use Plugins\SchoolAiPlanner\Application\Records\ModelReply;

/**
 * A FAKE model. No network, ever. It answers from a script, records every prompt
 * it was given, and can be told to throw, so each refusal path is reproducible.
 */
final class FakeModelGateway implements ModelGateway
{
    /** @var list<string|\Throwable> scripted replies, consumed in order */
    public array $script = [];
    /** @var list<array{system:string, temperature:float, timeout:int}> */
    public array $calls = [];
    public string $model = 'fake-model-2026';

    public function reply(string $content): self
    {
        $this->script[] = $content;
        return $this;
    }

    public function fail(\Throwable $e): self
    {
        $this->script[] = $e;
        return $this;
    }

    public function complete(string $systemPrompt, float $temperature, int $timeoutSeconds): ModelReply
    {
        $this->calls[] = ['system' => $systemPrompt, 'temperature' => $temperature, 'timeout' => $timeoutSeconds];
        if ($this->script === []) {
            throw new \LogicException('FakeModelGateway: no scripted reply left.');
        }
        $next = array_shift($this->script);
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return new ModelReply($next, $this->model);
    }
}
