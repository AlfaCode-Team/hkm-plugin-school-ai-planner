import type { ReactNode } from "react";
import { router } from "@pageflow/react";
import { AdminLayout, useSetPageHeader } from "@pageflow/admin";
import { Button } from "@ui/button";
import type { FicheRow, FichesProps } from "../../lib/types";

/**
 * "Planner/Fiches" — the teacher's own lesson sheets (fiches de préparation),
 * newest first. Read only: this page writes nothing and drafts nothing.
 *
 * THE SERVER DECIDES WHAT IS LISTED. The list is the signed-in teacher's own rows,
 * scoped in SQL. The row carries the sheet's identity and classification, never
 * its text; the text is one click away on the sheet itself.
 */
export default function PlannerFiches({ fiches, refusal }: FichesProps) {
  useSetPageHeader(
    {
      title: "Mes fiches de préparation",
      description: "Les fiches que vous avez enregistrées, de la plus récente à la plus ancienne.",
    },
    [],
  );

  return (
    <div className="space-y-6">
      {refusal !== null && (
        <p role="alert" className="rounded-md border border-destructive/40 p-4 text-sm">
          {refusal}
        </p>
      )}

      <div className="flex justify-end">
        <Button variant="outline" onClick={() => router.get("/school-ai/evaluations")}>
          Évaluations
        </Button>
      </div>

      {fiches.length === 0 ? (
        <p className="rounded-md border border-dashed p-8 text-center text-sm text-muted-foreground">
          Vous n'avez encore enregistré aucune fiche de préparation.
        </p>
      ) : (
        <ul aria-label="Fiches de préparation" className="grid gap-3 md:grid-cols-2">
          {fiches.map((fiche) => (
            <li key={fiche.id}>
              <FicheCard fiche={fiche} />
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

PlannerFiches.layout = (page: ReactNode) => <AdminLayout>{page}</AdminLayout>;

function FicheCard({ fiche }: { fiche: FicheRow }) {
  return (
    <button
      type="button"
      onClick={() => router.get(`/school-ai/fiches/${fiche.id}`)}
      className="flex w-full flex-col gap-2 rounded-md border bg-card p-4 text-left text-card-foreground hover:bg-accent focus-visible:outline-none focus-visible:ring-2"
    >
      <span className="font-medium">{fiche.titre}</span>
      <span className="text-sm text-muted-foreground">
        {fiche.classe}
        {fiche.matiere_label !== "" && ` · ${fiche.matiere_label}`}
      </span>
      <span className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
        <span>{fiche.type_label}</span>
        <span aria-hidden="true">·</span>
        <span>{fiche.created_at.slice(0, 10)}</span>
      </span>
    </button>
  );
}
