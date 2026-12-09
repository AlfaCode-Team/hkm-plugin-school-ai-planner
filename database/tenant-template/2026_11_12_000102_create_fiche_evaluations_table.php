<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * `fiche_evaluations` — the interros, devoirs and exercices built FROM a fiche.
 *
 * Legacy: ai/_fiche_schema.php (CREATE TABLE IF NOT EXISTS, lines 76-100). The
 * legacy DDL is present and is the source here; it is ported with three changes:
 *   - no `school_id` (one school per database);
 *   - the enum columns are enums in the LetMigrate schema, which compiles them
 *     per engine;
 *   - `origin`, `ai_model` and `prompt_version` are added (see fiches_saved).
 *
 * ON DELETE CASCADE is deliberate: deleting a préparation deletes the sheets
 * built on it. No foreign key to teachers: teacher_id is a string across the
 * app, and ownership is enforced in the service.
 */
return new class implements MigrationInterface {
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('fiche_evaluations', function ($table): void {
            $table->id();

            $table->integer('fiche_id');
            $table->string('teacher_id', 255);

            $table->enum('type', ['interro', 'devoir', 'exercice'])->default('interro');
            $table->string('titre', 255);
            $table->string('classe', 100)->default('');
            $table->string('matiere', 190)->default('');
            $table->string('matiere_groupe', 190)->default('');
            $table->text('consigne')->nullable();
            $table->decimal('bareme_total', 6, 2)->default(20.00);
            $table->integer('duree_minutes')->default(30);
            $table->date('date_prevue')->nullable();
            $table->enum('status', ['brouillon', 'pret', 'archive'])->default('brouillon');

            $table->enum('origin', ['manual', 'ai'])->default('manual');
            $table->string('ai_model', 100)->nullable();
            $table->string('prompt_version', 40)->nullable();

            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable();

            $table->foreign('fiche_id')->references('id')->on('fiches_saved')->cascadeOnDelete();

            $table->index(['teacher_id', 'type', 'created_at'], 'idx_eval_owner');
            $table->index(['fiche_id'], 'idx_eval_fiche');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('fiche_evaluations');
    }
};
