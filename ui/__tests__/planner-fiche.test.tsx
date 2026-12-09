import { describe, it, expect } from "vitest";
import type { ReactElement } from "react";
import { createElement } from "react";
import { render, screen, within } from "@testing-library/react";
import { PageContext } from "@pageflow/react";
import { AdminLayout } from "@pageflow/admin";
import Page from "../teacher/Pages/Planner/Fiche";
import fixture from "../__fixtures__/planner-fiche.json";
import aiFixture from "../__fixtures__/planner-fiche-ai.json";
import refusedFixture from "../__fixtures__/planner-fiche-refused.json";

/**
 * Component test for `Planner/Fiche` on the TEACHER surface. Props are DUMPED by the
 * real services (see `__fixtures__/`), not written by hand.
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

type Sheet = { sections: Array<{ title: string; fields: Array<{ label: string; text: string }> }> };
const sheet = (fixture.props as { fiche: Sheet }).fiche;

describe("Planner/Fiche (teacher)", () => {
  it("lays the sheet out by its model's sections, with the model's own labels", () => {
    renderWith(fixture);

    for (const section of sheet.sections) {
      const region = screen.getByRole("region", { name: section.title });
      for (const field of section.fields) {
        expect(within(region).getByText(field.label)).toBeInTheDocument();
        expect(within(region).getByText(field.text)).toBeInTheDocument();
      }
    }
  });

  it("shows the sheet's text as text, with its line breaks kept", () => {
    renderWith(fixture);

    const text = sheet.sections[0].fields[0].text;
    const node = screen.getByText(text);
    expect(node.tagName).toBe("DD");
    expect(node.className).toContain("whitespace-pre-wrap");
  });

  it("renders markup-looking text as characters, never as elements", () => {
    // The AI-origin fixture holds a model reply that looks like HTML. The page must
    // show it as written. If this test fails, a text node was replaced by innerHTML.
    const { container } = renderWith(aiFixture);

    expect(screen.getByText(/Texte de test <img src=x onerror="alert\(1\)">/)).toBeInTheDocument();
    expect(container.querySelector("img")).toBeNull();
    expect(container.querySelector("[onerror]")).toBeNull();
  });

  it("marks an AI-origin sheet as drafted by a model and reviewed by the teacher", () => {
    renderWith(aiFixture);

    expect(screen.getByText("Rédigée avec l'IA")).toBeInTheDocument();
    expect(screen.getByText(/relue par l'enseignant/)).toBeInTheDocument();
  });

  it("does not mark a manual sheet as AI-drafted", () => {
    renderWith(fixture);

    expect(screen.queryByText("Rédigée avec l'IA")).toBeNull();
  });

  it("shows the server's refusal and no sheet for another teacher's id", () => {
    renderWith(refusedFixture);

    expect(screen.getByRole("alert")).toHaveTextContent("Fiche introuvable.");
    expect(screen.queryByRole("article")).toBeNull();
    expect(document.body.textContent).not.toContain("Texte de test");
  });

  it("says a sheet with no text yet is empty, rather than rendering blank", () => {
    const empty = { ...(fixture.props as { fiche: object }).fiche, sections: [] };
    renderWith(fixture, { fiche: empty });

    expect(screen.getByText(/ne contient encore aucun texte/)).toBeInTheDocument();
  });
});
