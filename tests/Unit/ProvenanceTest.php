<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Domain\Shared\PromptVersion;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

final class ProvenanceTest extends TestCase
{
    public function test_a_manual_fiche_carries_no_model_and_no_prompt_version(): void
    {
        $p = Provenance::claimed('manual', null, null);
        self::assertSame('manual', $p->origin);
        self::assertNull($p->model);
        self::assertNull($p->promptVersion);
    }

    public function test_a_manual_fiche_that_claims_a_model_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        Provenance::claimed('manual', 'gpt-4o-mini', null);
    }

    public function test_an_ai_fiche_records_its_model_and_a_known_prompt_version(): void
    {
        $p = Provenance::claimed('ai', 'gpt-4o-mini', 'fiche.v1');
        self::assertSame('ai', $p->origin);
        self::assertSame('gpt-4o-mini', $p->model);
        self::assertSame(PromptVersion::Fiche, $p->promptVersion);
    }

    public function test_an_ai_fiche_with_an_unknown_prompt_version_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        Provenance::claimed('ai', 'gpt-4o-mini', 'fiche.v99');
    }

    public function test_an_ai_fiche_without_a_model_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        Provenance::claimed('ai', '  ', 'fiche.v1');
    }

    public function test_an_overlong_model_name_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        Provenance::claimed('ai', str_repeat('m', 101), 'fiche.v1');
    }

    public function test_an_unknown_origin_is_refused(): void
    {
        $this->expectException(\DomainException::class);
        Provenance::claimed('importé', null, null);
    }

    public function test_the_evaluation_prompt_version_is_distinct_from_the_fiche_one(): void
    {
        self::assertSame(PromptVersion::Evaluation, PromptVersion::tryKnown('evaluation.v1'));
        self::assertNotSame(PromptVersion::Fiche, PromptVersion::Evaluation);
    }
}
