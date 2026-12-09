<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Records;

/**
 * A model's reply. `content` is UNTRUSTED TEXT: it has not been parsed or
 * shape-checked yet. `model` is the model name this application ASKED for, not
 * whatever the vendor echoes back, so provenance is stable across vendor
 * snapshot names.
 */
final readonly class ModelReply
{
    public function __construct(
        public string $content,
        public string $model,
    ) {}
}
