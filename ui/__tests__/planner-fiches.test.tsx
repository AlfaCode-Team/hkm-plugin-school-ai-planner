import { describe, it, expect } from "vitest";
import type { ReactElement } from "react";
import { createElement } from "react";
import { render, screen, within } from "@testing-library/react";
import { PageContext } from "@pageflow/react";
import { AdminLayout } from "@pageflow/admin";
import Page from "../teacher/Pages/Planner/Fiches";
import fixture from "../__fixtures__/planner-fiches.json";

/**
 * Component test for `Planner/Fiches` on the TEACHER surface.
 *
 * The props come from `__fixtures__/planner-fiches.json`, DUMPED by running the real
 * `PlannerFacade::fichesOf()` and `AiPlannerScreens::fiches()` over the migrated schema.
 */
function renderPage(overrides: Record<string, unknown> = {}) {
  const props = { ...(fixture.props as Record<string, unknown>), ...overrides };
  const child = createElement(Page as never, props as never);
  const layout = (Page as unknown as { layout?: (node: unknown) => ReactElement }).layout;
  const tree = typeof layout === "function" ? layout(child) : <AdminLayout>{child}</AdminLayout>;

  return render(
    <PageContext.Provider value={{ ...fixture, props } as never}>{tree}</PageContext.Provider>,
  );
}

const props = fixture.props as {
  fiches: Array<{ id: number; titre: string; classe: string; type_label: string; created_at: string }>;
  refusal: string | null;
};

describe("Planner/Fiches (teacher)", () => {
  it("lists every sheet the teacher saved as its own card", () => {
    renderPage();

    const list = screen.getByRole("list", { name: "Fiches de préparation" });
    expect(within(list).getAllByRole("button")).toHaveLength(props.fiches.length);
  });

  it("shows each sheet's title, class and model, and the date it was made", () => {
    renderPage();

    for (const fiche of props.fiches) {
      const card = screen.getByRole("button", { name: new RegExp(fiche.titre.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")) });
      expect(within(card).getByText(fiche.classe, { exact: false })).toBeInTheDocument();
      expect(within(card).getByText(fiche.type_label)).toBeInTheDocument();
      expect(within(card).getByText(fiche.created_at.slice(0, 10))).toBeInTheDocument();
    }
  });

  it("explains an empty list rather than rendering nothing", () => {
    renderPage({ fiches: [] });

    expect(screen.getByText(/aucune fiche de préparation/)).toBeInTheDocument();
  });

  it("shows the refusal the server gave, with no list", () => {
    renderPage({ refusal: "Refus de test.", fiches: [] });

    expect(screen.getByRole("alert")).toHaveTextContent("Refus de test.");
  });

  it("ships no sheet text and no teacher identity to the browser", () => {
    // Props are serialised into the page object. The list carries identity and
    // classification only; the text of a sheet is read on the sheet itself.
    const serialized = JSON.stringify(fixture.props);

    expect(serialized).not.toContain("Texte de test");
    expect(serialized).not.toMatch(/teacher_id|T-100|T-200/);
    expect(serialized).not.toContain('"content"');
  });
});
