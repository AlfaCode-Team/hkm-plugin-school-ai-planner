<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Models;

/**
 * One préparation model (secondaire, primaire, sciences_eb, maternelle), as a
 * read-only view over its definition in {@see ModelDefinitions}.
 *
 * Legacy source: ai/_fiche_templates.php, elimu_fiche_templates().
 *
 * A field is one key of the stored fiche_json. The ids are the stored contract:
 * the legacy form's ids are reused verbatim wherever the meaning matches, so an
 * existing fiche re-opens with its content in place. Never rename one.
 */
final readonly class FicheModel
{
    /**
     * @param list<string>                                                  $levels      teacher levels allowed to use this model
     * @param list<array{title:string, fields:list<array<string, mixed>>}>  $sections
     */
    private function __construct(
        public string $code,
        public string $label,
        public string $short,
        public array $levels,
        public bool $needsDomaine,
        public array $sections,
    ) {}

    /** @param array<string, mixed> $definition one entry of ModelDefinitions::models() */
    public static function fromDefinition(string $code, array $definition): self
    {
        return new self(
            code:         $code,
            label:        (string) $definition['label'],
            short:        (string) $definition['short'],
            levels:       array_values((array) $definition['levels']),
            needsDomaine: (bool) ($definition['needs_domaine'] ?? false),
            sections:     array_values((array) $definition['sections']),
        );
    }

    /** @return list<array<string, mixed>> every field, in render order */
    public function fields(): array
    {
        $out = [];
        foreach ($this->sections as $section) {
            foreach ($section['fields'] as $field) {
                $out[] = $field;
            }
        }
        return $out;
    }

    /** @return list<string> */
    public function fieldIds(): array
    {
        return array_map(static fn (array $f): string => (string) $f['id'], $this->fields());
    }

        /** A field whose stored value is a list of lines, not a single text. */
    public function isListField(string $id): bool
    {
        foreach ($this->fields() as $field) {
            if ((string) $field['id'] === $id) {
                return ($field['type'] ?? '') === 'list';
            }
        }
        return false;
    }

    /**
     * The fields the model is asked to write. A field marked `ai => false`
     * (date, durée) is kept out of the prompt: the model invents implausible
     * values for them, so the teacher fills them.
     *
     * @return list<array<string, mixed>>
     */
    public function aiFields(): array
    {
        return array_values(array_filter(
            $this->fields(),
            static fn (array $f): bool => ($f['ai'] ?? true) !== false,
        ));
    }
}
