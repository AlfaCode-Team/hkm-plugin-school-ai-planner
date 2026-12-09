<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Fiche;

use Plugins\SchoolAiPlanner\Domain\Models\ModelCatalogue;

/**
 * The stored body of a préparation: field id => text.
 *
 * Legacy source: save_fiche.php:88-102 and save_fiche.php:110-113.
 *
 * A list-type field is stored as its lines joined by "\n", as the legacy form
 * did. Unknown keys are dropped, so a request cannot write arbitrary columns
 * into the JSON. Keys the current model does not show are preserved on update,
 * so saving from one model never erases the fields of another.
 */
final class FicheContent
{
    /**
     * Keep only the known field ids, flattening lists to text.
     *
     * @param mixed $incoming the decoded `fiche_json` from the request
     * @return array<string, string>
     */
    public static function fromIncoming(mixed $incoming): array
    {
        if (!is_array($incoming)) {
            return [];
        }
        $allowed = array_flip(ModelCatalogue::allFieldIds());
        $content = [];
        foreach ($incoming as $key => $value) {
            if (!is_string($key) || !isset($allowed[$key])) {
                continue;
            }
            $content[$key] = is_array($value)
                ? implode("\n", array_map(static fn (mixed $v): string => (string) $v, $value))
                : (string) ($value ?? '');
        }
        return $content;
    }

    /**
     * Incoming wins; keys only the existing body has are kept.
     *
     * @param array<string, string> $existing
     * @param array<string, string> $incoming
     * @return array<string, string>
     */
    public static function merge(array $existing, array $incoming): array
    {
        return array_merge($existing, $incoming);
    }
}
