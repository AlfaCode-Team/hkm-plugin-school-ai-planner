<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Domain\Models;

/*
 * Wording and field ids copied from the LEGACY sources by a one-off export:
 *   ai/_fiche_templates.php  -> elimu_fiche_templates(), elimu_eb_domaines()
 *   ai/_fiche_common.php     -> elimu_eval_types()
 * Field ids are a CONTRACT: they are the keys of stored fiche_json. Never rename
 * one; add a new id instead. The exporter lives outside this repository.
 */

final class ModelDefinitions
{
    /**
     * @return array<string, array{label:string, short:string, description:string, levels:list<string>, needs_domaine?:bool, sections:list<array{title:string, fields:list<array<string, mixed>>}>}>
     */
    public static function models(): array
    {
        return [
            'secondaire' => [
                'label' => 'Secondaire / Humanités',
                'short' => 'Secondaire',
                'icon' => 'fa-solid fa-flask-vial',
                'description' => 'Fiche de préparation classique — déroulement en introduction, développement, conclusion.',
                'levels' => [
                    'secondaire',
                ],
                'sections' => [
                    [
                        'title' => 'Informations générales',
                        'fields' => [
                            [
                                'id' => 'date',
                                'label' => 'Date',
                                'type' => 'text',
                                'placeholder' => 'jj/mm/aaaa',
                                'ai' => false,
                            ],
                            [
                                'id' => 'duree',
                                'label' => 'Durée (minutes)',
                                'type' => 'text',
                                'placeholder' => 'Ex : 45',
                                'ai' => false,
                            ],
                            [
                                'id' => 'materiel',
                                'label' => 'Matériel',
                                'type' => 'text',
                                'placeholder' => 'Tableau, craies, livres…',
                                'hint' => 'Matériel didactique concret et disponible en RDC.',
                            ],
                            [
                                'id' => 'references',
                                'label' => 'Références',
                                'type' => 'text',
                                'placeholder' => 'Manuel page X, guide pédagogique…',
                                'hint' => 'Cite le manuel et les pages utilisées.',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Objectifs et prérequis',
                        'fields' => [
                            [
                                'id' => 'objectifs',
                                'label' => 'Objectifs pédagogiques',
                                'type' => 'list',
                                'placeholder' => 'Un objectif par ligne…',
                                'hint' => '3 à 5 objectifs, chacun commençant par un verbe d\'action observable.',
                            ],
                            [
                                'id' => 'competences',
                                'label' => 'Compétences',
                                'type' => 'textarea',
                                'placeholder' => 'Les compétences visées…',
                            ],
                            [
                                'id' => 'prerequis',
                                'label' => 'Prérequis',
                                'type' => 'textarea',
                                'placeholder' => 'Ce que l\'élève doit déjà savoir…',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Activités pédagogiques',
                        'fields' => [
                            [
                                'id' => 'activites_enseignant',
                                'label' => 'Activités de l\'enseignant',
                                'type' => 'textarea',
                                'placeholder' => 'Ce que fait l\'enseignant…',
                            ],
                            [
                                'id' => 'activites_eleves',
                                'label' => 'Activités des élèves',
                                'type' => 'textarea',
                                'placeholder' => 'Ce que font les élèves…',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Déroulement de la leçon',
                        'fields' => [
                            [
                                'id' => 'introduction',
                                'label' => 'Introduction',
                                'type' => 'textarea',
                                'placeholder' => 'Phase d\'introduction…',
                                'hint' => 'Rappel, mise en situation, annonce du sujet.',
                            ],
                            [
                                'id' => 'developpement',
                                'label' => 'Développement',
                                'type' => 'textarea',
                                'placeholder' => 'Explication et exercices…',
                                'hint' => 'Le développement DE LA LEÇON, étape par étape, avec les notions à écrire au tableau.',
                            ],
                            [
                                'id' => 'conclusion',
                                'label' => 'Conclusion',
                                'type' => 'textarea',
                                'placeholder' => 'Synthèse et clôture…',
                            ],
                            [
                                'id' => 'evaluation',
                                'label' => 'Évaluation',
                                'type' => 'textarea',
                                'placeholder' => 'Méthodes d\'évaluation…',
                                'hint' => 'Questions précises posées en fin de leçon.',
                            ],
                            [
                                'id' => 'revision',
                                'label' => 'Sujet de révision',
                                'type' => 'textarea',
                                'placeholder' => 'Sujet de révision…',
                            ],
                            [
                                'id' => 'exploitation',
                                'label' => 'Sujet d\'exploitation',
                                'type' => 'textarea',
                                'placeholder' => 'Sujet d\'exploitation…',
                            ],
                        ],
                    ],
                ],
            ],
            'primaire' => [
                'label' => 'Primaire',
                'short' => 'Primaire',
                'icon' => 'fa-solid fa-child-reaching',
                'description' => 'Fiche du primaire — OPO et déroulement Révision, Motivation, Analyse, Synthèse, Application.',
                'levels' => [
                    'primaire',
                ],
                'sections' => [
                    [
                        'title' => 'Identification pédagogique',
                        'fields' => [
                            [
                                'id' => 'branche',
                                'label' => 'Branche',
                                'type' => 'text',
                                'placeholder' => 'Ex : Français — Lecture',
                                'hint' => 'La branche exacte, dérivée de la matière choisie.',
                            ],
                            [
                                'id' => 'sous_matiere',
                                'label' => 'Sous-matière',
                                'type' => 'text',
                                'placeholder' => 'Ex : Conjugaison',
                            ],
                            [
                                'id' => 'opo',
                                'label' => 'Objectif Pédagogique Opérationnel (OPO)',
                                'type' => 'textarea',
                                'placeholder' => 'À l\'issue de la leçon, l\'élève sera capable de…',
                                'hint' => 'UNE seule phrase, commençant par "À l\'issue de la leçon, l\'élève sera capable de…", avec un verbe observable et une condition de réussite.',
                            ],
                            [
                                'id' => 'prerequis',
                                'label' => 'Prérequis',
                                'type' => 'textarea',
                                'placeholder' => 'Ce que l\'élève sait déjà…',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Informations générales',
                        'fields' => [
                            [
                                'id' => 'date',
                                'label' => 'Date',
                                'type' => 'text',
                                'placeholder' => 'jj/mm/aaaa',
                                'ai' => false,
                            ],
                            [
                                'id' => 'duree',
                                'label' => 'Durée (minutes)',
                                'type' => 'text',
                                'placeholder' => 'Ex : 30',
                                'ai' => false,
                            ],
                            [
                                'id' => 'materiel',
                                'label' => 'Matériel didactique',
                                'type' => 'text',
                                'placeholder' => 'Ardoises, images, objets concrets…',
                                'hint' => 'Matériel simple, concret et manipulable par un enfant.',
                            ],
                            [
                                'id' => 'references',
                                'label' => 'Références',
                                'type' => 'text',
                                'placeholder' => 'Manuel page X…',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Déroulement de la leçon',
                        'fields' => [
                            [
                                'id' => 'revision',
                                'label' => 'Révision / Rappel',
                                'type' => 'textarea',
                                'placeholder' => 'Questions de rappel sur la leçon précédente…',
                                'hint' => '2 ou 3 questions de rappel, formulées telles qu\'on les pose à voix haute.',
                            ],
                            [
                                'id' => 'motivation',
                                'label' => 'Motivation',
                                'type' => 'textarea',
                                'placeholder' => 'Histoire, devinette, objet présenté…',
                                'hint' => 'Une accroche concrète et courte adaptée à l\'âge des élèves.',
                            ],
                            [
                                'id' => 'analyse',
                                'label' => 'Analyse',
                                'type' => 'textarea',
                                'placeholder' => 'Observation, découverte, questionnement…',
                                'hint' => 'Le coeur de la leçon en étapes numérotées: ce que le maître demande et ce que les élèves découvrent.',
                            ],
                            [
                                'id' => 'synthese',
                                'label' => 'Synthèse',
                                'type' => 'textarea',
                                'placeholder' => 'Le résumé à copier au tableau…',
                                'hint' => 'Le résumé EXACT à écrire au tableau, court, en phrases simples.',
                            ],
                            [
                                'id' => 'application',
                                'label' => 'Application',
                                'type' => 'textarea',
                                'placeholder' => 'Exercices faits en classe…',
                                'hint' => '2 ou 3 exercices d\'application avec leur consigne.',
                            ],
                            [
                                'id' => 'evaluation',
                                'label' => 'Évaluation',
                                'type' => 'textarea',
                                'placeholder' => 'Comment vérifier l\'atteinte de l\'OPO…',
                            ],
                            [
                                'id' => 'devoir',
                                'label' => 'Devoir à domicile',
                                'type' => 'textarea',
                                'placeholder' => 'Travail à faire à la maison…',
                            ],
                        ],
                    ],
                ],
            ],
            'sciences_eb' => [
                'label' => 'Sciences / Éducation de Base (APC)',
                'short' => 'Sciences • EB',
                'icon' => 'fa-solid fa-microscope',
                'description' => 'Approche Par les Compétences — Domaine, Sous-domaine, Compétence de Vie Courante, situation significative.',
                'levels' => [
                    'secondaire',
                ],
                'needs_domaine' => true,
                'sections' => [
                    [
                        'title' => 'Compétence et savoirs',
                        'fields' => [
                            [
                                'id' => 'competence_vie_courante',
                                'label' => 'Compétence de Vie Courante (CVC)',
                                'type' => 'textarea',
                                'placeholder' => 'La compétence de vie courante visée…',
                                'hint' => 'La CVC telle que le programme national la formule pour ce sous-domaine.',
                            ],
                            [
                                'id' => 'competence_specifique',
                                'label' => 'Compétence spécifique',
                                'type' => 'textarea',
                                'placeholder' => 'La compétence travaillée dans cette leçon…',
                            ],
                            [
                                'id' => 'savoirs_essentiels',
                                'label' => 'Savoirs essentiels',
                                'type' => 'list',
                                'placeholder' => 'Un savoir essentiel par ligne…',
                                'hint' => 'Les savoirs essentiels du programme, un par ligne, formulés comme dans le guide.',
                            ],
                            [
                                'id' => 'prerequis',
                                'label' => 'Prérequis',
                                'type' => 'textarea',
                                'placeholder' => 'Acquis antérieurs mobilisés…',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Informations générales',
                        'fields' => [
                            [
                                'id' => 'date',
                                'label' => 'Date',
                                'type' => 'text',
                                'placeholder' => 'jj/mm/aaaa',
                                'ai' => false,
                            ],
                            [
                                'id' => 'duree',
                                'label' => 'Durée (minutes)',
                                'type' => 'text',
                                'placeholder' => 'Ex : 50',
                                'ai' => false,
                            ],
                            [
                                'id' => 'materiel',
                                'label' => 'Matériel didactique',
                                'type' => 'text',
                                'placeholder' => 'Échantillons, schémas, loupe…',
                                'hint' => 'Matériel d\'observation et d\'expérimentation réellement trouvable dans une école congolaise.',
                            ],
                            [
                                'id' => 'references',
                                'label' => 'Références',
                                'type' => 'text',
                                'placeholder' => 'Guide en appui au programme éducatif, page…',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Situation d\'apprentissage',
                        'fields' => [
                            [
                                'id' => 'situation_significative',
                                'label' => 'Situation significative / mobilisatrice',
                                'type' => 'textarea',
                                'placeholder' => 'Le contexte réel présenté aux élèves…',
                                'hint' => 'Un contexte concret tiré de la vie quotidienne congolaise, qui rend la compétence utile.',
                            ],
                            [
                                'id' => 'situation_probleme',
                                'label' => 'Situation problème',
                                'type' => 'textarea',
                                'placeholder' => 'Le problème posé aux élèves…',
                                'hint' => 'Le problème précis à résoudre, formulé comme une question posée à la classe.',
                            ],
                            [
                                'id' => 'consignes_travail',
                                'label' => 'Consignes de travail',
                                'type' => 'textarea',
                                'placeholder' => 'Ce qui est demandé aux groupes…',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Démarche pédagogique',
                        'fields' => [
                            [
                                'id' => 'demarche_enseignant',
                                'label' => 'Activités de l\'enseignant',
                                'type' => 'textarea',
                                'placeholder' => 'Rôle de l\'enseignant à chaque étape…',
                                'hint' => 'Par étapes: observation, manipulation, expérimentation, structuration.',
                            ],
                            [
                                'id' => 'demarche_eleves',
                                'label' => 'Activités des élèves',
                                'type' => 'textarea',
                                'placeholder' => 'Ce que les élèves manipulent et découvrent…',
                                'hint' => 'Ce que les élèves FONT concrètement, en groupes, à chaque étape.',
                            ],
                            [
                                'id' => 'synthese',
                                'label' => 'Synthèse / Structuration',
                                'type' => 'textarea',
                                'placeholder' => 'Les acquis structurés…',
                                'hint' => 'La trace écrite à retenir, courte et exacte.',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Évaluation',
                        'fields' => [
                            [
                                'id' => 'demarche_evaluation',
                                'label' => 'Évaluation des acquis',
                                'type' => 'textarea',
                                'placeholder' => 'Comment la compétence est vérifiée…',
                                'hint' => 'Une tâche d\'évaluation qui mobilise la compétence en situation, pas une simple restitution.',
                            ],
                            [
                                'id' => 'remediation',
                                'label' => 'Remédiation',
                                'type' => 'textarea',
                                'placeholder' => 'Pour les élèves en difficulté…',
                                'hint' => 'Ce qu\'on refait avec les élèves qui n\'ont pas atteint la compétence.',
                            ],
                            [
                                'id' => 'exploitation',
                                'label' => 'Réinvestissement',
                                'type' => 'textarea',
                                'placeholder' => 'Prolongement, transfert…',
                            ],
                        ],
                    ],
                ],
            ],
            'maternelle' => [
                'label' => 'Maternelle',
                'short' => 'Maternelle',
                'icon' => 'fa-solid fa-shapes',
                'description' => 'Fiche d\'activité du préscolaire — domaine d\'activité, thème, déroulement du moment.',
                'levels' => [
                    'maternelle',
                ],
                'sections' => [
                    [
                        'title' => 'Activité',
                        'fields' => [
                            [
                                'id' => 'domaine_activite',
                                'label' => 'Domaine d\'activité',
                                'type' => 'text',
                                'placeholder' => 'Ex : Langage, Motricité, Éveil…',
                                'hint' => 'Un des domaines d\'activité du préscolaire.',
                            ],
                            [
                                'id' => 'theme',
                                'label' => 'Thème',
                                'type' => 'text',
                                'placeholder' => 'Ex : Les animaux domestiques',
                            ],
                            [
                                'id' => 'opo',
                                'label' => 'Objectif de l\'activité',
                                'type' => 'textarea',
                                'placeholder' => 'À la fin de l\'activité, l\'enfant sera capable de…',
                                'hint' => 'UNE phrase, verbe observable, adaptée à un enfant de 3 à 5 ans.',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Organisation',
                        'fields' => [
                            [
                                'id' => 'date',
                                'label' => 'Date',
                                'type' => 'text',
                                'placeholder' => 'jj/mm/aaaa',
                                'ai' => false,
                            ],
                            [
                                'id' => 'duree',
                                'label' => 'Durée (minutes)',
                                'type' => 'text',
                                'placeholder' => 'Ex : 20',
                                'ai' => false,
                            ],
                            [
                                'id' => 'materiel',
                                'label' => 'Matériel',
                                'type' => 'text',
                                'placeholder' => 'Images, jouets, chansons…',
                                'hint' => 'Matériel coloré, manipulable et sans danger.',
                            ],
                        ],
                    ],
                    [
                        'title' => 'Déroulement',
                        'fields' => [
                            [
                                'id' => 'accueil',
                                'label' => 'Accueil / Mise en train',
                                'type' => 'textarea',
                                'placeholder' => 'Chanson, rituel d\'entrée…',
                                'hint' => 'Une chanson ou un rituel court et nommé.',
                            ],
                            [
                                'id' => 'motivation',
                                'label' => 'Motivation',
                                'type' => 'textarea',
                                'placeholder' => 'Ce qui capte l\'attention…',
                            ],
                            [
                                'id' => 'analyse',
                                'label' => 'Activités de l\'enfant',
                                'type' => 'textarea',
                                'placeholder' => 'Ce que l\'enfant manipule, dit, fait…',
                                'hint' => 'Ce que l\'ENFANT fait, par étapes courtes et concrètes.',
                            ],
                            [
                                'id' => 'synthese',
                                'label' => 'Synthèse',
                                'type' => 'textarea',
                                'placeholder' => 'Ce que l\'on retient ensemble…',
                            ],
                            [
                                'id' => 'evaluation',
                                'label' => 'Évaluation',
                                'type' => 'textarea',
                                'placeholder' => 'Comment vérifier que l\'enfant a réussi…',
                                'hint' => 'Un critère observable, pas une note.',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, array{label:string, plural:string, saved:string, icon:string, duree:int, bareme:int, count:int, brief:string}> */
    public static function evaluationTypes(): array
    {
        return [
            'interro' => [
                'label' => 'Interrogation',
                'plural' => 'Interrogations',
                'saved' => 'Interrogation enregistrée avec succès',
                'icon' => 'fa-solid fa-stopwatch',
                'duree' => 15,
                'bareme' => 10,
                'count' => 5,
                'brief' => 'une interrogation courte, en début ou fin de leçon, qui vérifie la compréhension immédiate',
            ],
            'devoir' => [
                'label' => 'Devoir',
                'plural' => 'Devoirs',
                'saved' => 'Devoir enregistré avec succès',
                'icon' => 'fa-solid fa-file-pen',
                'duree' => 60,
                'bareme' => 20,
                'count' => 8,
                'brief' => 'un devoir noté et complet, couvrant toute la leçon, avec des questions de restitution ET des questions d\'application',
            ],
            'exercice' => [
                'label' => 'Exercice',
                'plural' => 'Exercices',
                'saved' => 'Exercice enregistré avec succès',
                'icon' => 'fa-solid fa-pen-ruler',
                'duree' => 30,
                'bareme' => 10,
                'count' => 6,
                'brief' => 'une série d\'exercices d\'application et d\'entraînement, progressifs du plus simple au plus difficile',
            ],
        ];
    }
}
