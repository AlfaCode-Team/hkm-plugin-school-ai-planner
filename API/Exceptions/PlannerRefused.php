<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\API\Exceptions;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\HttpStatusAware;

/**
 * A request this plugin refuses on purpose, with the HTTP status it means.
 *
 * Implements HttpStatusAware, so the kernel's ErrorStage maps it to its status
 * without a try/catch in every controller. The message is written for the
 * teacher, in French, and never carries a secret, a vendor response body or a
 * pupil's name.
 */
final class PlannerRefused extends \RuntimeException implements HttpStatusAware
{
    private function __construct(
        string $message,
        private readonly int $status,
        public readonly string $reasonCode,
    ) {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        return $this->status;
    }

    public static function unauthenticated(string $message): self
    {
        return new self($message, 401, 'school_ai.unauthenticated');
    }

    public static function forbidden(string $message): self
    {
        return new self($message, 403, 'school_ai.forbidden');
    }

    public static function notFound(string $message): self
    {
        return new self($message, 404, 'school_ai.not_found');
    }

    public static function invalid(string $message): self
    {
        return new self($message, 422, 'school_ai.invalid');
    }

    /** The model answered, but not with something this plugin can store. */
    public static function unusable(string $message): self
    {
        return new self($message, 502, 'school_ai.unusable_reply');
    }
}
