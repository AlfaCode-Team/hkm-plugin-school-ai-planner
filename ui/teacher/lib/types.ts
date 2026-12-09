// Mirrors the arrays Infrastructure/Http/Pages/AiPlannerScreens.php builds, which
// are the page props. Every field here exists because the mapper emits it. A field
// the server does not send gives the page `undefined` with no type error, so keep
// this file in step with that class.

/** One row of the teacher's list of lesson sheets. No text of the sheet is sent. */
export interface FicheRow {
  id: number;
  titre: string;
  classe: string;
  niveau: string;
  matiere_label: string;
  type_label: string;
  created_at: string;
}

/** One field of a sheet that holds text. `label` is the model's own wording. */
export interface SheetField {
  id: string;
  label: string;
  text: string;
}

export interface SheetSection {
  title: string;
  fields: SheetField[];
}

/** One sheet, laid out by its model's sections. Only fields with text are present. */
export interface FicheSheet {
  id: number;
  titre: string;
  classe: string;
  niveau: string;
  matiere_label: string;
  type_label: string;
  domaine: string;
  sous_domaine: string;
  page_from: number | null;
  page_to: number | null;
  created_at: string;
  /** "manual" or "ai". An AI-origin sheet was drafted by a model and then reviewed. */
  origin: string;
  ai_model: string | null;
  sections: SheetSection[];
}

export interface FichesProps {
  fiches: FicheRow[];
  refusal: string | null;
}

export interface FicheProps {
  fiche: FicheSheet | null;
  refusal: string | null;
}

export interface EvaluationTypeChoice {
  value: string;
  label: string;
}

/** The list row. It carries no question and no correction. */
export interface EvaluationRow {
  id: number;
  titre: string;
  classe: string;
  matiere_label: string;
  bareme_total: number;
  duree_minutes: number;
  date_prevue: string | null;
  status_label: string;
  question_count: number;
}

export interface EvaluationsProps {
  type: string;
  types: EvaluationTypeChoice[];
  evaluations: EvaluationRow[];
  refusal: string | null;
}

/** `correcte` is present on the teacher copy only. */
export interface OptionView {
  texte: string;
  correcte?: boolean;
}

/** `correction` is present on the teacher copy only. */
export interface QuestionView {
  position: number;
  question: string;
  type_label: string;
  points: number;
  options: OptionView[];
  correction?: string;
}

export interface PaperView {
  id: number;
  titre: string;
  type_label: string;
  classe: string;
  matiere_label: string;
  consigne: string;
  bareme_total: number;
  duree_minutes: number;
  date_prevue: string | null;
  status_label: string;
  origin: string;
  ai_model: string | null;
  questions: QuestionView[];
}

export interface EvaluationProps {
  evaluation: PaperView | null;
  copie: "corrige" | "eleve";
  refusal: string | null;
}
