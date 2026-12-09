<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Support;

use Plugins\SchoolAiPlanner\Domain\Models\FicheModel;
use Plugins\SchoolAiPlanner\Domain\Models\ModelCatalogue;

/**
 * The prompts, verbatim from the legacy, with their version.
 *
 * Legacy source: generate_fiche.php:151-180 for the préparation and
 * eval_generate.php:95-142 for the évaluation. The French wording is
 * the product, so it is copied; a change to it is a new PROMPT VERSION, never an
 * edit in place (see Domain\Shared\PromptVersion).
 *
 * Legacy behaviour kept: the whole prompt goes in ONE system message, as the
 * legacy did. The legacy never sent a user message.
 */
final class PromptBuilder
{
    public const FICHE_TEMPERATURE = 0.4;
    public const FICHE_TIMEOUT_SECONDS = 90;
    public const EVALUATION_TEMPERATURE = 0.5;
    public const EVALUATION_TIMEOUT_SECONDS = 120;

    /** Same ceiling the legacy used on the book text sent to the model. */
    public const MAX_BOOK_CHARS = 6000;
    /** Same ceiling the legacy used on the lesson text sent to the model. */
    public const MAX_LESSON_CHARS = 9000;

    public static function fiche(
        FicheModel $model,
        string $niveau,
        string $classe,
        string $matiereLabel,
        string $domaine,
        string $sousDomaine,
        string $titre,
        string $pagesText,
    ): string {
        $shape = ModelCatalogue::promptShape($model);
        $skeleton = (string) json_encode(
            $shape['skeleton'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
        $hints = implode("\n", $shape['hints']);
        $modelLabel = $model->label;

        // Domaine / Sous-domaine are described only on the APC model. Feeding
        // them to a primaire prompt invites a taxonomy the sheet cannot print.
        $domaineBlock = '';
        if ($model->needsDomaine) {
            $domaineBlock = "Domaine d'apprentissage : " . ($domaine !== '' ? $domaine : '(non précisé)') . "\n"
                          . 'Sous-domaine : ' . ($sousDomaine !== '' ? $sousDomaine : '(non précisé)') . "\n";
        }

        return <<<PROMPT
Tu es un inspecteur pédagogique du Ministère de l'Enseignement Primaire, Secondaire et Technique de la République Démocratique du Congo.
Tu rédiges une fiche de préparation selon le modèle : {$modelLabel}.

RÈGLES ABSOLUES :
- Réponds UNIQUEMENT par un JSON valide, sans aucun texte avant ni après.
- Utilise des guillemets doubles.
- Respecte EXACTEMENT les clés du format ci-dessous : n'en ajoute aucune, n'en retire aucune.
- Remplis CHAQUE champ. Aucun champ vide. Écris plusieurs phrases quand le champ le demande.
- Si le contenu du livre ne suffit pas, complète avec des contenus pédagogiques plausibles et conformes au programme national congolais.
- Rédige en français, dans le registre d'une fiche officielle, prêt à être recopié tel quel par l'enseignant.
- Adapte le vocabulaire au niveau réel des élèves de cette classe.
- Si le contenu contient des formules mathématiques, ignore les symboles mal extraits et concentre-toi sur les explications pédagogiques textuelles.
- Les champs de type liste sont des tableaux JSON de chaînes.

FORMAT JSON EXIGÉ :
{$skeleton}

SIGNIFICATION DE CHAQUE CHAMP :
{$hints}

CONTEXTE DE LA LEÇON :
Niveau : {$niveau}
Classe : {$classe}
Matière : {$matiereLabel}
{$domaineBlock}Titre de la leçon : {$titre}

CONTENU DU LIVRE :
{$pagesText}
PROMPT;
    }

    public static function evaluation(
        string $typeBrief,
        string $typeLabel,
        int $questionCount,
        string $baremeText,
        int $duree,
        string $niveau,
        string $classe,
        string $matiereLabel,
        string $domaineLine,
        string $titre,
        string $instructions,
        string $lessonText,
    ): string {
        $extraLine = $instructions !== ''
            ? "\nCONSIGNE SUPPLÉMENTAIRE DE L'ENSEIGNANT (prioritaire) :\n" . $instructions . "\n"
            : '';

        return <<<PROMPT
Tu es un enseignant expérimenté de la République Démocratique du Congo qui prépare {$typeBrief}.

RÈGLES ABSOLUES :
- Réponds UNIQUEMENT par un JSON valide, sans aucun texte avant ni après.
- Utilise des guillemets doubles.
- Respecte EXACTEMENT ce format :

{
  "titre": "",
  "consigne": "",
  "questions": [
    {
      "question": "",
      "type": "text|options|checkboxes|vrai_faux|numerique",
      "points": 0,
      "correction": "",
      "options": [{"texte": "", "correcte": false}]
    }
  ]
}

- Produis EXACTEMENT {$questionCount} questions.
- La somme des "points" doit faire EXACTEMENT {$baremeText}.
- "options" n'est rempli que pour les types "options" (une seule bonne réponse),
  "checkboxes" (plusieurs bonnes réponses) et "vrai_faux" (exactement deux
  options : "Vrai" et "Faux"). Pour "text" et "numerique", mets [].
- "correction" contient la réponse attendue, rédigée pour l'enseignant. Ne la
  laisse JAMAIS vide, même pour une question ouverte.
- Varie les types de questions. N'utilise pas le même type partout.
- Les questions portent UNIQUEMENT sur le contenu de la leçon ci-dessous.
  N'invente aucune notion qui n'y figure pas.
- Rédige en français correct, dans un registre scolaire, prêt à être photocopié.
- "consigne" est l'instruction lue par l'élève en haut de la feuille
  (durée, barème, ce qui est demandé).
{$extraLine}
CONTEXTE :
Niveau : {$niveau}
Classe : {$classe}
Matière : {$matiereLabel}
{$domaineLine}Leçon : {$titre}
Type d'évaluation : {$typeLabel}
Durée prévue : {$duree} minutes
Barème total : {$baremeText} points

CONTENU DE LA LEÇON PRÉPARÉE PAR L'ENSEIGNANT :
{$lessonText}
PROMPT;
    }
}
