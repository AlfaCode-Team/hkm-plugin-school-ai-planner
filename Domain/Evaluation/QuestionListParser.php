<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Evaluation;

/**
 * Reads the questions a teacher submits for an évaluation.
 *
 * Legacy source: eval_save.php:156-189. The teacher's own edits are
 * not a model reply, so the rules are the legacy's, with two deliberate changes:
 *   - a NEGATIVE point value refuses the save (the legacy stored it);
 *   - a choice question with fewer than two options is downgraded to text, the
 *     same rule the draft path applies (the legacy stored an unusable question).
 * A blank question is dropped, as the legacy did.
 */
final class QuestionListParser
{
    /**
     * @param mixed $raw the decoded `questions` array from the request
     * @return list<Question>
     * @throws \DomainException
     */
    public static function parse(mixed $raw): array
    {
        if (!is_array($raw) || $raw === []) {
            throw new \DomainException('Ajoutez au moins une question.');
        }

        $out = [];
        foreach ($raw as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $text = $entry['question'] ?? $entry['text'] ?? '';
            if (!is_string($text) || trim($text) === '') {
                continue;
            }
            $text = trim($text);

            $type = AnswerType::fromCode(is_string($entry['type'] ?? 'text') ? (string) ($entry['type'] ?? 'text') : 'text');

            $points = $entry['points'] ?? 1;
            if ((!is_int($points) && !is_float($points) && !(is_string($points) && is_numeric($points)))
                || (float) $points < 0) {
                throw new \DomainException('Les points d\'une question doivent être un nombre positif.');
            }
            $pointsCenti = (int) round((float) $points * 100);

            $options = [];
            if ($type->isChoice()) {
                foreach ((array) ($entry['options'] ?? []) as $opt) {
                    $otext = is_array($opt) ? ($opt['texte'] ?? $opt['text'] ?? '') : $opt;
                    $otext = is_string($otext) ? trim($otext) : '';
                    if ($otext === '') {
                        continue;
                    }
                    $correct = is_array($opt) && (bool) ($opt['correcte'] ?? $opt['correct'] ?? false);
                    $options[] = new Option(mb_substr($otext, 0, Option::MAX_LENGTH), $correct);
                }
                if (count($options) < 2) {
                    $type    = AnswerType::Text;
                    $options = [];
                }
            }

            $correction = $entry['correction'] ?? '';
            $correction = is_string($correction) ? trim($correction) : '';

            $out[] = new Question($text, $type, $pointsCenti, $correction, $options);
        }

        if ($out === []) {
            throw new \DomainException('Aucune question valide à enregistrer.');
        }
        return $out;
    }
}
