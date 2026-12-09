<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Shared;

/**
 * The teacher a préparation or an évaluation belongs to.
 *
 * Built by the Provider from the kernel's Identity, and it THROWS on a guest:
 * an unattributable fiche has no owner, and nothing in this plugin can answer
 * "whose is this" for it. Ownership is what authorises every read and write.
 */
final readonly class Author
{
    public const MAX_LENGTH = 255;

    private function __construct(public string $teacherId) {}

    public static function of(string $teacherId): self
    {
        $id = trim($teacherId);
        if ($id === '' || mb_strlen($id) > self::MAX_LENGTH) {
            throw new \InvalidArgumentException('Teacher identifier is empty or too long.');
        }
        return new self($id);
    }
}
