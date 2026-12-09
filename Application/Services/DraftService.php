<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Services;

use Plugins\SchoolAiPlanner\API\Exceptions\PlannerRefused;
use Plugins\SchoolAiPlanner\Application\Contracts\BookPages;
use Plugins\SchoolAiPlanner\Application\Contracts\FicheStore;
use Plugins\SchoolAiPlanner\Application\Contracts\ModelGateway;
use Plugins\SchoolAiPlanner\Application\Records\DraftEvaluationInput;
use Plugins\SchoolAiPlanner\Application\Records\DraftFicheInput;
use Plugins\SchoolAiPlanner\Application\Records\EvaluationRecord;
use Plugins\SchoolAiPlanner\Application\Records\FicheDraft;
use Plugins\SchoolAiPlanner\Application\Support\EvaluationPresenter;
use Plugins\SchoolAiPlanner\Application\Support\ModelJson;
use Plugins\SchoolAiPlanner\Application\Support\PromptBuilder;
use Plugins\SchoolAiPlanner\Application\Support\SubjectResolver;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationDraftShape;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationDetails;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationStatus;
use Plugins\SchoolAiPlanner\Domain\Evaluation\EvaluationType;
use Plugins\SchoolAiPlanner\Domain\Fiche\FicheDraftShape;
use Plugins\SchoolAiPlanner\Domain\Models\ModelCatalogue;
use Plugins\SchoolAiPlanner\Domain\Models\SubjectLabel;
use Plugins\SchoolAiPlanner\Domain\Shared\Author;
use Plugins\SchoolAiPlanner\Domain\Shared\PromptVersion;
use Plugins\SchoolAiPlanner\Domain\Shared\Provenance;

/**
 * The two model calls: a préparation drafted from a book's pages, and an
 * évaluation drafted from a saved préparation.
 *
 * Legacy source: ai/generate_fiche.php and ai/eval_generate.php.
 *
 * THE CONTRACT THE TEACHER SEES. A draft is NEVER saved here. It is returned for
 * review, and the teacher's save is a second, separate request. The model cannot
 * write to the store, and a draft the teacher abandons leaves no row.
 *
 * EVERY CHECK THAT DOES NOT NEED THE MODEL RUNS BEFORE THE MODEL. The class
 * check, the subject check, the page-range check, the minimum-content check and
 * the ownership check are all done first, so a refused request costs no model
 * call and sends nothing to the vendor.
 */
final readonly class DraftService
{
    public const MIN_BOOK_CHARS = 30;
    public const MIN_QUESTIONS = 3;
    public const MAX_QUESTIONS = 20;

    public function __construct(
        private FicheService $fiches,
        private FicheStore $store,
        private BookPages $books,
        private SubjectResolver $subjects,
        private ModelGateway $model,
    ) {}

    public function draftFiche(Author $author, DraftFicheInput $in): FicheDraft
    {
        if ($in->bookId === null || $in->pageFrom === null || $in->pageTo === null) {
            throw PlannerRefused::invalid('Veuillez sélectionner le livre et les pages.');
        }

        $level    = $this->fiches->levelOf($author);
        $this->fiches->assertClass($author, $in->classe);
        $ficheType = $this->fiches->typeFor($in->ficheType, $in->classe, $in->matiere, $level);
        $subject   = $this->subjects->resolve($author, $in->matiereId, $in->classe, $in->matiere);

        $raw = $this->books->excerpt($author->teacherId, $in->bookId, $in->pageFrom, $in->pageTo)
            ?? throw PlannerRefused::notFound('Livre introuvable');

        $text = $this->cleanBookText($raw);

        $model = ModelCatalogue::find($ficheType);
        $prompt = PromptBuilder::fiche(
            model:        $model,
            niveau:       trim($in->niveau),
            classe:       trim($in->classe),
            matiereLabel: SubjectLabel::label($subject['matiere'], $subject['groupe']),
            domaine:      $in->domaine,
            sousDomaine:  $in->sousDomaine,
            titre:        trim($in->titre),
            pagesText:    $text,
        );

        $reply = $this->model->complete(
            $prompt,
            PromptBuilder::FICHE_TEMPERATURE,
            PromptBuilder::FICHE_TIMEOUT_SECONDS,
        );

        $decoded = ModelJson::decode($reply->content)
            ?? throw PlannerRefused::unusable("La réponse de l'IA n'est pas exploitable. Réessayez.");
        try {
            $body = FicheDraftShape::validate($model, $decoded);
        } catch (\DomainException $e) {
            throw PlannerRefused::unusable($e->getMessage() . ' Réessayez.');
        }

        return new FicheDraft(
            ficheType:     $model->code,
            matiere:       $subject['matiere'],
            matiereId:     $subject['id'],
            matiereGroupe: $subject['groupe'],
            body:          $body,
            provenance:    Provenance::fromModel($reply->model, PromptVersion::Fiche),
        );
    }

    /**
     * A draft évaluation, built from the saved fiche and never from the book.
     *
     * The teacher already decided what the lesson covers when writing the fiche;
     * an assessment drawn from the raw manual drifts onto material never taught.
     */
    public function draftEvaluation(Author $author, DraftEvaluationInput $in): EvaluationRecord
    {
        $type = EvaluationType::tryKnown($in->type)
            ?? throw PlannerRefused::invalid("Type d'évaluation inconnu.");
        if ($in->ficheId <= 0) {
            throw PlannerRefused::invalid("Choisissez d'abord une préparation.");
        }

        $fiche = $this->store->find($author->teacherId, $in->ficheId)
            ?? throw PlannerRefused::notFound('Fiche introuvable.');
        $model = ModelCatalogue::find($fiche->ficheType);

        $count = max(self::MIN_QUESTIONS, min(self::MAX_QUESTIONS, $in->questionCount ?? $type->defaultQuestionCount()));
        $baremeTotal = $in->baremeTotal ?? (float) $type->defaultBareme();
        $baremeCenti = (int) round($baremeTotal * 100);
        $duree       = $in->dureeMinutes ?? $type->defaultDurationMinutes();
        if ($baremeCenti < 1 || $baremeCenti > EvaluationDetails::MAX_BAREME_CENTI) {
            throw PlannerRefused::invalid('Le barème doit être compris entre 0,01 et 9999,99.');
        }
        if ($duree < 1 || $duree > EvaluationDetails::MAX_DUREE) {
            throw PlannerRefused::invalid('La durée doit être comprise entre 1 et 600 minutes.');
        }

        $lessonText = $this->lessonText($model, $fiche->content);
        if ($lessonText === '') {
            throw PlannerRefused::invalid('Cette préparation est encore vide — remplissez-la avant de générer une évaluation.');
        }
        if (mb_strlen($lessonText) > PromptBuilder::MAX_LESSON_CHARS) {
            $lessonText = mb_substr($lessonText, 0, PromptBuilder::MAX_LESSON_CHARS);
        }

        $matiereLabel = SubjectLabel::label($fiche->matiere, $fiche->matiereGroupe);
        $domaineLine  = '';
        if ($model->needsDomaine) {
            $domaineLine = 'Domaine : ' . (string) $fiche->domaine . "\n"
                         . 'Sous-domaine : ' . (string) $fiche->sousDomaine . "\n";
        }

        $prompt = PromptBuilder::evaluation(
            typeBrief:     $type->brief(),
            typeLabel:     $type->label(),
            questionCount: $count,
            baremeText:    (string) EvaluationPresenter::points($baremeCenti),
            duree:         $duree,
            niveau:        $fiche->niveau,
            classe:        $fiche->classe,
            matiereLabel:  $matiereLabel,
            domaineLine:   $domaineLine,
            titre:         $fiche->titre,
            instructions:  trim($in->instructions),
            lessonText:    $lessonText,
        );

        $reply = $this->model->complete(
            $prompt,
            PromptBuilder::EVALUATION_TEMPERATURE,
            PromptBuilder::EVALUATION_TIMEOUT_SECONDS,
        );

        $decoded = ModelJson::decode($reply->content)
            ?? throw PlannerRefused::unusable("La réponse de l'IA n'est pas exploitable. Réessayez.");
        try {
            $draft = EvaluationDraftShape::validate($decoded, $baremeCenti);
        } catch (\DomainException $e) {
            throw PlannerRefused::unusable($e->getMessage() . ' Réessayez.');
        }

        return new EvaluationRecord(
            id:             null,
            ficheId:        $in->ficheId,
            teacherId:      $author->teacherId,
            type:           $type,
            titre:          $draft->titre !== '' ? $draft->titre : $type->label() . ' — ' . $fiche->titre,
            classe:         $fiche->classe,
            matiere:        $fiche->matiere,
            matiereGroupe:  (string) $fiche->matiereGroupe,
            consigne:       $draft->consigne,
            baremeCenti:    $baremeCenti,
            dureeMinutes:   $duree,
            datePrevue:     null,
            status:         EvaluationStatus::Brouillon,
            provenance:     Provenance::fromModel($reply->model, PromptVersion::Evaluation),
            questions:      $draft->questions,
        );
    }

    /**
     * Strips control characters, collapses runs of spaces, caps the length.
     *
     * Legacy: generate_fiche.php:123-132. Two deliberate changes: an
     * invalid UTF-8 page is refused rather than becoming an empty string (the
     * legacy's preg_replace returned null there), and the cap is in characters,
     * not bytes, so it cannot cut a multi-byte letter in half.
     */
    private function cleanBookText(string $raw): string
    {
        $clean = preg_replace('/[^\P{C}\n]+/u', '', $raw);
        if ($clean === null) {
            throw PlannerRefused::invalid('Contenu illisible dans les pages choisies.');
        }
        $clean = trim((string) preg_replace('/\s{3,}/', ' ', $clean));
        if (mb_strlen($clean) < self::MIN_BOOK_CHARS) {
            throw PlannerRefused::invalid('Contenu insuffisant dans les pages choisies.');
        }
        return mb_strlen($clean) > PromptBuilder::MAX_BOOK_CHARS
            ? mb_substr($clean, 0, PromptBuilder::MAX_BOOK_CHARS)
            : $clean;
    }

    /**
     * The lesson as the teacher wrote it, one labelled block per filled field.
     *
     * @param array<string, string> $content
     */
    private function lessonText(\Plugins\SchoolAiPlanner\Domain\Models\FicheModel $model, array $content): string
    {
        $blocks = [];
        foreach ($model->fields() as $field) {
            $id    = (string) $field['id'];
            $value = trim((string) ($content[$id] ?? ''));
            if ($value === '') {
                continue;
            }
            $blocks[] = $field['label'] . " :\n" . $value;
        }
        return implode("\n\n", $blocks);
    }
}
