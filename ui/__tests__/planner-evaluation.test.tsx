import { describe, it, expect } from "vitest";
import type { ReactElement } from "react";
import { createElement } from "react";
import { render, screen } from "@testing-library/react";
import { PageContext } from "@pageflow/react";
import { AdminLayout } from "@pageflow/admin";
import Page from "../teacher/Pages/Planner/Evaluation";
import teacherFixture from "../__fixtures__/planner-evaluation.json";
import studentFixture from "../__fixtures__/planner-evaluation-student.json";

/**
 * Component test for `Planner/Evaluation` on the TEACHER surface, in both copies.
 * Props are DUMPED by the real services (see `__fixtures__/`).
 */
function renderWith(source: { component: string; url: string; version: string; props: Record<string, unknown> }, overrides: Record<string, unknown> = {}) {
  const props = { ...source.props, ...overrides };
  const child = createElement(Page as never, props as never);
  const layout = (Page as unknown as { layout?: (node: unknown) => ReactElement }).layout;
  const tree = typeof layout === "function" ? layout(child) : <AdminLayout>{child}</AdminLayout>;

  return render(
    <PageContext.Provider value={{ ...source, props } as never}>{tree}</PageContext.Provider>,
  );
}

describe("Planner/Evaluation — teacher copy", () => {
  it("marks the right answer and shows each question's correction", () => {
    renderWith(teacherFixture);

    expect(screen.getByText("(bonne réponse)")).toBeInTheDocument();
    expect(screen.getByText("Réponse rédigée attendue (test).")).toBeInTheDocument();
  });

  it("says plainly that this copy holds the answers, and its toggle is pressed", () => {
    renderWith(teacherFixture);

    expect(screen.getByText(/contient les réponses/)).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Copie professeur" })).toHaveAttribute("aria-pressed", "true");
    expect(screen.getByRole("button", { name: "Copie élève" })).toHaveAttribute("aria-pressed", "false");
  });
});

describe("Planner/Evaluation — student copy", () => {
  it("shows the questions and choices, and no correction and no answer key", () => {
    renderWith(studentFixture);

    expect(screen.getByText("Combien font 2 + 2 ?")).toBeInTheDocument();
    expect(screen.getByText("Trois")).toBeInTheDocument();
    expect(screen.queryByText("(bonne réponse)")).toBeNull();
    expect(screen.queryByText(/Corrigé/)).toBeNull();
    expect(document.body.textContent).not.toContain("Réponse rédigée attendue");
  });

  it("renders no correction even if a teacher copy's props were handed to it", () => {
    // Defence in depth: the page must not trust its props to be student-safe. The
    // teacher fixture's correction is present in these props, and the page must
    // not show it once the copy is the student's.
    renderWith(teacherFixture, { copie: "eleve" });

    expect(screen.queryByText(/Corrigé/)).toBeNull();
    expect(screen.queryByText("(bonne réponse)")).toBeNull();
    expect(document.body.textContent).not.toContain("Réponse rédigée attendue");
  });

  it("marks the student copy's toggle as the open one", () => {
    renderWith(studentFixture);

    expect(screen.getByRole("button", { name: "Copie élève" })).toHaveAttribute("aria-pressed", "true");
  });
});
