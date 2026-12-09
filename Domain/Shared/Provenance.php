<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Shared;

/**
 * Where a saved artefact's content came from: typed by the teacher, or drafted
 * by the external model and then reviewed.
 *
 * INVARIANT: an AI-origin artefact carries a model name and a KNOWN prompt
 * version; a manual one carries neither. The model name is the value the
 * service reports, never a free value invented here.
 *
 * LIMITATION, stated in docs/PORT.md: the save request echoes provenance back
 * from the browser. The server can check it is well-formed and names a known
 * prompt; it cannot prove the teacher did not edit the claim.
 */
final readonly class Provenance
{
    public const MAX_MODEL_LENGTH = 100;

    private function __construct(
        public string $origin,
        public ?string $model,
        public ?PromptVersion $promptVersion,
    ) {}

    public static function manual(): self
    {
        return new self('manual', null, null);
    }

    public static function fromModel(string $model, PromptVersion $promptVersion): self
    {
        return new self('ai', self::cleanModel($model), $promptVersion);
    }

    /**
     * Admit a client's claim, or refuse it.
     *
     * @throws \DomainException
     */
    public static function claimed(?string $origin, ?string $model, ?string $promptVersion): self
    {
        $origin = trim((string) ($origin ?? 'manual'));
        if ($origin === 'manual') {
            if (trim((string) $model) !== '' || trim((string) $promptVersion) !== '') {
                throw new \DomainException('Une fiche saisie à la main ne porte ni modèle ni version de prompt.');
            }
            return self::manual();
        }
        if ($origin !== 'ai') {
            throw new \DomainException('Origine du contenu inconnue.');
        }
        $version = PromptVersion::tryKnown($promptVersion);
        if ($version === null) {
            throw new \DomainException('Version de prompt inconnue.');
        }
        return self::fromModel(self::cleanModel((string) $model), $version);
    }

    private static function cleanModel(string $model): string
    {
        $m = trim($model);
        if ($m === '' || mb_strlen($m) > self::MAX_MODEL_LENGTH) {
            throw new \DomainException('Nom de modèle absent ou trop long.');
        }
        return $m;
    }
}
