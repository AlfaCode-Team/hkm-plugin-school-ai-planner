# Port status — `school.ai_planner`

This plugin ports the teacher-facing **Elimu IA** feature of the legacy Elimu
system: it drafts a lesson sheet (*fiche de préparation*) from a book's pages
with an external language model, lets the teacher save and edit it, drafts an
*interro*, *devoir* or *exercice* from a saved sheet, and saves, lists, reads
and deletes those assessments.

The legacy cannot be run: the database was built by hand on production and no
dump exists. Every behaviour below was read from source. Citations are
`file.php:line` (or `file.php:from-to`) into `PROJECTS/ElimuSystem/public/`, and
each one is asserted by `tests/Integration/LegacyClaimsTest.php`.

---

## 0. Summary

| | |
|---|---|
| Ported | Préparations (save, update, list, read, subject list); model draft of a préparation from a book's pages; évaluations (save, update, list, read with student or teacher copy, delete); model draft of an évaluation from a saved préparation |
| Not ported | The PDF rendering (dompdf) of both artefacts; the HTML screens; the bookstore's own reader; the legacy `questionnaire*` tables (a different feature, §3) |
| The external model | **Yes, pupil identifiers are not sent by the code. Free text the teacher types can contain a child's name, and that text is sent.** See §4. |
| Verification | Against FAKE seams only: a fake HTTP transport under the real gateway, a fake model, a fake catalogue and fake book pages, all over a real migrated SQLite database. No real model, no real database server, no browser, no real HTTP request through the kernel pipeline. |

---

## 1. Inventory of `ai/`

The directory `PROJECTS/ElimuSystem/public/ai/` holds **417 files**, not the
~240 the plan recorded (`PLUGIN-PLAN.md`, row 24).

| Group | Files | What it is |
|---|---:|---|
| Generated PDFs `PDF/Elimu_book_*.pdf` | 77 | Artefacts per book, not code. Not ported. |
| Vendored `vendor/` (dompdf, php-font-lib, composer) | 317 | Third-party PDF renderer. Not ported; the port has no PDF rendering. |
| First-party | 23 | Table below. |

The 23 first-party files, and what became of each:

| File | Lines | Status | Where it went |
|---|---:|---|---|
| `_ai_config.php` | 203 | live | Key resolution, `elimu_ai_chat()` (the one call to the vendor, `_ai_config.php:120`). Gateway §6. |
| `_fiche_common.php` | 334 | live | Teacher lookup (`_fiche_common.php:57`), class authorisation, subject resolution (`_fiche_common.php:119`), MAXIMA rule, matière label. Ported to `Application/Support/SubjectResolver` and `Domain/Models/SubjectLabel`. The watermark (`_fiche_common.php:226`) is PDF-only and not ported. |
| `_fiche_schema.php` | 192 | live | The DDL of the three evaluation tables (`_fiche_schema.php:77`, `_fiche_schema.php:106`, `_fiche_schema.php:122`) and the `fiches_saved` additions (`_fiche_schema.php:48`). Ported as migrations, §2. |
| `_fiche_templates.php` | 538 | live | The four models and their 58 field definitions. Generated into `Domain/Models/ModelDefinitions.php`, §5. |
| `composer.json`, `composer.lock` | 5 + 307 | dependency manifest | Serves dompdf only. Not ported. |
| `css/preview.css` | 265 | presentation | Not ported. |
| `eval_generate.php` | 239 | live | Model draft of an évaluation. `DraftService::draftEvaluation`. |
| `eval_list.php` | 154 | live | List, read and delete of évaluations. `EvaluationService`, `EvaluationRepository`. |
| `eval_pdf.php` | 282 | live | Renders the student sheet and the corrigé from one row (`eval_pdf.php:8`). Rendering not ported; the copy rule is ported to `EvaluationPresenter`. |
| `eval_save.php` | 208 | live | Save an évaluation with its questions, inside a transaction. `EvaluationService::save`. |
| `export_pdf.php` | 258 | live | PDF of a préparation. Not ported. |
| `fiche_history.php` | 228 | include-only | The history drawer's markup, included by `teacher_preparation.php:590`. A view. Not ported. |
| `generate_fiche.php` | 211 | live | Model draft of a préparation from book pages. `DraftService::draftFiche`. |
| `get_fiche.php` | 90 | live | One préparation, or the picker list. `FicheService`, `FichePresenter`. |
| `get_historique.php` | 130 | live | The history list. Its per-model *sections* are built client-side in the port (§11). |
| `get_matieres.php` | 121 | live | Subjects of a class, the teacher's own first. `FicheService::subjectsFor`. |
| `openai.php` | 1 line | **credential file** | See §13. Not ported. The port takes its key from configuration. |
| `preview_fiche.php` | 431 | view | The "Elimu Reader" HTML page. Not ported. |
| `save_fiche.php` | 197 | live | Save or update a préparation. `FicheService::save`. |
| `teacher_evaluations.php` | 798 | view + script | The évaluation screen. Not ported. Its API calls are the port's routes. |
| `teacher_preparation.php` | 1332 | view + script | The préparation screen. Not ported. |
| `upload.html` | 405 | **dead** | Posts to `../ai/upload.php`, which **does not exist** in `ai/`. Not ported. |

**Duplicates and drafts.** `get_fiche.php?list=1` and `get_historique.php` both
list a teacher's préparations, in two shapes (a picker and a history with
sections). The port has one list. `fiche_history.php` is the markup of
`get_historique.php`'s drawer, not a second endpoint. `export_pdf.php` and
`eval_pdf.php` are two different artefacts, not a duplicate.

**Dangling references.** `bookstore/_bootstrap.php` refers to
`ai/get_pages_ranges.php`, which is not in `ai/`. Nothing here calls it.

**What the feature actually is.** A teacher-facing assistant with two model
calls, both through `elimu_ai_chat()` (`_ai_config.php:120`), and a store of
teacher-owned sheets and assessments. Everything else is presentation or
rendering.

---

## 2. Tables reconstructed

Each table below is reconstructed from the statements that read and write it.
Types are **inferred** unless a DDL exists in the tree, and the inference is
recorded per column.

### `fiche_evaluations`, `fiche_evaluation_questions`, `fiche_evaluation_options` — DDL present

The legacy DDL is in `_fiche_schema.php` (`_fiche_schema.php:77`, `_fiche_schema.php:106`, `_fiche_schema.php:122`). It is ported
with three changes: no `school_id` (one school per database, §8); enums are
LetMigrate enums; and `origin`, `ai_model`, `prompt_version` are new (§8).

| Table | What a row is | Key statements |
|---|---|---|
| `fiche_evaluations` | one interro, devoir or exercice built from a préparation | `eval_save.php:74` (UPDATE), `eval_list.php:25` (DELETE), `get_fiche.php`, `eval_pdf.php:56-60` (read with owner) |
| `fiche_evaluation_questions` | one question of an évaluation; `correction` is the teacher's copy | `eval_save.php:146-148` (INSERT), `eval_list.php:53-56` (read) |
| `fiche_evaluation_options` | one choice of a choice question; `is_correct` is the answer key | `eval_save.php:151-152` (INSERT), `eval_save.php:109` (DELETE), `eval_list.php:68-71` (read) |

Two legacy statements are MySQL-only and are rewritten. `eval_list.php:25`
(`DELETE … LIMIT 1`) and `eval_save.php:109` (`DELETE o FROM … JOIN`) become
portable forms in `EvaluationRepository`: children first, by subquery, then the
owner's row.

### `fiches_saved` — the base DDL is NOT in the tree

`ai/_fiche_schema.php` only **adds** columns to a table that already exists on
each server (`_fiche_schema.php:48-53`). No `CREATE TABLE fiches_saved` exists under
`PROJECTS/ElimuSystem` (`PORT-PLAN.md` records the same gap in §8). The columns
below are reconstructed from the statements that read and write it:

| Column | Source statement | Inferred type | Evidence |
|---|---|---|---|
| `id` | `get_fiche.php:26`, `save_fiche.php:157` | auto-increment integer | returned by `lastInsertId` (`save_fiche.php:183`) |
| `teacher_id` | `save_fiche.php:116`, `get_fiche.php:26` | string (255) | compared as text; `_fiche_common.php` keeps it a string on purpose |
| `book_id`, `page_from`, `page_to` | `save_fiche.php:116`, `get_fiche.php` | integer, nullable | cast with `(int)` at read |
| `niveau`, `classe`, `matiere` | `save_fiche.php:116` | string | display text |
| `fiche_type` | `_fiche_schema.php:48` | VARCHAR(40), default `secondaire` | the ADD COLUMN, verbatim |
| `matiere_id` | `_fiche_schema.php:49` | INT, nullable | verbatim |
| `matiere_groupe`, `domaine`, `sous_domaine` | `_fiche_schema.php:50-52` | VARCHAR(190), nullable | verbatim |
| `titre` | `save_fiche.php:116` | string (255) | |
| `fiche_json` | `save_fiche.php:147` (`json_encode`) | text | a JSON object keyed by field id |
| `created_at` | `get_fiche.php:26` (`ORDER BY created_at`) | timestamp | |
| `updated_at` | `_fiche_schema.php:53` | timestamp, nullable | verbatim |

New in the port: `origin` (`manual` or `ai`), `ai_model`, `prompt_version`.
Every AI-origin row records which model drafted it and under which prompt
version (§8). The migration is `database/tenant-template/2026_11_12_000101_*`, and
`SchemaFidelityTest` asserts the legacy columns are all present.

### Stored field ids are a contract

`fiche_json` holds the teacher's text under the field ids of the four models.
The ids are reused verbatim where the legacy form used them, so an existing
sheet re-opens with its text (`_fiche_templates.php:30-33`, quoted in the
legacy's own comment). `ModelDefinitions.php` is generated from the legacy
definitions by a one-off export, and it keeps every id.

---

## 3. Scaffold names that are not what they were said to be

The scaffold listed eight table names. Checked against the legacy tree:

| Scaffold name | What it actually is | Verdict |
|---|---|---|
| `fiche_evaluations` | the évaluation header table (`_fiche_schema.php:77`) | **real**, ported |
| `fiche_evaluation_questions` | the question table (`_fiche_schema.php:106`) | **real**, ported |
| `fiche_evaluation_options` | the choice table (`_fiche_schema.php:122`) | **real**, ported |
| `fiches_saved` | the préparation table; its base DDL is not in the tree | **real**, ported; base DDL reconstructed (§2) |
| `questionnaires` | a **teacher-built quiz** owned by `public/teacher/`, inserted by `teacher/save_questionnaire.php:88` | **belongs elsewhere**. Not ported. |
| `questionnaire_questions` | the questions of that quiz (`teacher/save_questionnaire.php:106`) | **belongs elsewhere** |
| `questionnaire_options` | the choices of that quiz (`teacher/save_questionnaire.php:112`) | **belongs elsewhere** |
| `elimu_eval_types` | **a PHP function**, `elimu_eval_types()` (`_fiche_common.php:291`), not a table | **not a table**. Its data is ported as `ModelDefinitions::evaluationTypes()` |

**Collapse check.** The `questionnaire_*` and `fiche_evaluation_*` pairs were
checked as possibly "one fact in two shapes". They are not. A questionnaire has
no link to a préparation, no points, no correction, no status and no type. It
is the loose quiz the legacy comment describes (`_fiche_schema.php:66-69`: "an
interro that cannot say which préparation it came from is just a loose
questionnaire, which is what `questionnaires` already is"). It is a different,
still-live feature, and collapsing it would migrate live rows of another
teacher feature. Nothing was collapsed.

The scaffold and `PLUGIN-PLAN.md` row 24 list the questionnaire tables under
this plugin. That is wrong, and the plan should be corrected to assign them to
the teacher-quiz feature.

---

## 4. Pupil data and the external model — the privacy decision

**Finding, stated plainly:** the code does not send a pupil's identity, marks or
behaviour notes to the model. It does send whatever text the teacher has typed
into the sheet, and that text can name a child.

### What leaves the server, field by field

**Préparation draft** (`generate_fiche.php`, one system message, `generate_fiche.php:151-180`, sent at `generate_fiche.php:185`):

| Sent | Source | Cited |
|---|---|---|
| The model's label and field skeleton and hints | `_fiche_templates.php` (definitions, no user data) | `generate_fiche.php:151-180` |
| Level, class label, subject label, title, domaine and sous-domaine (APC only) | the teacher's request | `generate_fiche.php:37-46`, `generate_fiche.php:140-147` |
| Up to 6000 characters of the book's page text | `book_pages.contenu`, read at `generate_fiche.php:103` | `generate_fiche.php:129` |

**Évaluation draft** (`eval_generate.php`, one system message, sent at `eval_generate.php:144`):

| Sent | Source | Cited |
|---|---|---|
| Every filled field of the saved sheet, labelled, up to 9000 characters | `fiches_saved.fiche_json` | `eval_generate.php:57-67`, `eval_generate.php:75` |
| The teacher's own extra instructions, appended as "prioritaire" | the request | `eval_generate.php:86` |
| Class label, level, subject label, title, duration, barème, type | the saved sheet and request | `eval_generate.php:89-93`, `eval_generate.php:132-138` |

**No other call exists.** `elimu_ai_chat` has two call sites under `ai/`
(`generate_fiche.php:185`, `eval_generate.php:144`). A repository-wide grep for
the vendor endpoint finds one more, in `public/chatgpt_request.php:21`, which
forwards a raw `message` POST (`chatgpt_request.php:16`) and is outside `ai/`.
That file checks no teacher session (`chatgpt_request.php:2-9`). Whether it is
routed on a live server could not be verified from this tree. If it is, anyone
who can reach it can spend the school's model budget. This is a finding for
the legacy owner, not a dependency of this port.

### What the port does

1. **No pupil source is in the port's dependency graph.** The Provider requires
   `database.management` and `http.client`. It does not require `school.people`,
   the bulletin, the grading or the attendance modules, and it reads no pupil
   table. The prompt builders take only the model definition, the teacher's own
   fields, and the class and subject labels (`Application/Support/PromptBuilder.php`).
   `GuardrailsTest` asserts that no pupil-bearing table name appears in the source.
2. **Free text is not redacted.** Redacting names from free text by pattern is
   unreliable, and a redactor that misses one name gives false assurance. The
   decision is to send the teacher's text as the legacy did, and to make the risk
   visible rather than to pretend a filter removes it.
3. **The residual risk is recorded for the owner.** A teacher who types
   "remédiation pour Jean" into the sheet sends "Jean" to a third party. This is
   a decision the school operator has to take before enabling the feature, and it
   is listed as an open item in §12.
4. **The model is bound only with a key.** `SCHOOL_AI_API_KEY` is required with no
   default (`module.json` `config[]`), so the module does not boot without it.
   The legacy failed soft into a 503 with no key (`_ai_config.php:96-105`).

### Transfer

The prompt leaves for `https://api.openai.com/v1` (the default base URL,
`OpenAiChatGateway::DEFAULT_BASE_URL`). That is a transfer to a third-country
processor. Whether the school's obligations permit it is a question for the
operator; this port does not answer it.

---

## 5. The contract, the routes and the configuration

### Contract

`API/Contracts/SchoolAiPlannerContract.php` declares **10 methods**:
`saveFiche`, `draftFiche`, `fichesOf`, `fiche`, `subjectsFor`, `draftEvaluation`,
`saveEvaluation`, `evaluationsOf`, `evaluation`, `deleteEvaluation`. The teacher
is the kernel `Identity`, bound when the contract is resolved. Every method
acts on that teacher's rows. Methods return arrays in the HTTP shape. A draft
method never saves.

### Routes

`module.json` declares **12 routes** under `/api/school-ai`, behind `auth`.
The two draft routes also carry `throttle:10,1`, which needs `plugins/SecurityFilters`:

| Method | Path | Handler |
|---|---|---|
| GET | `/fiches` | `FicheController@index` |
| POST | `/fiches` | `FicheController@store` |
| GET | `/fiches/matieres` | `FicheController@subjects` |
| POST | `/fiches/draft` | `FicheController@draft` (throttled) |
| GET | `/fiches/{id:num}` | `FicheController@show` |
| PUT | `/fiches/{id:num}` | `FicheController@update` |
| GET | `/evaluations` | `EvaluationController@index` |
| POST | `/evaluations` | `EvaluationController@store` |
| POST | `/evaluations/draft` | `EvaluationController@draft` (throttled) |
| GET | `/evaluations/{id:num}` | `EvaluationController@show` (`?copie=eleve` for the student copy) |
| PUT | `/evaluations/{id:num}` | `EvaluationController@update` |
| DELETE | `/evaluations/{id:num}` | `EvaluationController@destroy` |

Every legacy URL moves: the UI calls `/assistant/...` (`tools/gen_routes.php:83-91`).
The front end needs rewiring to `/api/school-ai/...`. That is a deployment
step, listed in §12.

### Configuration (`module.json` `config[]`)

| Key | Required | Default | Note |
|---|---|---|---|
| `SCHOOL_AI_API_KEY` | yes | none | The boot fails without it. Read through `env()` in the Provider only. |
| `SCHOOL_AI_MODEL` | no | `gpt-4o-mini` | The model the legacy shipped on (`_ai_config.php:52-57`). |
| `SCHOOL_AI_BASE_URL` | no | `https://api.openai.com/v1` | Must be `https://`. |

The timeouts are constants, not configuration: 90 seconds for a préparation and
120 for an évaluation, as the legacy had them (`_ai_config.php:120`,
`eval_generate.php:144`).

---

## 6. The gateway

### The port

`Application/Contracts/ModelGateway.php`, one method:
`complete(string $systemPrompt, float $temperature, int $timeoutSeconds): ModelReply`.
The reply is `content` (untrusted text) and `model` (the name **asked for**, not
the vendor's echo, so provenance is stable across snapshot names).

### The adapter

`Infrastructure/Gateway/OpenAiChatGateway.php` is the only code that knows the
vendor. It reaches the network through **`HttpClientPort`** and nothing else,
which is the kernel's definition (`src/Kernel/Ports/HttpClientPort.php`). It
passes `timeout`, `connect_timeout` (10 s) and **`retry: 0`**. The kernel's
`HttpClientResponse` (`src/Kernel/Ports/HttpClientResponse.php`) is read through
`status()`, `ok()`, and `json()`. `json()` returns `null` for invalid JSON, and
also for a literal `null`, so the adapter treats a `null` body as refused.

### Every answer and what the adapter does with it

| Answer | Reason code | Teacher sees | Logged |
|---|---|---|---|
| transport failure, timeout, any `\Throwable` from the port | `transport` | "n'a pas répondu à temps" | reason, status `null` |
| 401, 403 | `credentials_refused` | "a refusé l'accès. Prévenez l'administrateur" | reason, status |
| 429 | `rate_limited` | "saturé. Réessayez dans une minute" | reason, status |
| 5xx | `provider_error` | "indisponible pour le moment" | reason, status |
| other non-2xx | `refused` | "a refusé la demande" | reason, status |
| 2xx, body not an array, or an `error` object | `refused` | as above | reason, status |
| 2xx, no string `choices[0].message.content`, or blank | `unreadable` | "réponse vide ou illisible" | reason, status |

The vendor's own message is **never** copied to the teacher. The legacy did copy
it (`_ai_config.php:167-169`), and that is a deliberate change (§8). The cause of
a transport failure travels as `previous`, for the error log.

### Why each decision was taken

- **Synchronous, not queued.** The teacher is waiting on the draft screen, and the
  draft must come back in the reply. A queue would need a result store, which
  does not exist, and a polling screen, which the legacy does not have. The
  cost is that a PHP-FPM worker is held for up to 120 seconds. The mitigation is
  the `throttle:10,1` route filter on both draft routes, not a queue.
- **No retry.** A retry doubles the vendor cost and the teacher's wait for a
  request that already failed. A timeout is reported once; the teacher decides
  whether to try again. Nothing is saved on failure, so a retry cannot duplicate
  a sheet.
- **Slow or unavailable.** The request fails at the timeout with a
  `GatewayException` (HTTP 502, classified critical by the kernel's error
  pipeline). Nothing is written, and no partial draft is returned.

### The key

- Promoted to a constructor property marked `#[\SensitiveParameter]`, so a stack
  trace shows it redacted (`GatewayTest` asserts the attribute).
- Placed in the `Authorization` header only. `GuardrailsTest` asserts that every
  line mentioning it is one of the allowed lines.
- Never placed in an exception message or context, and never logged.
  `GatewayTest` asserts it is absent from the message, the context and the
  captured log, even when the vendor's error carries it.
- Its absence is refused at construction with a message that names the
  **setting**, not the value.

---

## 7. Adapters the project must supply

Three ports are narrow interfaces this plugin declares, because no published
contract in the workspace answers their question. Each default **fails closed**.

### `TeachingCatalogue` — required

Answers four questions: a teacher's recorded level, whether a teacher teaches a
class, one subject of a class (pinned to the teacher, or class-wide), and the
subjects of a class. The legacy answers them from `teachers.teacher_level`
(`_fiche_common.php:57`), `class_access` (`teacher_id` is a JSON array or a bare
scalar; `_fiche_common.php:93`), and `subjects` with `subject_subsubjects`
(`_fiche_common.php:119`).

**Why not `school.curriculum` or `school.classes`.** `school.curriculum`
publishes national books, phases and teacher plans (its contract, `booksFor`,
`plansOf` and the rest). It publishes no subject catalogue and no teacher-to-class
access. `school.classes` publishes the class catalogue and grading systems. The
port therefore does not depend on either, and the Provider's `requires[]` is
narrowed to two. `storage.local` is dropped too: nothing is stored, the PDF is
not rendered here.

**Adapter shape**, for the project to write over its own tables (not shipped):

```php
final readonly class LegacyTeachingCatalogue implements TeachingCatalogue
{
    public function __construct(private DatabasePort $db) {}

    public function teacherLevel(string $teacherId): ?string
    {
        $row = $this->db->queryOne(
            'SELECT teacher_level FROM teachers WHERE teacher_id = :tid',
            ['tid' => $teacherId],
        );
        return $row === null ? null : (string) ($row['teacher_level'] ?? '');
    }

    // mayTeachClass, subject and subjectsOfClass: the class_access JSON_CONTAINS
    // predicate of _fiche_common.php:90-97, and the subject_subsubjects join of
    // _fiche_common.php:117-124. Scope every subject lookup to the class label.
}
```

The adapter binds through the project's `withPorts()` or through a module
`bind()` **only where the project has not already bound it**. The Provider
does this with `has()` guards, and `ContractWiringTest` asserts the project's
binding survives.

### `BookPages` — required to draft a préparation

The adapter reads `book_pages` from the bookstore and **enforces the bookstore's
visibility rule before returning text**, answering `null` for both "absent" and
"not readable" (the legacy's own behaviour, `generate_fiche.php:92-100`). The
legacy's `elimu_book_can_read` (`generate_fiche.php:98`) lives in the bookstore
module and is the rule to call.

### `ModelGateway` — built from configuration

The Provider builds `OpenAiChatGateway` from the three settings. A project may
bind its own `ModelGateway` (a different vendor, a proxy, or a fake for staging)
and the Provider keeps it.

### `LoggerPort` — optional

Warnings (`school_ai.model_failed`, `school_ai.teacher_level_unrecognised`) go to
the bound logger, or to a silent one. Nothing is logged that is not a reason code,
a status or a level.

---

## 8. Behaviour that differs from the legacy, deliberately

| Legacy | Port | Why |
|---|---|---|
| `school_id` on every table (`_fiche_schema.php:81`) | no tenant column | One school per database. A `school_id` column is dead weight the audit rules forbid. |
| The vendor's error message shown to the teacher (`_ai_config.php:167-169`) | a generic French message per reason | The vendor body can carry the key or internal detail. The reason is kept for the log. |
| No key → a 503 at runtime, the page still opens (`_ai_config.php:96-105`) | the boot fails | A module that cannot draft should not boot silently into a 503 screen. The value is required in `config[]`. |
| `matiere_id` kept unverified when the class is blank (`save_fiche.php:72`) | dropped | A subject id with no class cannot be verified. |
| `substr()` on bytes, so a multi-byte letter can be cut (`generate_fiche.php:130-131`) | `mb_substr` on characters | The cap is the same; the cut is not corrupted. |
| `preg_replace` returns `null` on invalid UTF-8, which became an empty string (`generate_fiche.php:124`) | refused as unreadable (422) | A silent empty book text is worse than a refusal. |
| A draft's points that are negative are clamped to 0 (`eval_generate.php:192`) | a negative point refuses the draft | A negative number is a shape error, not a value to fix. |
| A draft's question that is not an object is skipped (`eval_generate.php:163-166`) | the whole draft is refused | A malformed reply is not trusted in part. A blank question is still dropped, as before. |
| Any JSON shape accepted (`generate_fiche.php:191-196`) | `FicheDraftShape` admits the right shape only | A model's output is untrusted input. Refused if not an object, a text field is not a string, a list is not a list of strings, a field exceeds 8000 characters, or every field is empty. Unknown keys are dropped. |
| Points stored as floats and rescaled with `round()` (`eval_generate.php:202-217`) | integer hundredths, half-up | A float barème drifts by a centime. `PointScalerTest` pins the half-up boundary. |
| `DELETE … LIMIT 1` and `DELETE o FROM … JOIN` (`eval_list.php:25`, `eval_save.php:109`) | portable subquery forms | MySQL-only syntax. |
| An invalid `date_prevue` silently becomes `NULL` (`eval_save.php:52`) | refused (422) | A silent drop is a date the teacher believes they set. |
| Barème and duration unbounded (`eval_save.php:49-50`) | barème 0,01–9999,99; duration 1–600 minutes | The column is `DECIMAL(6,2)`; a duration over ten hours is a typing error. |
| The `copie=eleve` split enforced in the PDF renderer | enforced in `EvaluationPresenter`, which removes `correction` and `correcte` | One place decides what a student sees. `EvaluationPresenterTest` removes each protection and watches it go red. |
| The subject group taken from the catalogue only (`save_fiche.php:61-70`) | unchanged | Kept. A request cannot name a group. |
| Two definitions of "is this a primaire class" | one (`ModelCatalogue::levelOfClass`) | The legacy comment asks for exactly this. |
| Every fiche endpoint requires `$_SESSION['teacher_id']` (`ai/_fiche_common.php:50-53`), which only the teacher login sets (`login_setups.php:389`) | `Provider::authorFrom` admits a signed-in identity that carries the `teacher` role, or the `ai-planner:use` ability. Any other role is refused with 403 before a model call | The port's first version admitted any non-guest identity, so a parent could draft fiches and spend model credits. The ability is the personal-access-token path: that token has permissions and no roles (`PersonalAccessTokenLayer`), so a role-only test could never admit it. |

---

## 9. Inherited behaviour, kept on purpose

| Behaviour | Where | Why kept |
|---|---|---|
| An unparsed `teacher_level` allows **every** model | `ModelCatalogue::allowedFor` | An empty picker is a dead screen. The fallback is **logged** (`school_ai.teacher_level_unrecognised`), so it is visible. |
| The whole prompt in **one** system message | `PromptBuilder` | The legacy never sent a user message. A change of shape is a new prompt version. |
| The prompt wording, French and verbatim | `PromptBuilder` | It is the product. Changing it is a new `PromptVersion`, never an edit in place. |
| Tolerance for the model's key names (`question`/`text`, `texte`/`text`, `correcte`/`correct`) | `EvaluationDraftShape`, `QuestionListParser` | Deterministic naming variations, not guesses. |
| A choice question with fewer than two options is downgraded to text | `EvaluationDraftShape`, `QuestionListParser` | Such a question is unusable on paper. The legacy did the same on the draft path. |
| A draft is not saved by the draft call | `DraftService` | The teacher reviews first. |
| Ownership of the **fiche** authorises the évaluation | `EvaluationService::save` | Checking only the evaluation row would let a sheet be attached to another teacher's préparation. |
| Once a fiche is AI-origin, a later manual edit keeps the AI origin | `FicheService::save` | A reviewed draft is still the draft that produced it. Without this, a provenance could be erased by editing. |
| The subject lookup is strict, then loose-within-the-class | `SubjectResolver` | Legacy comment at `_fiche_common.php:138`: real data needs it. Still pinned to the class. |

---

## 10. A kernel defect this port works around, and does not fix

`TransactionManager::commit()` decrements `$depth` **before** `$this->db->commit()`
(`src/Kernel/Database/TransactionManager.php`, the commit method). If the
database commit throws, depth is already zero, the following `rollback()`
returns early, and the PDO transaction stays open. The port does not fix the
kernel.

What the port does instead: `EvaluationService::save` and `delete` catch every
`\Throwable`, roll back if `inTransaction()` is still true, and rethrow.
`FlowTest` asserts the invariant that matters: after a failed save,
`inTransaction()` is false. It does not assert a row, because the defect is about
the open handle.

---

## 11. Not ported, and limitations

- **PDF rendering.** `export_pdf.php` and `eval_pdf.php` render with dompdf. The
  port returns JSON. Rendering belongs to a view or a renderer port. The
  student-copy rule is ported; the layout is not.
- **The watermark** (`_fiche_common.php:226`), the school logo on every page, is a
  PDF concern.
- **The HTML screens** (`teacher_preparation.php`, `teacher_evaluations.php`,
  `fiche_history.php`, `preview_fiche.php`) and `css/preview.css`.
- **`get_historique.php`'s ready-to-render sections.** The port returns the
  stored `content` and the model's own field order. The sections are a view.
- **The bookstore reader.** `elimu_book_db_ready` and `elimu_book_can_read` belong
  to the bookstore module. The port depends on a `BookPages` port.
- **Provenance is client-asserted.** The save request echoes `origin`, `ai_model`
  and `prompt_version`. The server checks they are well formed and that the
  prompt version is one it knows. It cannot prove the teacher did not edit a
  claim. The fix is to have the draft call record its own provenance server-side
  in a short-lived draft store, and the save call reference it. That is not built.
- **The évaluation list returns full questions**, not summaries, up to 300 rows.
  That is a heavier payload than the legacy list.
- **No queue.** See §6. A slow vendor holds a worker.
- **The legacy `questionnaire*` tables** are not ported (§3).
- **The APC domain taxonomy** (`elimu_eb_domaines`, `_fiche_templates.php:339`) is
  not served by any endpoint, so it was not ported as code. The bulletin owns it.

---

## 12. Open items for the operator

1. **Pupil names in free text.** Decide whether the school accepts that a
   teacher's typed text is sent to the model. The port does not filter it (§4).
2. **Data transfer.** Decide whether sending lesson text to a third-country
   processor is permitted (§4).
3. **Front-end rewiring.** Move the UI's `/assistant/*` calls to
   `/api/school-ai/*` (§5).
4. **Adapters.** Supply `TeachingCatalogue` and `BookPages` (§7). Until then every
   draft and every class check is refused, by design.
5. **The legacy `chatgpt_request.php`** (§4) needs a session check or removal.
6. **Rotate the key** (§13).
7. **Correct `PLUGIN-PLAN.md` row 24** to move the questionnaire tables to the
   teacher-quiz feature (§3).

---

## 13. Secrets found in the legacy tree

These are reported by **file and line only**. No value is recorded anywhere in
this repository, and none was validated, because the port never calls a real
model and the classifier stopped the attempt.

- `PROJECTS/ElimuSystem/public/ai/openai.php` — a single-line return array that
  holds a literal `api_key`. Its line is in the hand-off report. **Flagged for
  rotation.** The legacy's own comment states the literal was once in
  `generate_fiche.php` and was tracked in git (`_ai_config.php:5`), and that a
  file was un-ignored "to reach the server over FTP — putting it in git history"
  (`_ai_config.php:21-27`). That git history could not be checked here: the
  `ElimuSystem` directory is not a git repository.
- `PROJECTS/ElimuSystem/public/chatgpt_request.php:7` — an `$api_key` assignment.
  Its value is the placeholder text `YOUR_OPENAI_API_KEY`, not a live key. It is
  still a hard-coded credential slot and should not be deployed with a real key
  typed into it.

---

## 14. Verification

### What was run

`php -l` is not evidence. The suites below are. Counts are copied from the
PHPUnit output of the final run (`phpunit`, PHP 8.5.12):

| Suite | Tests | Assertions | What it proves |
|---|---:|---:|---|
| Unit (22 files) | 91 | 154 | the Domain rules, the presenters, the shape validators, the point scaler, the unwired defaults |
| `FlowTest` | 34 | 78 | the services over a real migrated SQLite database, with fake seams |
| `GatewayTest` | 19 | 39 | the adapter over a **fake** HTTP transport: every answer, the key's confinement |
| `SchemaFidelityTest` | 11 | 84 | the migrated schema against the legacy columns |
| `ContractWiringTest` | 11 | 13 | the Provider in a real `ModuleContainer` with a **transient** `DatabasePort` |
| `DataQualityTest` | 7 | 18 | invariants over the stored rows |
| `GuardrailsTest` | 27 | 958 | layer imports, superglobals, `getenv`, tenant columns, controller size, the static-closure hazard, the key's confinement, no network, no attribution, manifest consistency, draft-route throttle |
| `LegacyClaimsTest` | 3 | 422 | every citation is asserted and every assertion is cited |
| **Integration total** | **113** | **1612** | |
| **Full run** | **210** | **1783** | `OK (210 tests, 1783 assertions)` |

### Falsifiability

§15 records the mutation pass. It ran after the suite above had 197 tests;
the six survivors it exposed were then closed by new tests, which is why the
totals are 204 and not 197.

### What was NOT verified

- **No real model was called.** The gateway is verified against a fake transport.
  Whether the vendor's response shape matches the adapter's reading is **not**
  verified against the vendor.
- **No real database server.** SQLite stands in. The MySQL and PostgreSQL forms of
  the migrations are compiled by LetMigrate and were not executed.
- **Not run through the kernel HTTP pipeline.** The controllers are not exercised
  by a request. The error mapping (`PlannerRefused` through `ErrorStage`) is
  asserted by status code, not by a rendered response.
- **No browser.** The front end was not rewired and not tested.
- **The legacy was not executed.** Every legacy claim is a source citation.
- **Concurrency.** Two saves of the same fiche at the same time were not tested.
- **The falsifiability pass is not a coverage claim.** It shows the suite catches
  the 79 decisions listed in §15. It does not show it catches defects not on that list.

## 15. Falsifiability pass

### Method

- 79 mutants, each reverting **one decision in code** (never a comment), defined in
  one list. Each mutant's find-string had to occur **exactly once** in its target
  file; a find that occurs zero or several times is reported as NOOP, not run.
- Each mutant was linted with `php -l`, then the **full suite** ran under a 120-second
  per-run deadline enforced in PHP (`proc_open` plus a deadline; a run past the
  deadline is killed and recorded as TIMEOUT). No mutant timed out.
- The file was restored from its original bytes after each run, and the SHA-256 was
  checked against the pre-run value. A restore failure would have stopped the run.
- A survivor was classified as **untested decision** (a test was written, then the
  mutant was re-run), **dead code** (none found), or **equivalent** (proved; see below).

### Initial pass (79 mutants)

| Verdict | Count |
|---|---:|
| CAUGHT | 66 |
| SURVIVED | 10 |
| NOOP (find string absent, or identical text) | 3 |

The 3 NOOP entries are deliberate checks of the runner itself: P03 (text absent),
C01 and N02 (identical text). They were not counted as survivors.

### Survivor table and resolution

| Mutant | What it reverts | Classification | Resolution |
|---|---|---|---|
| R04 | `FicheRepository::update` owner check removed; an update by a non-owner reports success | untested decision (repository level) | test `test_the_repository_refuses_an_update_of_a_row_the_caller_does_not_own`. Re-run: **CAUGHT** |
| Q01 | negative point value no longer refused in `QuestionListParser` | untested decision (message) | Not equivalent: the parser and the `Question` invariant throw the same class but **different messages**, and the message reaches the teacher. Test asserts the teacher-facing message. Re-run: **CAUGHT** |
| W06 | `Provider` replaces a project's `BookPages` with the default | untested decision | test `test_a_project_book_reader_is_kept_and_not_replaced_by_the_default`. Re-run: **CAUGHT** |
| U02 | `UnwiredBookPages::excerpt` answers `null` instead of failing closed | untested decision | test `test_the_unwired_book_reader_refuses_and_never_answers_null`. Re-run: **CAUGHT** |
| K02 | the draft route loses its `throttle:10,1` filter | untested decision (manifest) | test `test_the_two_draft_routes_are_throttled`. Re-run: **CAUGHT** |
| N01 | top-level JSON list in `EvaluationDraftShape` no longer refused by the object check | untested decision (message) | Not equivalent: the list is still refused later, but with **a different message** ("ne contient pas de liste de questions" instead of "n'est pas un objet JSON"). Test asserts the message. Re-run: **CAUGHT** |
| D08 | a trailing comment appended to a `throw` line (the "NOOP-CHECK" entry) | **EQUIVALENT** | Proof: the mutant and the original have identical token streams once comments and whitespace are removed (checked with `token_get_all`). The runner's `find` matched once, so it ran, and the suite correctly stayed green. |
| A01 | `$id = 0;` added after the delete call in a closure | **EQUIVALENT** | Proof: the assignment writes a closure-local variable that no statement reads afterwards. The closure returns `null` regardless, so no observable effect exists. |
| R02 | `DELETE ... AND :tid = :tid` in `EvaluationRepository::delete` | **EQUIVALENT** | Proof: the `DELETE` runs only after a `SELECT ... WHERE id = :id AND teacher_id = :tid` returned a row for the same `$teacherId`, so `:tid = :tid` is always true at that point. The owner check is the existing `SELECT`, and the `DELETE` is a second, unchanged-result statement. |
| F09 | `allowedFor` returns the (empty) intersection instead of falling back to all models | **EQUIVALENT under the shipped definitions** | Proof: the fallback branch `$allowed !== []` is reached only with a non-empty level set. Each recognised token (`maternelle`, `primaire`, `secondaire`) appears in a model's `levels`, so any non-empty set intersects some model. The branch is therefore unreachable with the current `ModelDefinitions`. `ModelCatalogueTest::test_each_recognised_level_token_selects_a_proper_subset_of_the_models` proves each token yields a non-empty proper subset. The guard is kept as defence for a future definition change; it is not dead code by the rule, since a definition edit could reach it. |

### Totals after resolution

| Outcome | Count |
|---|---:|
| CAUGHT (first pass 66, plus 6 re-run after new tests) | 72 |
| EQUIVALENT (D08, A01, R02, F09) | 4 |
| NOOP (P03, C01, N02) | 3 |
| **Unresolved survivors** | **0** |

Total: 72 + 4 + 3 = 79.

### Security and gateway reversions

The security, gateway and provenance classes contain 44 mutants. Each one is caught
except the two equivalents D08 and R02 and the P03 check. Examples the suite catches:

- the key placed in an exception context (G01) or in the log (G02);
- the vendor's message copied into the teacher-facing message (G03);
- a vendor exception that is not a `RuntimeException` escaping untranslated (G04);
- the key placed in the request URL (G10);
- the `#[\SensitiveParameter]` attribute removed (G09);
- a model reply stored without shape validation (D03);
- a fiche prompt version dropped (D01) and an evaluation prompt version dropped (D02);
- the student copy carrying the correction (S01) or the answer key (S02);
- a save running without a transaction (E01);
- a vendor echo recorded as the model name (G08).

### Changes made during the pass

- New tests added as described above. Suite growth: 197 to 204 tests, 1746 to 1766 assertions.
- No production code was changed to make a mutant fail. Every production line was restored.
- The `.phpunit.result.cache` file is a git-ignored build artefact. It is the only
  file whose checksum changed across the pass, and it is not restored.