<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Support;

use Plugins\SchoolAiPlanner\Application\Records\FicheRecord;
use Plugins\SchoolAiPlanner\Domain\Models\ModelCatalogue;
use Plugins\SchoolAiPlanner\Domain\Models\SubjectLabel;

/**
 * The array a client receives for a préparation.
 *
 * Legacy source: get_fiche.php:64-85 and ai/get_historique.php.
 * Field ids inside `content` are the stored contract, returned unchanged.
 */
final class FichePresenter
{
    /** @return array<string, mixed> */
    public static function summary(FicheRecord $f): array
    {
        $model = ModelCatalogue::find($f->ficheType);
        return [
            'id'            => (int) $f->id,
            'titre'         => $f->titre !== '' ? $f->titre : 'Sans titre',
            'classe'        => $f->classe,
            'niveau'        => $f->niveau,
            'matiere'       => $f->matiere,
            'matiere_label' => SubjectLabel::label($f->matiere, $f->matiereGroupe),
            'fiche_type'    => $model->code,
            'type_label'    => $model->short,
            'domaine'       => (string) $f->domaine,
            'sous_domaine'  => (string) $f->sousDomaine,
            'created_at'    => (string) $f->createdAt,
        ];
    }

    /** @return array<string, mixed> */
    public static function full(FicheRecord $f): array
    {
        $model = ModelCatalogue::find($f->ficheType);
        return self::summary($f) + [
            'matiere_id'     => $f->matiereId,
            'matiere_groupe' => (string) $f->matiereGroupe,
            'type_label'     => $model->label,
            'book_id'        => $f->bookId,
            'page_from'      => $f->pageFrom,
            'page_to'        => $f->pageTo,
            'origin'         => $f->provenance->origin,
            'ai_model'       => $f->provenance->model,
            'prompt_version' => $f->provenance->promptVersion?->value,
            'content'        => $f->content,
        ];
    }
}
