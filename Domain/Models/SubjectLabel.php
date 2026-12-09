<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Models;

/**
 * How a subject reads on a fiche, a history card, a PDF header and every
 * derived assessment. One definition, so those places cannot disagree.
 *
 * Legacy source: ai/_fiche_common.php (elimu_fiche_matiere_label) and
 * ai/get_matieres.php (the MAXIMA rule).
 */
final class SubjectLabel
{
    /**
     * "MAXIMA" and "MAXIMA 3" are the cotation buckets the score screens group
     * by, not disciplines. They must never print on a fiche as the subject group.
     */
    public static function groupFor(?string $groupe, ?string $sousTitre): ?string
    {
        $group = trim((string) $groupe);
        if ($group === '' || preg_match('/^MAXIMA(\s+\d+)?$/ui', $group) === 1) {
            $group = trim((string) $sousTitre);
        }
        return $group !== '' ? $group : null;
    }

    /** "Group • Subject", or whichever of the two is present. */
    public static function label(?string $matiere, ?string $groupe): string
    {
        $m = trim((string) $matiere);
        $g = trim((string) $groupe);
        if ($m === '') {
            return $g;
        }
        if ($g === '' || strcasecmp($m, $g) === 0) {
            return $m;
        }
        return $g . ' • ' . $m;
    }
}
