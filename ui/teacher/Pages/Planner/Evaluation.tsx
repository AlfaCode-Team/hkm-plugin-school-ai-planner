import type { ReactNode } from "react";
import { router } from "@pageflow/react";
import { AdminLayout, useSetPageHeader } from "@pageflow/admin";
import { Badge } from "@ui/badge";
import { Button } from "@ui/button";
import type { EvaluationProps, PaperView, QuestionView } from "../../lib/types";

/**
 * "Planner/Evaluation" — one interro, devoir or exercice, read, in one of two copies.
 *
 *   corrige  the TEACHER copy: the answer key and each question's correction.
 *   eleve    the STUDENT copy: the questions and the choices, nothing else.
 *
 * The server decides which copy it sends, and the page renders what it is given.
 * It also renders the correction ONLY on the teacher copy, so a student copy that
 * ever arrived with one still would not show it. The copy toggle is a link: the
 * URL says which copy is open.
 *
 * Every piece of text is rendered as a text node. Nothing here uses innerHTML.
 */
export default function PlannerEvaluation({ evaluation, copie, refusal }: EvaluationProps) {
  useSetPageHeader(
    {
      title: evaluation?.titre ?? "Évaluation",
      description: evaluation === null ? undefined : evaluation.classe,
    },
    [evaluation?.id, copie],
  );

  const teacherCopy = copie === "corrige";

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center gap-2">
        <Button variant="outline" onClick={() => router.get("/school-ai/evaluations")}>
          Retour aux évaluations
        </Button>
        {evaluation !== null && (
          <>
            <Button
              variant={teacherCopy ? "default" : "outline"}
              aria-pressed={teacherCopy}
              onClick={() => router.get(`/school-ai/evaluations/${evaluation.id}`, { copie: "corrige" }, { preserveScroll: true })}
            >
              Copie professeur
            </Button>
            <Button
              variant={!teacherCopy ? "default" : "outline"}
              aria-pressed={!teacherCopy}
              onClick={() => router.get(`/school-ai/evaluations/${evaluation.id}`, { copie: "eleve" }, { preserveScroll: true })}
            >
              Copie élève
            </Button>
          </>
        )}
      </div>

      {refusal !== null && (
        <p role="alert" className="rounded-md border border-destructive/40 p-4 text-sm">
          {refusal}
        </p>
      )}

      {evaluation !== null && <Paper paper={evaluation} teacherCopy={teacherCopy} />}
    </div>
  );
}

PlannerEvaluation.layout = (page: ReactNode) => <AdminLayout>{page}</AdminLayout>;

function Paper({ paper, teacherCopy }: { paper: PaperView; teacherCopy: boolean }) {
  return (
    <article className="space-y-6">
      <header className="space-y-2">
        <dl className="grid grid-cols-2 gap-x-4 gap-y-1 text-sm md:grid-cols-4">
          <Meta label="Type" value={paper.type_label} />
          <Meta label="Matière" value={paper.matiere_label} />
          <Meta label="Barème" value={String(paper.bareme_total)} />
          <Meta label="Durée" value={`${paper.duree_minutes} min`} />
          {paper.date_prevue !== null && <Meta label="Prévue le" value={paper.date_prevue} />}
          <Meta label="Statut" value={paper.status_label} />
        </dl>
        {teacherCopy && (
          <p className="text-sm text-muted-foreground">
            <Badge variant="secondary">Copie professeur — contient les réponses</Badge>
          </p>
        )}
        {paper.origin === "ai" && (
          <p className="text-sm text-muted-foreground">Construite à partir d'une fiche rédigée avec l'IA et relue.</p>
        )}
        {paper.consigne !== "" && <p className="whitespace-pre-wrap text-sm">{paper.consigne}</p>}
      </header>

      <ol className="space-y-6">
        {paper.questions.map((question) => (
          <li key={question.position} className="space-y-2">
            <QuestionBlock question={question} teacherCopy={teacherCopy} />
          </li>
        ))}
      </ol>
    </article>
  );
}

function QuestionBlock({ question, teacherCopy }: { question: QuestionView; teacherCopy: boolean }) {
  return (
    <section aria-label={`Question ${question.position}`} className="space-y-2">
      <h2 className="text-sm font-semibold">
        Question {question.position}
        <span className="font-normal text-muted-foreground">
          {" "}
          · {question.type_label} · {question.points} pt
        </span>
      </h2>
      <p className="whitespace-pre-wrap text-sm">{question.question}</p>

      {question.options.length > 0 && (
        <ul className="space-y-1 pl-4 text-sm">
          {question.options.map((option, i) => (
            <li key={i}>
              {option.texte}
              {teacherCopy && option.correcte === true && (
                <span className="ml-2 text-xs font-medium"> (bonne réponse)</span>
              )}
            </li>
          ))}
        </ul>
      )}

      {teacherCopy && question.correction !== undefined && question.correction !== "" && (
        <p className="whitespace-pre-wrap rounded-md border border-dashed p-3 text-sm">
          <span className="font-medium">Corrigé : </span>
          {question.correction}
        </p>
      )}
    </section>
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
