<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Fiche;

use Plugins\SchoolAiPlanner\Domain\Models\FicheModel;

/**
 * Admits a model's reply as a préparation body, or refuses it.
 *
 * A model's output is UNTRUSTED INPUT. It is valid JSON or it is refused; it is
 * the right shape or it is refused; nothing the model produced is stored as if
 * this code had written it. Legacy source: generate_fiche.php:191-196,
 * which accepted any array; this class is stricter on purpose.
 *
 * Rules:
 *   - the reply must be a JSON OBJECT (not a list);
 *   - a text field must be a string; a list field must be a JSON array of strings
 *     (a bare string for a list field is refused, not guessed at);
 *   - a single field longer than MAX_FIELD_CHARS is refused, not truncated;
 *   - keys the model is not asked for are DROPPED (the prompt forbade them);
 *   - a missing field is returned empty, for the teacher to fill;
 *   - a reply in which every field is empty is refused as useless.
 */
final class FicheDraftShape
{
    public const MAX_FIELD_CHARS = 8000;
    public const MAX_LIST_ITEM_CHARS = 1000;

    /**
     * @return array<string, string|list<string>> the body, in the model's own shape
     * @throws \DomainException when the reply does not have the required shape
     */
    public static function validate(FicheModel $model, mixed $decoded): array
    {
        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw new \DomainException('La réponse de l\'IA n\'est pas un objet JSON.');
        }

        $body     = [];
        $nonEmpty = 0;

        foreach ($model->aiFields() as $field) {
            $id = (string) $field['id'];
            $raw = $decoded[$id] ?? null;

            if ($model->isListField($id)) {
                $items = self::listOf($id, $raw);
                $body[$id] = $items;
                $nonEmpty += $items === [] ? 0 : 1;
                continue;
            }

            $text = self::textOf($id, $raw);
            $body[$id] = $text;
            $nonEmpty += $text === '' ? 0 : 1;
        }

        if ($nonEmpty === 0) {
            throw new \DomainException('La réponse de l\'IA ne contient aucun contenu.');
        }

        return $body;
    }

    private static function textOf(string $id, mixed $raw): string
    {
        if ($raw === null) {
            return '';
        }
        if (!is_string($raw)) {
            throw new \DomainException("Le champ « {$id} » n'est pas un texte.");
        }
        $text = trim($raw);
        if (mb_strlen($text) > self::MAX_FIELD_CHARS) {
            throw new \DomainException("Le champ « {$id} » dépasse la longueur admise.");
        }
        return $text;
    }

    /** @return list<string> */
    private static function listOf(string $id, mixed $raw): array
    {
        if ($raw === null) {
            return [];
        }
        if (!is_array($raw) || ($raw !== [] && !array_is_list($raw))) {
            throw new \DomainException("Le champ « {$id} » doit être une liste.");
        }
        $items = [];
        foreach ($raw as $item) {
            if (!is_string($item)) {
                throw new \DomainException("Le champ « {$id} » ne contient pas que du texte.");
            }
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            if (mb_strlen($item) > self::MAX_LIST_ITEM_CHARS) {
                throw new \DomainException("Un élément de « {$id} » dépasse la longueur admise.");
            }
            $items[] = $item;
        }
        return $items;
    }
}
