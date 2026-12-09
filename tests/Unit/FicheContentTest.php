<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Domain\Fiche\FicheContent;

final class FicheContentTest extends TestCase
{
    public function test_unknown_keys_are_dropped_so_a_request_cannot_write_arbitrary_fields(): void
    {
        $content = FicheContent::fromIncoming(['introduction' => 'Bonjour', 'porte_derobee' => 'x', 'id' => '999']);
        self::assertSame(['introduction' => 'Bonjour'], $content);
    }

    public function test_a_list_is_stored_as_its_lines(): void
    {
        $content = FicheContent::fromIncoming(['objectifs' => ['Décrire', 'Comparer']]);
        self::assertSame("Décrire\nComparer", $content['objectifs']);
    }

    public function test_merge_keeps_text_only_another_model_has_a_box_for(): void
    {
        $merged = FicheContent::merge(['demarche_eleves' => 'ancien texte', 'introduction' => 'a'], ['introduction' => 'b']);
        self::assertSame(['demarche_eleves' => 'ancien texte', 'introduction' => 'b'], $merged);
    }

    public function test_a_null_value_becomes_the_empty_string(): void
    {
        self::assertSame(['materiel' => ''], FicheContent::fromIncoming(['materiel' => null]));
    }
}
