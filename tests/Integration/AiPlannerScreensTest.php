<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\API\DTO\EvaluationCommand;
use Plugins\SchoolAiPlanner\API\Exceptions\PlannerRefused;
use Plugins\SchoolAiPlanner\Application\Records\FicheInput;
use Plugins\SchoolAiPlanner\Application\Services\PlannerFacade;
use Plugins\SchoolAiPlanner\Domain\Models\ModelCatalogue;
use Plugins\SchoolAiPlanner\Domain\Shared\Author;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;
use Plugins\SchoolAiPlanner\Infrastructure\Http\Pages\AiPlannerScreens;
use Plugins\SchoolAiPlanner\Tests\Support\PlannerHarness;

/**
 * The page props of the four teacher pages, over a REAL migrated SQLite database.
 *
 * Every sheet and évaluation here is written through the real services (or the
 * facade the API uses), and read back through the same facade. The props are then
 * checked as the browser would receive them, because that is where a leak shows.
 */
final class AiPlannerScreensTest extends TestCase
{
    private PlannerHarness $h;

    protected function setUp(): void
    {
        $this->h = new PlannerHarness('T-100', 'Secondary');
        $this->h->catalogue->addSubject(10, 'Mathématiques', '7ème année EB', ['T-100'], 1, 'DOMAINE DES SCIENCES');
    }

    protected function tearDown(): void
    {
        $this->h->discard();
    }

    /** The facade of a DIFFERENT teacher, over the same database. */
    private function asOther(string $teacherId = 'T-200'): PlannerFacade
    {
        return new PlannerFacade(Author::of($teacherId), $this->h->fiches, $this->h->drafts, $this->h->evaluations, $this->h->subjects);
    }

    private function saveFiche(array $content = ['introduction' => 'Rappel des fractions.'], string $titre = 'Les fractions'): int
    {
        $saved = $this->h->fiches->save($this->h->author(), new FicheInput(
            id: null, bookId: null, pageFrom: 12, pageTo: 14, niveau: 'Secondaire',
            classe: '7ème année EB', titre: $titre, domaine: '', sousDomaine: '', matiereId: 10,
            matiere: '', ficheType: 'secondaire', content: $content, provenance: Provenance::manual(),
        ));
        return (int) $saved->id;
    }

    /** @param list<array<string, mixed>> $questions */
    private function saveEvaluation(array $questions, int $ficheId): int
    {
        $saved = $this->h->facade()->saveEvaluation(EvaluationCommand::fromArray([
            'fiche_id' => $ficheId, 'type' => 'interro', 'titre' => 'Interro 1', 'consigne' => 'Répondez.',
            'bareme_total' => 20, 'duree_minutes' => 15, 'date_prevue' => '2026-11-20', 'status' => 'pret',
            'questions' => $questions,
        ]));
        return (int) $saved['id'];
    }

    private function twoQuestions(): array
    {
        return [
            ['question' => 'Combien font 2+2 ?', 'type' => 'options', 'points' => 10, 'correction' => 'Quatre',
             'options' => [['texte' => 'Trois', 'correcte' => false], ['texte' => 'Quatre', 'correcte' => true]]],
            ['question' => 'Expliquez.', 'type' => 'text', 'points' => 10, 'correction' => 'Réponse rédigée attendue.'],
        ];
    }

    // ── fiches ────────────────────────────────────────────────────────────────

    public function test_the_fiche_list_row_carries_only_the_allowlisted_keys(): void
    {
        $this->saveFiche();
        $props = AiPlannerScreens::fiches($this->h->facade()->fichesOf());

        self::assertCount(1, $props['fiches']);
        self::assertSame(
            ['id', 'titre', 'classe', 'niveau', 'matiere_label', 'type_label', 'created_at'],
            array_keys($props['fiches'][0]),
        );
        self::assertStringNotContainsString('Rappel des fractions', (string) json_encode($props, JSON_UNESCAPED_UNICODE));
        self::assertStringNotContainsString('T-100', (string) json_encode($props, JSON_UNESCAPED_UNICODE));
    }

    public function test_a_teacher_sees_none_of_another_teachers_sheets_in_the_list(): void
    {
        $this->saveFiche();
        $props = AiPlannerScreens::fiches($this->asOther()->fichesOf());

        self::assertSame([], $props['fiches'], 'the list is scoped to the owner in SQL');
        self::assertNull($props['refusal']);
    }

    public function test_another_teachers_sheet_by_id_is_refused_and_leaks_no_text(): void
    {
        $id = $this->saveFiche(['introduction' => 'Texte secret de T-100.']);

        try {
            $this->asOther()->fiche($id);
            self::fail('a foreign id must be refused');
        } catch (PlannerRefused $e) {
            self::assertSame(404, $e->httpStatus());
            $props = AiPlannerScreens::fiche(null, $e->getMessage());
            self::assertNull($props['fiche']);
            self::assertStringNotContainsString('Texte secret', (string) json_encode($props, JSON_UNESCAPED_UNICODE));
        }
    }

    public function test_a_sheet_is_laid_out_by_its_model_sections_with_labels_and_only_filled_fields(): void
    {
        $id   = $this->saveFiche(['introduction' => 'Rappel.', 'date' => '12/11/2026']);
        $view = AiPlannerScreens::fiche($this->h->facade()->fiche($id))['fiche'];

        $labels = [];
        foreach ($view['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                $labels[$field['id']] = $field['label'];
            }
        }
        $model = ModelCatalogue::find('secondaire');
        $intro = $model->fields();
        $introLabel = null;
        foreach ($intro as $f) {
            if ($f['id'] === 'introduction') {
                $introLabel = $f['label'];
            }
        }

        self::assertSame($introLabel, $labels['introduction']);
        self::assertSame('Rappel.', $this->textOf($view, 'introduction'));
        self::assertArrayNotHasKey('materiel', $labels, 'a field the teacher left empty is not shown');
        self::assertSame(12, $view['page_from']);
    }

    public function test_a_stored_field_the_model_does_not_declare_is_shown_last_not_hidden(): void
    {
        // Save keeps only ids some model declares (FicheContent::fromIncoming). A
        // sheet can still hold an id of ANOTHER model, kept by a later switch of model;
        // that text must reach the teacher, under an "autres champs" section.
        $secondaire = ModelCatalogue::find('secondaire')->fieldIds();
        $foreign    = null;
        foreach (ModelCatalogue::all() as $code => $model) {
            if ($code === 'secondaire') {
                continue;
            }
            foreach ($model->fieldIds() as $fieldId) {
                if (!in_array($fieldId, $secondaire, true)) {
                    $foreign = $fieldId;
                    break 2;
                }
            }
        }
        self::assertNotNull($foreign, 'the fixture needs an id that only another model declares');

        $id   = $this->saveFiche(['introduction' => 'Rappel.', $foreign => 'Texte d un autre modèle.']);
        $view = AiPlannerScreens::fiche($this->h->facade()->fiche($id))['fiche'];

        $last = end($view['sections']);
        self::assertSame('Autres champs enregistrés', $last['title']);
        self::assertSame($foreign, $last['fields'][0]['id']);
        self::assertSame('Texte d un autre modèle.', $last['fields'][0]['text']);
    }

    public function test_model_text_reaches_the_page_as_the_same_string_it_was_saved_as(): void
    {
        // The props are data. The page renders them as text; this asserts only that
        // the server does not alter or pre-escape the teacher's or the model's words.
        $payload = '<img src=x onerror="alert(1)"> & "quotes" <b>x</b>';
        $id      = $this->saveFiche(['introduction' => $payload]);
        $view    = AiPlannerScreens::fiche($this->h->facade()->fiche($id))['fiche'];

        self::assertSame($payload, $this->textOf($view, 'introduction'));
    }

    // ── évaluations ───────────────────────────────────────────────────────────

    public function test_the_evaluation_list_row_has_no_questions_and_no_correction(): void
    {
        $ficheId = $this->saveFiche();
        $this->saveEvaluation($this->twoQuestions(), $ficheId);
        $props = AiPlannerScreens::evaluations('interro', $this->h->facade()->evaluationsOf('interro'));

        self::assertCount(1, $props['evaluations']);
        $row = $props['evaluations'][0];
        self::assertSame(2, $row['question_count']);
        self::assertArrayNotHasKey('questions', $row);
        self::assertStringNotContainsString('Réponse rédigée attendue', (string) json_encode($props, JSON_UNESCAPED_UNICODE));
    }

    public function test_the_teacher_copy_carries_the_correction_and_the_answer_key(): void
    {
        $ficheId = $this->saveFiche();
        $id      = $this->saveEvaluation($this->twoQuestions(), $ficheId);
        $props   = AiPlannerScreens::evaluation($this->h->facade()->evaluation($id, 'corrige'), 'corrige');

        $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('Réponse rédigée attendue', $json);
        self::assertStringContainsString('"correcte":true', $json);
    }

    public function test_the_student_copy_carries_no_correction_and_no_answer_key(): void
    {
        $ficheId = $this->saveFiche();
        $id      = $this->saveEvaluation($this->twoQuestions(), $ficheId);
        $props   = AiPlannerScreens::evaluation($this->h->facade()->evaluation($id, 'eleve'), 'eleve');

        $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE);
        self::assertSame('eleve', $props['copie']);
        self::assertStringNotContainsString('Réponse rédigée attendue', $json);
        self::assertStringNotContainsString('"correction"', $json);
        self::assertStringNotContainsString('"correcte"', $json);
        self::assertSame('Combien font 2+2 ?', $props['evaluation']['questions'][0]['question'], 'the question itself is still shown');
    }

    public function test_the_mapper_strips_a_correction_even_if_the_contract_handed_it_over(): void
    {
        $ficheId = $this->saveFiche();
        $id      = $this->saveEvaluation($this->twoQuestions(), $ficheId);
        $teacher = $this->h->facade()->evaluation($id, 'corrige');

        // Defence in depth: the mapper must not trust its input to be student-safe.
        $props = AiPlannerScreens::evaluation($teacher, 'eleve');
        $json  = (string) json_encode($props, JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('Réponse rédigée attendue', $json);
        self::assertStringNotContainsString('"correcte"', $json);
    }

    public function test_a_teacher_sees_none_of_another_teachers_evaluations_in_the_list(): void
    {
        $this->saveEvaluation($this->twoQuestions(), $this->saveFiche());
        $props = AiPlannerScreens::evaluations('interro', $this->asOther()->evaluationsOf('interro'));

        self::assertSame([], $props['evaluations'], 'the evaluation list is scoped to the owner in SQL');
    }

    public function test_another_teachers_evaluation_by_id_is_refused_for_both_copies(): void
    {
        $id = $this->saveEvaluation($this->twoQuestions(), $this->saveFiche());

        foreach (['corrige', 'eleve'] as $copie) {
            try {
                $this->asOther()->evaluation($id, $copie);
                self::fail("a foreign evaluation must be refused ({$copie})");
            } catch (PlannerRefused $e) {
                self::assertSame(404, $e->httpStatus());
                self::assertStringNotContainsString('Combien', $e->getMessage());
            }
        }
    }

    public function test_an_unknown_evaluation_type_is_refused_as_a_page_refusal(): void
    {
        try {
            $this->h->facade()->evaluationsOf('quiz');
            self::fail('an unknown type must be refused');
        } catch (PlannerRefused $e) {
            self::assertSame(422, $e->httpStatus());
            $props = AiPlannerScreens::evaluations('quiz', [], $e->getMessage());
            self::assertSame([], $props['evaluations']);
            self::assertNotNull($props['refusal']);
        }
    }

    public function test_the_type_choices_come_from_the_domain_not_from_the_page(): void
    {
        $props = AiPlannerScreens::evaluations('interro', []);
        self::assertSame(['interro', 'devoir', 'exercice'], array_column($props['types'], 'value'));
    }

    // ── helpers ───────────────────────────────────────────────────────────────

    /** @param array<string, mixed> $view */
    private function textOf(array $view, string $fieldId): ?string
    {
        foreach ($view['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if ($field['id'] === $fieldId) {
                    return $field['text'];
                }
            }
        }
        return null;
    }
}
