# Changelog

All notable changes to this plugin are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [0.2.0] — 2026-12-09
### Added

- Préparations: save and update (one row per sheet, updated in place), read, list
  (newest first, capped at 300), and the subject list for a class (the teacher's own
  subjects first, then the class's, clearly marked).
- A model draft of a préparation from a book's page range. The draft is returned
  for review and is not saved.
- Évaluations (interro, devoir, exercice): save and update with their questions and
  choices in one transaction, list by type, read as the teacher's copy or the
  student copy (`?copie=eleve`, which carries no correction and no answer key),
  and delete.
- A model draft of an évaluation, built from a saved préparation, with the points
  rescaled in integer hundredths so the total is exactly the barème.
- Provenance on every saved artefact: `origin` (`manual` or `ai`), `ai_model`, and
  `prompt_version` (`fiche.v1` or `evaluation.v1`).
- `OpenAiChatGateway`, over `HttpClientPort`: one system message, a timeout per
  request, no retry, and every failure translated into a `GatewayException` whose
  message carries no vendor text and no key.
- Four migrations, in `database/tenant-template` (per school). Not in `database/migrations`.
- A published `SchoolAiPlannerContract` (ten methods) and twelve routes.
- Test suites: unit, `FlowTest`, `GatewayTest` (over a fake transport),
  `SchemaFidelityTest`, `ContractWiringTest` (with a transient `DatabasePort`),
  `DataQualityTest`, `GuardrailsTest`, and `LegacyClaimsTest`.

### Changed — behaviour that differs from the legacy, deliberately

- Per-school tables are no longer created in the central database. The migrations were shipped in both `database/migrations` and `database/tenant-template`, so every per-school table was also created centrally, where no school's data belongs. Per-school tables now ship in `database/tenant-template` only, and `database/migrations` holds nothing but a `.gitkeep`. `MigrationParityTest` pins the split and fails if a tenant table reappears in `database/migrations`.

- No `school_id` column. One school per database.
- The vendor's error message is no longer shown to the teacher. A generic message
  per reason is shown instead, and the reason is logged.
- The module refuses to boot without `SCHOOL_AI_API_KEY`. The legacy answered 503 at
  runtime.
- A subject id with no class is dropped. The legacy kept it unverified.
- Book text is capped in characters, not bytes, so a multi-byte letter is not cut.
- Book text that is not valid UTF-8 is refused, not replaced with an empty string.
- A model reply is shape-checked before anything is returned: it must be a JSON
  object, text fields must be strings, list fields must be lists of strings, and a
  reply with no content is refused. The legacy accepted any array.
- A malformed question in a model reply refuses the whole draft. The legacy skipped it.
- A negative point value is refused. The legacy clamped or stored it.
- An invalid `date_prevue` is refused. The legacy dropped it silently.
- The barème is bounded to 0,01–9999,99 and the duration to 1–600 minutes.
- The legacy's MySQL-only `DELETE ... LIMIT 1` and `DELETE o FROM ... JOIN` are
  replaced with portable forms.
- The provenance of an AI-origin artefact is kept when a teacher later edits it.

### Not reproduced

- PDF rendering of préparations and évaluations (dompdf in the legacy). The student
  copy rule is kept; the layout is not.
- The school watermark on PDFs.
- The HTML screens, the history drawer, and the Elimu Reader preview.
- The bookstore reader. The port depends on a `BookPages` adapter instead.
- The legacy `questionnaire*` tables, which belong to the teacher-quiz feature.
- The APC domain taxonomy, which no endpoint serves.

### Known limitations

- The model is called synchronously, with no queue. A slow vendor holds a worker
  for up to the timeout.
- Provenance on a save is client-asserted. The server checks its shape and that the
  prompt version is known; it cannot prove the claim.
- Free text the teacher types is sent to the model as written, and can name a child.
  The port does not redact it. See `docs/PORT.md` §4.
- The évaluation list returns full questions, not summaries.
- The contract's draft methods can throw `GatewayException` when the model is
  unreachable; a caller outside HTTP must handle it.

### Verification

- Against FAKE seams only: a fake HTTP transport under the real gateway, a fake
  model, and in-memory catalogue and book fakes, all over a migrated SQLite
  database. No real model was called.
- `php -l` is not evidence; the suites are. The full run is recorded in
  `docs/PORT.md` §14.
- The falsifiability pass is recorded in `docs/PORT.md` §15.
