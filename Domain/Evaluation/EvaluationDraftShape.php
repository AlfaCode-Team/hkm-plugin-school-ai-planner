<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Evaluation;

/**
 * Admits a model's reply as an évaluation draft, or refuses it.
 *
 * Legacy source: eval_generate.php:150-200. The legacy skipped
 * malformed questions silently; this class refuses a reply that is not the right
 * shape at all, and keeps the legacy's TOLERANCE for the model's naming
 * variations (`question`/`text`, `texte`/`text`, `correcte`/`correct`) because
 * those are deterministic, not guesses.
 *
 * Rules:
 *   - the reply is a JSON OBJECT with a `questions` JSON ARRAY;
 *   - a question that is not an object refuses the whole draft;
 *   - a question with blank text is dropped (the legacy's empty-slot behaviour);
 *   - an unknown answer type is downgraded to `text`;
 *   - a choice question with fewer than two non-blank options is downgraded to
 *     `text`, because it is unusable on paper;
 *   - points must be a non-negative JSON number; a string refuses the draft;
 *   - more than MAX_QUESTIONS questions refuses the draft;
 *   - the points are then rescaled to the barème (see PointScaler).
 */
final class EvaluationDraftShape
{
    public const MAX_QUESTIONS = 40;
    public const MAX_TEXT_CHARS = 4000;

    /**
     * @throws \DomainException when the reply does not have the required shape
     */
    public static function validate(mixed $decoded, int $baremeCenti): EvaluationDraft
    {
        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw new \DomainException('La réponse de l\'IA n\'est pas un objet JSON.');
        }
        $titre    = self::textField($decoded, 'titre');
        $consigne = self::textField($decoded, 'consigne');

        $raw = $decoded['questions'] ?? null;
        if (!is_array($raw) || !array_is_list($raw)) {
            throw new \DomainException('La réponse de l\'IA ne contient pas de liste de questions.');
        }
        if (count($raw) > self::MAX_QUESTIONS) {
            throw new \DomainException('La réponse de l\'IA contient trop de questions.');
        }

        $questions = [];
        $pointsCenti = [];
        foreach ($raw as $entry) {
            if (!is_array($entry) || ($entry !== [] && array_is_list($entry))) {
                throw new \DomainException('Une question de la réponse n\'est pas un objet.');
            }
            $text = self::questionText($entry);
            if ($text === '') {
                continue;
            }

            $type = self::answerType($entry);
            $options = $type->isChoice() ? self::optionsOf($entry) : [];
            if ($type->isChoice() && count($options) < 2) {
                $type    = AnswerType::Text;
                $options = [];
            }

            $pointsCenti[] = self::pointsOf($entry);
            $questions[] = [
                'text'        => $text,
                'type'        => $type,
                'correction'  => self::correctionOf($entry),
                'options'     => $options,
            ];
        }

        if ($questions === []) {
            throw new \DomainException('L\'IA n\'a produit aucune question exploitable.');
        }

        $scaled = PointScaler::scale($pointsCenti, $baremeCenti);

        $out = [];
        foreach ($questions as $i => $q) {
            $out[] = new Question(
                text:        $q['text'],
                type:        $q['type'],
                pointsCenti: $scaled[$i],
                correction:  $q['correction'],
                options:     $q['options'],
            );
        }

        return new EvaluationDraft($titre, $consigne, $out);
    }

    /** @param array<string, mixed> $obj */
    private static function textField(array $obj, string $key): string
    {
        $value = $obj[$key] ?? '';
        if (!is_string($value)) {
            throw new \DomainException("Le champ « {$key} » de la réponse n'est pas un texte.");
        }
        return trim($value);
    }

    /** @param array<string, mixed> $entry */
    private static function questionText(array $entry): string
    {
        $value = $entry['question'] ?? $entry['text'] ?? '';
        if (!is_string($value)) {
            throw new \DomainException('Le texte d\'une question n\'est pas un texte.');
        }
        $text = trim($value);
        if (mb_strlen($text) > self::MAX_TEXT_CHARS) {
            throw new \DomainException('Le texte d\'une question dépasse la longueur admise.');
        }
        return $text;
    }

    /** @param array<string, mixed> $entry */
    private static function answerType(array $entry): AnswerType
    {
        $value = $entry['type'] ?? 'text';
        if (!is_string($value)) {
            throw new \DomainException('Le type d\'une question n\'est pas un texte.');
        }
        return AnswerType::fromCode($value);
    }

    /** @param array<string, mixed> $entry */
    private static function pointsOf(array $entry): int
    {
        $value = $entry['points'] ?? 1;
        if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value) || $value < 0) {
            throw new \DomainException('Les points d\'une question doivent être un nombre positif.');
        }
        return (int) round(((float) $value) * 100);
    }

    /** @param array<string, mixed> $entry */
    private static function correctionOf(array $entry): string
    {
        $value = $entry['correction'] ?? '';
        if (!is_string($value)) {
            throw new \DomainException('La correction d\'une question n\'est pas un texte.');
        }
        $text = trim($value);
        if (mb_strlen($text) > self::MAX_TEXT_CHARS) {
            throw new \DomainException('La correction dépasse la longueur admise.');
        }
        return $text;
    }

    /**
     * @param array<string, mixed> $entry
     * @return list<Option>
     */
    private static function optionsOf(array $entry): array
    {
        $raw = $entry['options'] ?? [];
        if (!is_array($raw)) {
            throw new \DomainException('Les options d\'une question doivent être une liste.');
        }
        $out = [];
        foreach ($raw as $opt) {
            if (is_string($opt)) {
                $text    = trim($opt);
                $correct = false;
            } elseif (is_array($opt)) {
                $t = $opt['texte'] ?? $opt['text'] ?? '';
                $c = $opt['correcte'] ?? $opt['correct'] ?? false;
                if (!is_string($t) || !is_bool($c)) {
                    throw new \DomainException('Une option n\'a pas la forme attendue.');
                }
                $text    = trim($t);
                $correct = $c;
            } else {
                throw new \DomainException('Une option n\'a pas la forme attendue.');
            }
            if ($text === '') {
                continue;
            }
            if (mb_strlen($text) > Option::MAX_LENGTH) {
                throw new \DomainException('Une option dépasse la longueur admise.');
            }
            $out[] = new Option($text, $correct);
        }
        return $out;
    }
}
