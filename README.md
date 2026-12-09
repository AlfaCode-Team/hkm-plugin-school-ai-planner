# hkm-plugin-school-ai-planner

> Solves **`school.ai_planner`** · namespace **`Plugins\SchoolAiPlanner\`** · on-demand GDA module
> Family: Elimu / school domain

Teacher-facing lesson sheets (*fiches de préparation*) drafted from a book's pages
by an external language model, and the *interros*, *devoirs* and *exercices* built
from them. Every draft is returned for review; nothing the model produces is saved
until the teacher saves it.

## Status

**Ported, and verified against fakes only.** The domain, the services, the
gateway, the repositories, the controllers and the migrations are written and
covered by 210 tests. No real model was called, no real database server was used,
and no request was sent through the kernel HTTP pipeline. See
[`docs/PORT.md`](docs/PORT.md) §14 for what was and was not verified.

## Before it runs

Three things must be supplied by the project. Until they are, the module refuses
the operations that need them, by design:

1. **`SCHOOL_AI_API_KEY`** — required in configuration. The boot fails without it.
   Optional: `SCHOOL_AI_MODEL` (default `gpt-4o-mini`) and `SCHOOL_AI_BASE_URL`
   (default `https://api.openai.com/v1`, HTTPS only).
2. **A `TeachingCatalogue`** — answers a teacher's level, the classes a teacher
   teaches, and the subjects of a class. The default refuses every call.
3. **A `BookPages` reader** — returns a book's page text only where the teacher may
   read it. The default refuses every call.

Both adapters are described in [`docs/PORT.md`](docs/PORT.md) §7.

## Contract

`SchoolAiPlannerContract` — ten methods, all acting on the signed-in teacher's own
rows. Routes: twelve, under `/api/school-ai`, behind `auth`. The draft routes are
also throttled (`throttle:10,1`), which needs `plugins/SecurityFilters`.

## Privacy

The code does not send a pupil's identity, marks or behaviour notes to the model.
The text a teacher types into a sheet is sent, and it can name a child. Read
[`docs/PORT.md`](docs/PORT.md) §4 before enabling the feature.

## Where it comes from

| | |
|---|---|
| Legacy source | `ElimuSystem/public/ai/` — 417 files, of which 23 are first-party |
| Legacy tables | `fiches_saved`, `fiche_evaluations`, `fiche_evaluation_questions`, `fiche_evaluation_options` |
| Not this plugin | the `questionnaire*` tables (a teacher-quiz feature) |

## Running the tests

```sh
/opt/homebrew/bin/php /Users/user/Documents/HKMCODE/PHP/vendor/bin/phpunit
```

The integration suite needs the kernel's `vendor/autoload.php`. The
`LegacyClaimsTest` suite reads the legacy tree and is skipped, with a stated reason,
where that tree is absent.

## Documents

- [`docs/PORT.md`](docs/PORT.md) — the inventory, the schema, the privacy decision,
  the gateway, the adapters, the limitations and the verification.
- [`CHANGELOG.md`](CHANGELOG.md) — what changed, and what behaves differently from the legacy.
