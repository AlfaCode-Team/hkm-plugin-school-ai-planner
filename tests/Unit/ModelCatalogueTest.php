<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Domain\Models\ModelCatalogue;

final class ModelCatalogueTest extends TestCase
{
    public function test_four_models_and_fifty_eight_field_ids_are_ported(): void
    {
        self::assertSame(['secondaire', 'primaire', 'sciences_eb', 'maternelle'], array_keys(ModelCatalogue::all()));
        $total = 0;
        foreach (ModelCatalogue::all() as $model) {
            $total += count($model->fieldIds());
        }
        self::assertSame(58, $total, "field entries across the four models");
    }

    public function test_field_ids_are_unique_within_each_model(): void
    {
        foreach (ModelCatalogue::all() as $code => $model) {
            $ids = $model->fieldIds();
            self::assertSame($ids, array_values(array_unique($ids)), "duplicate field id in {$code}");
        }
    }

    public function test_teacher_levels_are_matched_by_token(): void
    {
        self::assertSame(['primaire', 'secondaire'], ModelCatalogue::teacherLevels('Primary & Secondary'));
        self::assertSame(['maternelle', 'primaire'], ModelCatalogue::teacherLevels('Maternelle & Primary'));
        self::assertSame(['secondaire'], ModelCatalogue::teacherLevels('Secondaire'));
        self::assertSame([], ModelCatalogue::teacherLevels('Université'));
        self::assertSame([], ModelCatalogue::teacherLevels(null));
    }

    public function test_a_secondary_teacher_may_use_the_secondary_and_apc_models_only(): void
    {
        self::assertSame(['secondaire', 'sciences_eb'], array_keys(ModelCatalogue::allowedFor('Secondary')));
        self::assertSame(['primaire'], array_keys(ModelCatalogue::allowedFor('Primary')));
    }

    public function test_an_unparsed_level_falls_back_to_every_model_on_purpose(): void
    {
        self::assertCount(4, ModelCatalogue::allowedFor(''));
        self::assertCount(4, ModelCatalogue::allowedFor('Niveau inconnu'));
        self::assertTrue(ModelCatalogue::isAllowed('maternelle', 'Niveau inconnu'));
    }

    public function test_an_unknown_model_code_is_the_secondaire_model(): void
    {
        self::assertSame('secondaire', ModelCatalogue::find('n_importe_quoi')->code);
        self::assertSame('secondaire', ModelCatalogue::find(null)->code);
    }

    public function test_default_model_for_an_eb_class_is_the_apc_sheet(): void
    {
        self::assertSame('sciences_eb', ModelCatalogue::defaultFor('7ème année EB', 'Mathématiques', 'Secondary'));
        self::assertSame('sciences_eb', ModelCatalogue::defaultFor('8ème EB', null, 'Secondary'));
    }

    public function test_a_guess_outside_the_teachers_clearance_is_clamped(): void
    {
        // A "3ème maternelle" class would guess maternelle; a secondary-only teacher is not cleared for it.
        self::assertSame('secondaire', ModelCatalogue::defaultFor('3ème maternelle', null, 'Secondary'));
    }

    public function test_default_model_for_a_primary_class(): void
    {
        self::assertSame('primaire', ModelCatalogue::defaultFor('5ème année primaire', null, 'Primary'));
    }

    public function test_level_of_class_uses_the_same_test_as_the_class_endpoints(): void
    {
        self::assertSame('', ModelCatalogue::levelOfClass(''));
        self::assertSame('maternelle', ModelCatalogue::levelOfClass('3ème Maternelle'));
        self::assertSame('primaire', ModelCatalogue::levelOfClass('Primaire 2'));
        self::assertSame('secondaire', ModelCatalogue::levelOfClass('4ème Scientifique'));
    }

    public function test_prompt_shape_leaves_out_the_fields_the_model_must_not_invent(): void
    {
        $shape = ModelCatalogue::promptShape(ModelCatalogue::find('secondaire'));
        self::assertArrayNotHasKey('date', $shape['skeleton']);
        self::assertArrayNotHasKey('duree', $shape['skeleton']);
        self::assertArrayHasKey('introduction', $shape['skeleton']);
        self::assertSame([], $shape['skeleton']['objectifs'], 'a list field is an empty array in the skeleton');
        self::assertSame('', $shape['skeleton']['introduction'], 'a text field is an empty string');
    }

    public function test_only_the_apc_model_needs_a_domaine(): void
    {
        self::assertTrue(ModelCatalogue::find('sciences_eb')->needsDomaine);
        self::assertFalse(ModelCatalogue::find('primaire')->needsDomaine);
    }

    public function test_each_recognised_level_token_selects_a_proper_subset_of_the_models(): void
    {
        // Proves the "no intersection" branch of allowedFor() is unreachable with the shipped definitions.
        foreach (['Maternelle', 'Primary', 'Secondary'] as $level) {
            $allowed = ModelCatalogue::allowedFor($level);
            self::assertNotEmpty($allowed, $level);
            self::assertLessThan(4, count($allowed), $level);
        }
    }
}
