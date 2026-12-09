<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * `fiches_saved` — the saved préparations (fiches de préparation).
 *
 * Legacy: ai/save_fiche.php (INSERT and UPDATE), ai/get_fiche.php,
 * ai/get_historique.php. The legacy base DDL is NOT in the tree; ai/_fiche_schema.php
 * only ADDS columns to a table that already exists on each server. The columns
 * below are reconstructed from the statements that read and write them, and the
 * types are INFERRED (docs/PORT.md §2 records each one).
 *
 * `fiche_json` holds the body as a JSON object keyed by field id. Field ids are
 * a contract (see Domain\Models\ModelDefinitions): they are the keys stored here.
 *
 * `origin`, `ai_model` and `prompt_version` are NEW. Every AI-origin fiche says
 * which model drafted it and under which prompt version, so an artefact from a
 * different model or prompt can always be told apart.
 *
 * No `school_id` column: one school per database.
 */
return new class implements MigrationInterface {
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('fiches_saved', function ($table): void {
            $table->id();

            $table->string('teacher_id', 255);

            // Book and page range refer to the bookstore, a separate database:
            // deliberately NOT foreign keys.
            $table->integer('book_id')->nullable();
            $table->integer('page_from')->nullable();
            $table->integer('page_to')->nullable();

            $table->string('niveau', 100)->default('');
            $table->string('fiche_type', 40)->default('secondaire');
            $table->string('classe', 100)->default('');
            $table->string('matiere', 190)->default('');
            $table->integer('matiere_id')->nullable();
            $table->string('matiere_groupe', 190)->nullable();
            $table->string('domaine', 190)->nullable();
            $table->string('sous_domaine', 190)->nullable();

            $table->string('titre', 255);
            $table->text('fiche_json');

            // Provenance. 'manual' carries no model and no prompt version.
            $table->enum('origin', ['manual', 'ai'])->default('manual');
            $table->string('ai_model', 100)->nullable();
            $table->string('prompt_version', 40)->nullable();

            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable();

            // "My fiches, newest first" — the history drawer's only query.
            $table->index(['teacher_id', 'created_at'], 'idx_fiche_owner');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('fiches_saved');
    }
};
