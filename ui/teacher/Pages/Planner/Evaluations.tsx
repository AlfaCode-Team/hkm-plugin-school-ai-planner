import type { ReactNode } from "react";
import { router } from "@pageflow/react";
import { AdminLayout, useSetPageHeader } from "@pageflow/admin";
import { Button } from "@ui/button";
import type { EvaluationRow, EvaluationsProps } from "../../lib/types";

/**
 * "Planner/Evaluations" — the teacher's own interros, devoirs and exercices, one
 * type at a time. The type is in the URL (`?type=`), so a link to a list is a
 * link to that list. Read only.
 *
 * A row carries no question and no correction. Both are on the evaluation page,
 * and the answer key is shown there to the teacher alone.
 */
export default function PlannerEvaluations({ type, types, evaluations, refusal }: EvaluationsProps) {
  useSetPageHeader(
    {
      title: "Évaluations",
      description: "Les interros, devoirs et exercices que vous avez construits à partir d'une fiche.",
    },
    [],
  );

  return (
    <div className="space-y-6">
      <nav aria-label="Type d'évaluation" className="flex flex-wrap gap-2">
        {types.map((choice) => {
          const current = choice.value === type;
          return (
            <Button
              key={choice.value}
              variant={current ? "default" : "outline"}
              aria-current={current ? "page" : undefined}
              onClick={() => router.get("/school-ai/evaluations", { type: choice.value }, { preserveScroll: true })}
            >
              {choice.label}
            </Button>
          );
        })}
      </nav>

      {refusal !== null && (
        <p role="alert" className="rounded-md border border-destructive/40 p-4 text-sm">
          {refusal}
        </p>
      )}

      {refusal === null &&
        (evaluations.length === 0 ? (
          <p className="rounded-md border border-dashed p-8 text-center text-sm text-muted-foreground">
            Aucune évaluation de ce type n'a encore été enregistrée.
          </p>
        ) : (
          <ul aria-label="Évaluations" className="grid gap-3 md:grid-cols-2">
            {evaluations.map((evaluation) => (
              <li key={evaluation.id}>
                <EvaluationCard evaluation={evaluation} />
              </li>
            ))}
          </ul>
        ))}
    </div>
  );
}

PlannerEvaluations.layout = (page: ReactNode) => <AdminLayout>{page}</AdminLayout>;

function EvaluationCard({ evaluation }: { evaluation: EvaluationRow }) {
  return (
    <button
      type="button"
      onClick={() => router.get(`/school-ai/evaluations/${evaluation.id}`)}
      className="flex w-full flex-col gap-2 rounded-md border bg-card p-4 text-left text-card-foreground hover:bg-accent focus-visible:outline-none focus-visible:ring-2"
    >
      <span className="font-medium">{evaluation.titre}</span>
      <span className="text-sm text-muted-foreground">
        {evaluation.classe}
        {evaluation.matiere_label !== "" && ` · ${evaluation.matiere_label}`}
      </span>
      <span className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
        <span>
          {evaluation.question_count} question{evaluation.question_count > 1 ? "s" : ""}
        </span>
        <span aria-hidden="true">·</span>
        <span>barème {evaluation.bareme_total}</span>
        <span aria-hidden="true">·</span>
        <span>{evaluation.duree_minutes} min</span>
        <span aria-hidden="true">·</span>
        <span>{evaluation.status_label}</span>
      </span>
    </button>
  );
}
