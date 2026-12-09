<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Domain\Fiche\FicheDraftShape;
use Plugins\SchoolAiPlanner\Domain\Models\ModelCatalogue;

/** A model's reply is untrusted: admitted only in the right shape. */
final class FicheDraftShapeTest extends TestCase
{
    private function model(): \Plugins\SchoolAiPlanner\Domain\Models\FicheModel
    {
        return ModelCatalogue::find('secondaire');
    }

    public function test_a_well_formed_object_is_admitted_with_missing_fields_empty(): void
    {
        $body = FicheDraftShape::validate($this->model(), [
            'introduction' => 'Rappel des fractions.',
            'objectifs'    => ['Calculer une fraction'],
        ]);
        self::assertSame('Rappel des fractions.', $body['introduction']);
        self::assertSame(['Calculer une fraction'], $body['objectifs']);
        self::assertSame('', $body['conclusion'], 'a missing field is returned empty, for the teacher to fill');
        self::assertSame([], $body['savoirs_essentiels'] ?? [], 'a missing list field is returned empty');
    }

    public function test_a_json_list_instead_of_an_object_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        FicheDraftShape::validate($this->model(), ['un', 'deux']);
    }

    public function test_a_scalar_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        FicheDraftShape::validate($this->model(), 'du texte, pas un objet');
    }

    public function test_a_text_field_given_as_a_list_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        FicheDraftShape::validate($this->model(), ['introduction' => ['un', 'deux']]);
    }

    public function test_a_list_field_given_as_a_bare_string_is_refused_not_guessed_at(): void
    {
        $this->expectException(\DomainException::class);
        FicheDraftShape::validate($this->model(), ['objectifs' => 'Un objectif']);
    }

    public function test_a_list_holding_a_non_string_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        FicheDraftShape::validate($this->model(), ['objectifs' => ['ok', ['imbriqué']]]);
    }

    public function test_an_oversized_field_is_refused_not_truncated(): void
    {
        $this->expectException(\DomainException::class);
        FicheDraftShape::validate($this->model(), ['introduction' => str_repeat('a', 8001)]);
    }

    public function test_a_key_the_model_was_not_asked_for_is_dropped(): void
    {
        $body = FicheDraftShape::validate($this->model(), ['introduction' => 'ok', 'clef_inventee' => 'x']);
        self::assertArrayNotHasKey('clef_inventee', $body);
    }

    public function test_a_reply_with_no_content_at_all_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        FicheDraftShape::validate($this->model(), ['introduction' => '   ', 'objectifs' => []]);
    }
}
