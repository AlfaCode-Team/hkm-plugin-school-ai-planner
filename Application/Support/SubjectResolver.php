<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Support;

use Plugins\SchoolAiPlanner\Application\Contracts\TeachingCatalogue;
use Plugins\SchoolAiPlanner\Domain\Models\SubjectLabel;
use Plugins\SchoolAiPlanner\Domain\Shared\Author;

/**
 * Turns the subject a teacher picked into the real subject of the catalogue,
 * or into nothing.
 *
 * Legacy source: ai/_fiche_common.php (elimu_fiche_resolve_matiere). The strict
 * lookup wants the subject assigned to THIS teacher in THIS class. The loose
 * fallback accepts any subject of the class. The fallback is not an escalation:
 * the class has already been verified as the teacher's, and the match is still
 * pinned to that class. Legacy comment: fiche #29 was written for a class whose
 * assigned subjects did not include the one taught.
 *
 * The subject GROUP is never taken from the request. It names the discipline on
 * a printed sheet, so it only ever comes from the catalogue.
 *
 * Changed from the legacy, deliberately: a subject id with NO class label
 * resolves to nothing. The legacy kept the unverified id.
 */
final readonly class SubjectResolver
{
    public function __construct(private TeachingCatalogue $catalogue) {}

    /**
     * @return array{id: ?int, matiere: string, groupe: ?string}
     */
    public function resolve(Author $author, ?int $subjectId, string $classe, string $typedSubject): array
    {
        $unresolved = ['id' => null, 'matiere' => $typedSubject, 'groupe' => null];

        if ($subjectId === null || $subjectId <= 0 || $classe === '') {
            return $unresolved;
        }

        $subject = $this->catalogue->subject($subjectId, $classe, $author->teacherId)
            ?? $this->catalogue->subject($subjectId, $classe, null);
        if ($subject === null) {
            return $unresolved;
        }

        return [
            'id'      => $subject->id,
            'matiere' => $subject->name,
            'groupe'  => SubjectLabel::groupFor($subject->groupName, $subject->groupSubtitle),
        ];
    }
}
