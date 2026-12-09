<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * `fiche_evaluation_questions` — the questions of an évaluation.
 *
 * Legacy: ai/_fiche_schema.php (lines 106-119).
 *
 * `correction` is the TEACHER'S copy of the answer. It is selected only by the
 * endpoints that build the corrigé, never by anything that reaches a student
 * copy (see Application\Support\EvaluationPresenter).
 *
 * `points` is DECIMAL(5,2): the domain stores integer hundredths and the
 * repository writes the two-decimal form.
 */
return new class implements MigrationInterface {
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('fiche_evaluation_questions', function ($table): void {
            $table->id();

            $table->integer('evaluation_id');
            $table->integer('position')->default(1);
            $table->text('question_text');
            $table->enum('answer_type', ['text', 'options', 'checkboxes', 'vrai_faux', 'numerique'])->default('text');
            $table->decimal('points', 5, 2)->default(1.00);
            $table->text('correction')->nullable();

            $table->foreign('evaluation_id')->references('id')->on('fiche_evaluations')->cascadeOnDelete();

            $table->index(['evaluation_id', 'position'], 'idx_eval_q_eval');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('fiche_evaluation_questions');
    }
};
