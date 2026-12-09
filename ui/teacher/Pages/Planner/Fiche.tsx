import type { ReactNode } from "react";
import { router } from "@pageflow/react";
import { AdminLayout, useSetPageHeader } from "@pageflow/admin";
import { Badge } from "@ui/badge";
import { Button } from "@ui/button";
import type { FicheProps, FicheSheet } from "../../lib/types";

/**
 * "Planner/Fiche" — one lesson sheet, read. The sheet's text is laid out by the
 * model's own sections, and only the fields the teacher filled are shown.
 *
 * EVERY PIECE OF TEXT ON THIS PAGE IS RENDERED AS TEXT. A sheet's words may be
 * the teacher's, or a model's output that the teacher reviewed. Both are data, and
 * a React text node escapes them. Nothing here uses innerHTML or
 * dangerouslySetInnerHTML, and nothing should: a reviewed draft can still carry
 * markup-looking characters, and the page must show them as they were written.
 *
 * A refusal (another teacher's sheet, or none with this id) shows the message the
 * server gave, and no sheet. It does not render a blank page.
 */
export default function PlannerFiche({ fiche, refusal }: FicheProps) {
  useSetPageHeader(
    {
      title: fiche?.titre ?? "Fiche de préparation",
      description: fiche === null ? undefined : fiche.classe,
    },
    [fiche?.id],
  );

  return (
    <div className="space-y-6">
      <div>
        <Button variant="outline" onClick={() => router.get("/school-ai/fiches")}>
          Retour aux fiches
        </Button>
      </div>

      {refusal !== null && (
        <p role="alert" className="rounded-md border border-destructive/40 p-4 text-sm">
          {refusal}
        </p>
      )}

      {fiche !== null && <Sheet fiche={fiche} />}
    </div>
  );
}

PlannerFiche.layout = (page: ReactNode) => <AdminLayout>{page}</AdminLayout>;

function Sheet({ fiche }: { fiche: FicheSheet }) {
  const pages =
    fiche.page_from !== null && fiche.page_to !== null
      ? fiche.page_from === fiche.page_to
        ? `p. ${fiche.page_from}`
        : `pp. ${fiche.page_from}–${fiche.page_to}`
      : null;

  return (
    <article className="space-y-6">
      <header className="space-y-2">
        <dl className="grid grid-cols-2 gap-x-4 gap-y-1 text-sm md:grid-cols-4">
          <Meta label="Classe" value={fiche.classe} />
          <Meta label="Niveau" value={fiche.niveau} />
          <Meta label="Matière" value={fiche.matiere_label} />
          <Meta label="Modèle" value={fiche.type_label} />
          {pages !== null && <Meta label="Pages du manuel" value={pages} />}
          <Meta label="Créée le" value={fiche.created_at.slice(0, 10)} />
        </dl>
        {fiche.origin === "ai" ? (
          <p className="text-sm text-muted-foreground">
            <Badge variant="secondary">Rédigée avec l'IA</Badge>{" "}
            {fiche.ai_model !== null && <span>modèle {fiche.ai_model}, relue par l'enseignant</span>}
          </p>
        ) : null}
      </header>

      {fiche.sections.length === 0 ? (
        <p className="rounded-md border border-dashed p-8 text-center text-sm text-muted-foreground">
          Cette fiche ne contient encore aucun texte.
        </p>
      ) : (
        fiche.sections.map((section) => (
          <section key={section.title} aria-label={section.title} className="space-y-3">
            <h2 className="text-base font-semibold">{section.title}</h2>
            <dl className="space-y-4">
              {section.fields.map((field) => (
                <div key={field.id}>
                  <dt className="text-sm font-medium">{field.label}</dt>
                  <dd className="mt-1 whitespace-pre-wrap text-sm">{field.text}</dd>
                </div>
              ))}
            </dl>
          </section>
        ))
      )}
    </article>
  );
}

function Meta({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <dt className="text-xs text-muted-foreground">{label}</dt>
      <dd>{value}</dd>
    </div>
  );
}
