<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * `fiche_evaluation_options` — the choices of a choice question.
 *
 * Legacy: ai/_fiche_schema.php (lines 122-132). `is_correct` is the teacher's
 * answer key and, like `correction`, never reaches a student copy.
 */
return new class implements MigrationInterface {
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('fiche_evaluation_options', function ($table): void {
            $table->id();

            $table->integer('question_id');
            $table->integer('position')->default(1);
            $table->string('option_text', 500);
            $table->boolean('is_correct')->default(false);

            $table->foreign('question_id')->references('id')->on('fiche_evaluation_questions')->cascadeOnDelete();

            $table->index(['question_id', 'position'], 'idx_eval_opt_q');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('fiche_evaluation_options');
    }
};
