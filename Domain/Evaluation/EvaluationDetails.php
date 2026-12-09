<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Evaluation;

/**
 * The teacher-entered metadata of an évaluation, validated before it is saved.
 *
 * Legacy source: eval_save.php:43-54. The legacy accepted any barème
 * and duration and silently dropped an invalid date. Here:
 *   - the barème is 0,01 to 9999,99 (the column is DECIMAL(6,2));
 *   - the duration is 1 to 600 minutes;
 *   - an invalid date REFUSES the save rather than being dropped unseen.
 */
final readonly class EvaluationDetails
{
    public const MAX_TITLE = 255;
    public const MAX_BAREME_CENTI = 999999;
    public const MAX_DUREE = 600;

    private function __construct(
        public string $titre,
        public string $consigne,
        public int $baremeCenti,
        public int $dureeMinutes,
        public ?string $datePrevue,
        public EvaluationStatus $status,
    ) {}

    public static function of(
        string $titre,
        string $consigne,
        int $baremeCenti,
        int $dureeMinutes,
        ?string $datePrevue,
        ?string $status,
    ): self {
        $titre = trim($titre);
        if ($titre === '' || mb_strlen($titre) > self::MAX_TITLE) {
            throw new \DomainException('Le titre est obligatoire (255 caractères au plus).');
        }
        if ($baremeCenti < 1 || $baremeCenti > self::MAX_BAREME_CENTI) {
            throw new \DomainException('Le barème doit être compris entre 0,01 et 9999,99.');
        }
        if ($dureeMinutes < 1 || $dureeMinutes > self::MAX_DUREE) {
            throw new \DomainException('La durée doit être comprise entre 1 et 600 minutes.');
        }
        $date = trim((string) $datePrevue);
        if ($date !== '' && !self::isIsoDate($date)) {
            throw new \DomainException('La date prévue doit être au format AAAA-MM-JJ.');
        }

        return new self(
            titre:       $titre,
            consigne:    trim($consigne),
            baremeCenti: $baremeCenti,
            dureeMinutes: $dureeMinutes,
            datePrevue:  $date === '' ? null : $date,
            status:      EvaluationStatus::fromCode($status),
        );
    }

    private static function isIsoDate(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
