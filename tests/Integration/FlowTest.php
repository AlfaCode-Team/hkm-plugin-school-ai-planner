<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Integration;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\GatewayException;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\API\DTO\DraftEvaluationCommand;
use Plugins\SchoolAiPlanner\API\DTO\DraftFicheCommand;
use Plugins\SchoolAiPlanner\API\DTO\EvaluationCommand;
use Plugins\SchoolAiPlanner\API\DTO\FicheCommand;
use Plugins\SchoolAiPlanner\API\Exceptions\PlannerRefused;
use Plugins\SchoolAiPlanner\Application\Records\DraftEvaluationInput;
use Plugins\SchoolAiPlanner\Application\Records\DraftFicheInput;
use Plugins\SchoolAiPlanner\Application\Records\EvaluationInput;
use Plugins\SchoolAiPlanner\Application\Support\EvaluationPresenter;
use Plugins\SchoolAiPlanner\Application\Records\FicheInput;
use Plugins\SchoolAiPlanner\Domain\Evaluation\QuestionListParser;
use Plugins\SchoolAiPlanner\Domain\Shared\Author;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;
use Plugins\SchoolAiPlanner\Tests\Support\PlannerHarness;

/**
 * Integration over a REAL migrated SQLite database. The model, the book reader
 * and the catalogue are fakes; nothing here reaches the network.
 */
final class FlowTest extends TestCase
{
    private PlannerHarness $h;

    protected function setUp(): void
    {
        $this->h = new PlannerHarness('T-100', 'Secondary');
        $this->h->catalogue
            ->addSubject(10, 'Mathématiques', '7ème année EB', ['T-100'], 1, 'DOMAINE DES SCIENCES')
            ->addSubject(11, 'Physique', '5ème Scientifique', ['T-999'], 2, 'MAXIMA 2', 'Sciences physiques')
            ->addSubject(12, 'Chimie', '5ème Scientifique', [], 2, 'MAXIMA 2', 'Sciences physiques');
        $this->h->books->books[5] = str_repeat('Les fractions représentent une partie d\'un tout. ', 20);
        $this->h->books->readable['T-100'] = [5];
    }

    protected function tearDown(): void
    {
        $this->h->discard();
    }

    private function fiche(array $overrides = []): FicheInput
    {
        $base = [
            'id' => null, 'bookId' => null, 'pageFrom' => null, 'pageTo' => null,
            'niveau' => 'Secondaire', 'classe' => '7ème année EB', 'titre' => 'Les fractions',
            'domaine' => '', 'sousDomaine' => '', 'matiereId' => 10, 'matiere' => '',
            'ficheType' => 'secondaire', 'content' => ['introduction' => 'Rappel.'],
            'provenance' => Provenance::manual(),
        ];
        return new FicheInput(...array_merge($base, $overrides));
    }

    private function countRows(string $table): int
    {
        return (int) $this->h->db->queryOne("SELECT COUNT(*) AS n FROM {$table}")['n'];
    }

    public function test_a_fiche_is_saved_then_updated_in_place_not_duplicated(): void
    {
        $saved = $this->h->fiches->save($this->h->author(), $this->fiche());
        $again = $this->h->fiches->save($this->h->author(), $this->fiche(['id' => $saved->id, 'content' => ['conclusion' => 'Fin.']]));

        self::assertSame($saved->id, $again->id);
        self::assertSame(1, $this->countRows('fiches_saved'), 'an update must not add a row');
        $stored = $this->h->fiches->fiche($this->h->author(), (int) $saved->id);
        self::assertSame('Rappel.', $stored->content['introduction'], 'text from the earlier save is kept');
        self::assertSame('Fin.', $stored->content['conclusion']);
    }

    public function test_the_subject_group_comes_from_the_catalogue_and_a_maxima_bucket_is_never_printed(): void
    {
        $f = $this->h->fiches->save($this->h->author(), $this->fiche(['matiereId' => 10, 'matiere' => 'texte libre']));
        self::assertSame('Mathématiques', $f->matiere, 'the catalogue name wins over the typed text');
        self::assertSame('DOMAINE DES SCIENCES', $f->matiereGroupe);

        $g = $this->h->fiches->save($this->h->author(), $this->fiche([
            'classe' => '5ème Scientifique', 'matiereId' => 11, 'ficheType' => 'secondaire',
        ]));
        self::assertSame('Sciences physiques', $g->matiereGroupe, 'MAXIMA 2 is replaced by the subtitle');
    }

    public function test_a_subject_assigned_to_someone_else_falls_back_to_the_class_list_as_legacy(): void
    {
        // Subject 11 is taught by T-999, not T-100, in a class T-100 teaches.
        $f = $this->h->fiches->save($this->h->author(), $this->fiche([
            'classe' => '5ème Scientifique', 'matiereId' => 11, 'ficheType' => 'secondaire',
        ]));
        self::assertSame(11, $f->matiereId, 'the loose class-pinned fallback still resolves it');
    }

    public function test_a_subject_of_another_class_is_dropped_not_kept(): void
    {
        $f = $this->h->fiches->save($this->h->author(), $this->fiche([
            'classe' => '7ème année EB', 'matiereId' => 11, 'matiere' => 'Physique', 'ficheType' => 'secondaire',
        ]));
        self::assertNull($f->matiereId, 'an id that is not in this class is not kept');
        self::assertSame('Physique', $f->matiere, 'the typed text survives as display only');
        self::assertNull($f->matiereGroupe);
    }

    public function test_a_class_the_teacher_does_not_teach_refuses_the_save_and_writes_nothing(): void
    {
        try {
            $this->h->fiches->save($this->h->author(), $this->fiche(['classe' => '3ème Maternelle']));
            self::fail('expected a refusal');
        } catch (PlannerRefused $e) {
            self::assertSame(403, $e->httpStatus());
        }
        self::assertSame(0, $this->countRows('fiches_saved'));
    }

    public function test_a_model_outside_the_teachers_clearance_is_clamped_on_save(): void
    {
        $f = $this->h->fiches->save($this->h->author(), $this->fiche(['ficheType' => 'maternelle', 'classe' => '7ème année EB', 'matiereId' => null]));
        self::assertSame('sciences_eb', $f->ficheType, 'an EB class defaults to the APC sheet for a secondary teacher');
    }

    public function test_an_ai_origin_survives_a_later_manual_edit_so_the_draft_stays_traceable(): void
    {
        $ai = Provenance::fromModel('gpt-4o-mini', \Plugins\SchoolAiPlanner\Domain\Shared\PromptVersion::Fiche);
        $saved = $this->h->fiches->save($this->h->author(), $this->fiche(['provenance' => $ai]));
        $edited = $this->h->fiches->save($this->h->author(), $this->fiche(['id' => $saved->id, 'provenance' => Provenance::manual()]));

        self::assertSame('ai', $edited->provenance->origin);
        self::assertSame('gpt-4o-mini', $edited->provenance->model);
    }

    public function test_a_guest_cannot_resolve_an_author(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Author::of('');
    }

    public function test_a_teacher_cannot_read_another_teachers_fiche(): void
    {
        $saved = $this->h->fiches->save($this->h->author(), $this->fiche());
        $other = Author::of('T-999');
        $this->expectException(PlannerRefused::class);
        $this->h->fiches->fiche($other, (int) $saved->id);
    }

    public function test_a_draft_fiche_is_returned_for_review_and_is_not_saved(): void
    {
        $this->h->model->reply(json_encode([
            'introduction' => 'Rappel des fractions.',
            'objectifs' => ['Identifier une fraction'],
            'developpement' => 'Étape 1.',
        ], JSON_UNESCAPED_UNICODE));

        $draft = $this->h->drafts->draftFiche($this->h->author(), new DraftFicheInput(
            bookId: 5, pageFrom: 1, pageTo: 3, niveau: 'Secondaire', classe: '7ème année EB',
            titre: 'Les fractions', domaine: '', sousDomaine: '', matiereId: 10, matiere: '', ficheType: 'secondaire',
        ));

        self::assertSame('secondaire', $draft->ficheType);
        self::assertSame(['Identifier une fraction'], $draft->body['objectifs']);
        self::assertSame('ai', $draft->provenance->origin);
        self::assertSame('fake-model-2026', $draft->provenance->model);
        self::assertSame(0, $this->countRows('fiches_saved'), 'a draft is never saved by the draft call');
    }

    public function test_the_model_is_sent_the_book_text_under_the_legacy_temperature_and_timeout(): void
    {
        $this->h->model->reply('{"introduction": "ok"}');
        $this->h->drafts->draftFiche($this->h->author(), new DraftFicheInput(5, 1, 3, 'Secondaire', '7ème année EB', 'Les fractions', '', '', 10, '', 'secondaire'));

        $call = $this->h->model->calls[0];
        self::assertStringContainsString('Les fractions représentent', $call['system']);
        self::assertSame(0.4, $call['temperature']);
        self::assertSame(90, $call['timeout']);
        self::assertSame([5 => 5], [5 => $this->h->books->requests[0]['book']]);
    }

    /** @return array<string, array{0: DraftFicheInput, 1: int}> */
    public static function refusedBeforeTheModel(): array
    {
        $ok = fn (array $o = []): DraftFicheInput => new DraftFicheInput(...array_merge([
            'bookId' => 5, 'pageFrom' => 1, 'pageTo' => 3, 'niveau' => 'Secondaire', 'classe' => '7ème année EB',
            'titre' => 'T', 'domaine' => '', 'sousDomaine' => '', 'matiereId' => 10, 'matiere' => '', 'ficheType' => 'secondaire',
        ], $o));
        return [
            'no book chosen'         => [$ok(['bookId' => null]), 422],
            'class not taught'       => [$ok(['classe' => '3ème Maternelle']), 403],
            'book not readable'      => [$ok(['bookId' => 99]), 404],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('refusedBeforeTheModel')]
    public function test_a_refusal_before_the_model_costs_no_model_call(DraftFicheInput $input, int $status): void
    {
        try {
            $this->h->drafts->draftFiche($this->h->author(), $input);
            self::fail('expected a refusal');
        } catch (PlannerRefused $e) {
            self::assertSame($status, $e->httpStatus());
        }
        self::assertSame([], $this->h->model->calls, 'the vendor was not called');
    }

    public function test_a_page_range_with_too_little_text_is_refused_before_the_model(): void
    {
        $this->h->books->books[6] = 'trop court';
        $this->h->books->readable['T-100'][] = 6;
        try {
            $this->h->drafts->draftFiche($this->h->author(), new DraftFicheInput(6, 1, 1, 'Secondaire', '7ème année EB', 'T', '', '', 10, '', 'secondaire'));
            self::fail('expected a refusal');
        } catch (PlannerRefused $e) {
            self::assertSame(422, $e->httpStatus());
        }
        self::assertSame([], $this->h->model->calls);
    }

    public function test_a_model_reply_that_is_not_json_is_refused_as_unusable(): void
    {
        $this->h->model->reply('Je suis désolé, je ne peux pas.');
        $this->expectException(PlannerRefused::class);
        $this->h->drafts->draftFiche($this->h->author(), new DraftFicheInput(5, 1, 3, 'Secondaire', '7ème année EB', 'T', '', '', 10, '', 'secondaire'));
    }

    public function test_a_model_reply_of_the_wrong_shape_is_refused_as_unusable(): void
    {
        $this->h->model->reply('["un", "deux"]');
        try {
            $this->h->drafts->draftFiche($this->h->author(), new DraftFicheInput(5, 1, 3, 'Secondaire', '7ème année EB', 'T', '', '', 10, '', 'secondaire'));
            self::fail('expected a refusal');
        } catch (PlannerRefused $e) {
            self::assertSame(502, $e->httpStatus());
        }
    }

    public function test_a_gateway_failure_passes_through_untouched_and_saves_nothing(): void
    {
        $this->h->model->fail(new GatewayException('Elimu IA est indisponible.', layer: 'gateway.school_ai.chat'));
        try {
            $this->h->drafts->draftFiche($this->h->author(), new DraftFicheInput(5, 1, 3, 'Secondaire', '7ème année EB', 'T', '', '', 10, '', 'secondaire'));
            self::fail('expected the gateway failure');
        } catch (GatewayException $e) {
            self::assertSame('gateway.school_ai.chat', $e->layer);
        }
        self::assertSame(0, $this->countRows('fiches_saved'));
    }

    private function savedFiche(): int
    {
        return (int) $this->h->fiches->save($this->h->author(), $this->fiche())->id;
    }

    private function evaluationInput(?int $id, int $ficheId, array $questions, string $type = 'interro'): EvaluationInput
    {
        return new EvaluationInput(
            id: $id, ficheId: $ficheId, type: $type, titre: 'Interro 1', consigne: 'Répondez.',
            baremeTotal: 20.0, dureeMinutes: 15, datePrevue: '2026-11-20', status: 'pret',
            questions: QuestionListParser::parse($questions), provenance: Provenance::manual(),
        );
    }

    public function test_an_evaluation_is_saved_read_listed_and_has_a_student_copy_with_no_answer_key(): void
    {
        $ficheId = $this->savedFiche();
        $saved = $this->h->evaluations->save($this->h->author(), $this->evaluationInput(null, $ficheId, [
            ['question' => 'Combien font 2+2 ?', 'type' => 'options', 'points' => 10, 'correction' => 'Quatre',
             'options' => [['texte' => 'Trois', 'correcte' => false], ['texte' => 'Quatre', 'correcte' => true]]],
            ['question' => 'Expliquez.', 'type' => 'text', 'points' => 10, 'correction' => 'Réponse rédigée.'],
        ]));

        $list = $this->h->evaluations->evaluationsOf($this->h->author(), 'interro');
        self::assertCount(1, $list);
        self::assertCount(2, $list[0]->questions);

        $student = EvaluationPresenter::render($this->h->evaluations->evaluation($this->h->author(), (int) $saved->id), EvaluationPresenter::COPY_STUDENT);
        $json = (string) json_encode($student, JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('Réponse rédigée', $json);
        self::assertStringNotContainsString('"correcte"', $json);
        self::assertStringNotContainsString('"correction"', $json);
    }

    public function test_an_update_replaces_the_questions_and_their_choices(): void
    {
        $ficheId = $this->savedFiche();
        $first = $this->h->evaluations->save($this->h->author(), $this->evaluationInput(null, $ficheId, [
            ['question' => 'A', 'type' => 'options', 'points' => 5, 'options' => [['texte' => 'x', 'correcte' => true], ['texte' => 'y']]],
            ['question' => 'B', 'points' => 5],
        ]));
        $this->h->evaluations->save($this->h->author(), $this->evaluationInput((int) $first->id, $ficheId, [
            ['question' => 'Seule', 'points' => 20],
        ]));

        self::assertSame(1, $this->countRows('fiche_evaluation_questions'));
        self::assertSame(0, $this->countRows('fiche_evaluation_options'), 'the old choices went with the old question');
        self::assertSame(1, $this->countRows('fiche_evaluations'), 'an update adds no evaluation row');
    }

    public function test_deleting_an_evaluation_removes_its_questions_and_choices(): void
    {
        $ficheId = $this->savedFiche();
        $e = $this->h->evaluations->save($this->h->author(), $this->evaluationInput(null, $ficheId, [
            ['question' => 'A', 'type' => 'options', 'points' => 5, 'options' => [['texte' => 'x', 'correcte' => true], ['texte' => 'y']]],
            ['question' => 'B', 'points' => 5],
        ]));
        $this->h->evaluations->delete($this->h->author(), (int) $e->id);

        self::assertSame(0, $this->countRows('fiche_evaluations'));
        self::assertSame(0, $this->countRows('fiche_evaluation_questions'));
        self::assertSame(0, $this->countRows('fiche_evaluation_options'));
    }

    public function test_an_evaluation_cannot_be_attached_to_another_teachers_fiche(): void
    {
        $ficheId = $this->savedFiche();
        $intruder = Author::of('T-999');
        $this->expectException(PlannerRefused::class);
        $this->h->evaluations->save($intruder, $this->evaluationInput(null, $ficheId, [['question' => 'Q', 'points' => 1]]));
    }

    public function test_an_evaluation_draft_is_built_from_the_fiche_rescaled_and_not_saved(): void
    {
        $ficheId = $this->savedFiche();
        $this->h->model->reply(json_encode(['titre' => '', 'consigne' => 'Lisez.', 'questions' => [
            ['question' => 'A', 'type' => 'text', 'points' => 1, 'correction' => 'a'],
            ['question' => 'B', 'type' => 'text', 'points' => 1, 'correction' => 'b'],
            ['question' => 'C', 'type' => 'text', 'points' => 1, 'correction' => 'c'],
        ]], JSON_UNESCAPED_UNICODE));

        $draft = $this->h->drafts->draftEvaluation($this->h->author(), new DraftEvaluationInput($ficheId, 'interro', null, null, null, ''));

        self::assertNull($draft->id);
        self::assertSame(1000, array_sum(array_map(static fn ($q): int => $q->pointsCenti, $draft->questions)), "an interro defaults to a barème of 10");
        self::assertSame('evaluation.v1', $draft->provenance->promptVersion?->value);
        self::assertSame(0, $this->countRows('fiche_evaluations'));
    }

    public function test_an_evaluation_draft_of_an_empty_fiche_never_calls_the_model(): void
    {
        $empty = (int) $this->h->fiches->save($this->h->author(), $this->fiche(['content' => []]))->id;
        try {
            $this->h->drafts->draftEvaluation($this->h->author(), new DraftEvaluationInput($empty, 'devoir', null, null, null, ''));
            self::fail('expected a refusal');
        } catch (PlannerRefused $e) {
            self::assertSame(422, $e->httpStatus());
        }
        self::assertSame([], $this->h->model->calls);
    }

    public function test_the_facade_maps_a_save_command_and_presents_the_result(): void
    {
        $facade = $this->h->facade();
        $row = $facade->saveFiche(FicheCommand::fromArray([
            'niveau' => 'Secondaire', 'classe' => '7ème année EB', 'titre' => 'Fractions',
            'matiere_id' => '10', 'fiche_type' => 'sciences_eb', 'fiche_json' => ['introduction' => 'Bonjour'],
        ]));
        self::assertSame('Fractions', $row['titre']);
        self::assertSame('manual', $row['origin']);
        self::assertSame('DOMAINE DES SCIENCES • Mathématiques', $row['matiere_label']);
    }

    public function test_the_facade_refuses_an_ai_claim_with_an_unknown_prompt_as_a_422(): void
    {
        $this->expectException(PlannerRefused::class);
        $this->h->facade()->saveFiche(FicheCommand::fromArray([
            'titre' => 'T', 'classe' => '', 'origin' => 'ai', 'ai_model' => 'x', 'prompt_version' => 'fiche.v99',
        ]));
    }

    public function test_the_facade_deletes_an_evaluation_and_answers_nothing(): void
    {
        $ficheId = $this->savedFiche();
        $e = $this->h->evaluations->save($this->h->author(), $this->evaluationInput(null, $ficheId, [['question' => 'Q', 'points' => 20]]));
        $this->h->facade()->deleteEvaluation((int) $e->id);
        self::assertSame(0, $this->countRows('fiche_evaluations'));
    }

    public function test_the_facade_draft_command_is_read_from_the_request_shape(): void
    {
        $cmd = DraftEvaluationCommand::fromArray(['fiche_id' => '3', 'type' => 'devoir', 'nb_questions' => '8', 'bareme_total' => '20,5']);
        self::assertSame(3, $cmd->ficheId);
        self::assertSame(8, $cmd->questionCount);
        self::assertSame(20.5, $cmd->baremeTotal);
        self::assertSame(DraftFicheCommand::class, DraftFicheCommand::fromArray([])::class);
        self::assertSame(EvaluationCommand::class, EvaluationCommand::fromArray([])::class);
    }

    public function test_the_book_text_sent_to_the_model_is_capped_at_the_legacy_ceiling(): void
    {
        $this->h->books->books[7] = str_repeat('Les fractions représentent une partie. ', 400);
        $this->h->books->readable['T-100'][] = 7;
        $this->h->model->reply('{"introduction": "ok"}');
        $this->h->drafts->draftFiche($this->h->author(), new DraftFicheInput(7, 1, 2, 'Secondaire', '7ème année EB', 'T', '', '', 10, '', 'secondaire'));

        $system = $this->h->model->calls[0]['system'];
        $pageStart = strpos($system, 'CONTENU DU LIVRE :');
        $pageText = substr($system, (int) $pageStart + strlen('CONTENU DU LIVRE :'));
        self::assertLessThanOrEqual(6000, mb_strlen(trim($pageText)));
    }

    public function test_a_failed_evaluation_save_leaves_no_open_transaction_and_rethrows(): void
    {
        $ficheId = (int) $this->h->fiches->save($this->h->author(), $this->fiche())->id;
        $store = new class ($this->h->evaluationsRepo) implements \Plugins\SchoolAiPlanner\Application\Contracts\EvaluationStore {
            public function __construct(private readonly \Plugins\SchoolAiPlanner\Infrastructure\Persistence\EvaluationRepository $inner) {}
            public function find(string $teacherId, int $id): ?\Plugins\SchoolAiPlanner\Application\Records\EvaluationRecord { return $this->inner->find($teacherId, $id); }
            public function list(string $teacherId, \Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationType $type, int $limit): array { return $this->inner->list($teacherId, $type, $limit); }
            public function insert(\Plugins\SchoolAiPlanner\Application\Records\EvaluationRecord $evaluation): int { return $this->inner->insert($evaluation); }
            public function replace(string $teacherId, int $id, \Plugins\SchoolAiPlanner\Application\Records\EvaluationRecord $evaluation): bool { throw new \RuntimeException('disk full'); }
            public function delete(string $teacherId, int $id): bool { return $this->inner->delete($teacherId, $id); }
        };
        $first = $this->h->evaluations->save($this->h->author(), $this->evaluationInput(null, $ficheId, [['question' => 'A', 'points' => 20]]));

        $service = new \Plugins\SchoolAiPlanner\Application\Services\EvaluationService($store, $this->h->fichesRepo, $this->h->tx);
        try {
            $service->save($this->h->author(), $this->evaluationInput((int) $first->id, $ficheId, [['question' => 'B', 'points' => 20]]));
            self::fail('the store failure must reach the caller');
        } catch (\RuntimeException $e) {
            self::assertSame('disk full', $e->getMessage());
        }
        self::assertFalse($this->h->tx->inTransaction(), 'the failed save must have rolled back');
    }

    public function test_an_evaluation_draft_reply_of_the_wrong_shape_is_refused_as_unusable(): void
    {
        $ficheId = $this->savedFiche();
        $this->h->model->reply('{"questions": "une seule question en texte"}');
        try {
            $this->h->drafts->draftEvaluation($this->h->author(), new DraftEvaluationInput($ficheId, 'interro', null, null, null, ''));
            self::fail('expected a refusal');
        } catch (PlannerRefused $e) {
            self::assertSame(502, $e->httpStatus());
        }
        self::assertSame(0, $this->countRows('fiche_evaluations'));
    }

    public function test_another_teacher_cannot_update_a_fiche_they_do_not_own(): void
    {
        $saved = $this->h->fiches->save($this->h->author(), $this->fiche());
        $this->expectException(PlannerRefused::class);
        $this->h->fiches->save(Author::of('T-999'), $this->fiche(['id' => $saved->id, 'content' => ['conclusion' => 'volé']]));
    }

    public function test_a_delete_removes_the_children_even_on_a_connection_that_does_not_enforce_foreign_keys(): void
    {
        $this->h->db->execute('PRAGMA foreign_keys = OFF');
        $ficheId = $this->savedFiche();
        $e = $this->h->evaluations->save($this->h->author(), $this->evaluationInput(null, $ficheId, [
            ['question' => 'A', 'type' => 'options', 'points' => 5, 'options' => [['texte' => 'x', 'correcte' => true], ['texte' => 'y']]],
        ]));
        $this->h->evaluations->delete($this->h->author(), (int) $e->id);

        self::assertSame(0, $this->countRows('fiche_evaluation_questions'), 'no orphan question without the FK cascade');
        self::assertSame(0, $this->countRows('fiche_evaluation_options'), 'no orphan option without the FK cascade');
    }

    public function test_the_repository_refuses_an_update_of_a_row_the_caller_does_not_own(): void
    {
        $saved = $this->h->fiches->save($this->h->author(), $this->fiche(['content' => ['introduction' => 'original']]));
        $tampered = $this->fiche(['id' => $saved->id, 'content' => ['introduction' => 'tampered']]);
        $record = new \Plugins\SchoolAiPlanner\Application\Records\FicheRecord(
            id: $saved->id, teacherId: 'T-999', bookId: null, pageFrom: null, pageTo: null, niveau: '',
            ficheType: 'secondaire', classe: '', matiere: '', matiereId: null, matiereGroupe: null,
            domaine: null, sousDomaine: null, titre: 'x', content: ['introduction' => 'tampered'],
            provenance: \Plugins\SchoolAiPlanner\Domain\Shared\Provenance::manual(),
        );

        self::assertFalse($this->h->fichesRepo->update('T-999', (int) $saved->id, $record));
        self::assertSame('original', $this->h->fiches->fiche($this->h->author(), (int) $saved->id)->content['introduction']);
    }
}
