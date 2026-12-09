<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Infrastructure\Defaults;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\GatewayException;
use Plugins\SchoolAiPlanner\Application\Contracts\TeachingCatalogue;
use Plugins\SchoolAiPlanner\Application\Records\CatalogueSubject;

/**
 * The default TeachingCatalogue. It REFUSES every call.
 *
 * Fail closed, by construction: a deployment that has not wired the school's
 * catalogue cannot prepare a fiche for a class nobody checked, and cannot
 * attach a subject nobody verified. The refusal says which binding is missing,
 * so the boot log names the fix. Replace it in the project's Provider by binding
 * a real adapter (docs/PORT.md §7 has a reference adapter over the legacy tables).
 */
final class UnwiredTeachingCatalogue implements TeachingCatalogue
{
    public function teacherLevel(string $teacherId): ?string
    {
        throw $this->refuse();
    }

    public function mayTeachClass(string $teacherId, string $classLabel): bool
    {
        throw $this->refuse();
    }

    public function subject(int $subjectId, string $classLabel, ?string $teacherId): ?CatalogueSubject
    {
        throw $this->refuse();
    }

    public function subjectsOfClass(string $classLabel, ?string $teacherId): array
    {
        throw $this->refuse();
    }

    private function refuse(): GatewayException
    {
        return new GatewayException(
            'Le catalogue des classes et des matières n\'est pas branché sur ce serveur.',
            layer: 'school_ai.teaching_catalogue',
        );
    }
}
