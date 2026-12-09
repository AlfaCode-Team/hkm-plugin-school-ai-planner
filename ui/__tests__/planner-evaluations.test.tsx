import { describe, it, expect } from "vitest";
import type { ReactElement } from "react";
import { createElement } from "react";
import { render, screen, within } from "@testing-library/react";
import { PageContext } from "@pageflow/react";
import { AdminLayout } from "@pageflow/admin";
import Page from "../teacher/Pages/Planner/Evaluations";
import fixture from "../__fixtures__/planner-evaluations.json";
import refusedFixture from "../__fixtures__/planner-evaluations-refused.json";

/**
 * Component test for `Planner/Evaluations` on the TEACHER surface. Props are DUMPED
 * by the real services (see `__fixtures__/`).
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

const props = fixture.props as {
  type: string;
  types: Array<{ value: string; label: string }>;
  evaluations: Array<{ titre: string; question_count: number }>;
  refusal: string | null;
};

describe("Planner/Evaluations (teacher)", () => {
  it("offers one choice per evaluation type and marks the open one", () => {
    renderWith(fixture);

    const nav = screen.getByRole("navigation", { name: "Type d'évaluation" });
    expect(within(nav).getAllByRole("button")).toHaveLength(props.types.length);
    const open = within(nav).getByRole("button", { name: "Interrogation" });
    expect(open).toHaveAttribute("aria-current", "page");
  });

  it("lists the evaluations of the open type, one card each", () => {
    renderWith(fixture);

    const list = screen.getByRole("list", { name: "Évaluations" });
    expect(within(list).getAllByRole("button")).toHaveLength(props.evaluations.length);
  });

  it("counts each evaluation's questions from the server, singular and plural", () => {
    renderWith(fixture);

    for (const evaluation of props.evaluations) {
      const card = screen.getByRole("button", { name: new RegExp(evaluation.titre.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")) });
      const plural = evaluation.question_count > 1 ? "s" : "";
      expect(within(card).getByText(`${evaluation.question_count} question${plural}`)).toBeInTheDocument();
    }
  });

  it("ships no question text and no correction to the list", () => {
    renderWith(fixture);

    const serialized = JSON.stringify(fixture.props);
    expect(serialized).not.toContain("Réponse rédigée attendue");
    expect(serialized).not.toContain('"correction"');
    expect(serialized).not.toContain('"questions"');
  });

  it("shows the refusal the server gave for an unknown type, with no list", () => {
    renderWith(refusedFixture);

    expect(screen.getByRole("alert")).toHaveTextContent("Type d'évaluation inconnu.");
    expect(screen.queryByRole("list", { name: "Évaluations" })).toBeNull();
  });
});
