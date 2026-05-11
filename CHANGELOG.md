# Changelog

All notable changes to `hazem-hammad/postman-clone` are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [0.6.0] — 2026-05-11

Workflows & Chaining milestone — QC chains requests with a typed declarative DSL
(login → list → details → logout) without writing JavaScript. Reuses v0.3
assertions and v0.4 runner so chains evaluate through the same pipeline.

### Added

- **v0.6.1 — Chain DSL spec + JSON-Schema validator + YAML/JSON loader.**
  Step types: `request`, `extract`, `set`, `assert`, `delay`. Spec at
  `docs/specs/2026-05-11-chain-dsl.md`. Schema at `resources/chain-schema.json`
  (Draft 7, strict). `ChainLoader` round-trips YAML ↔ JSON. (`05d6800`)
- **v0.6.3 — `ChainVariableScope`.** Layered map: env config → env overrides
  → chain-local overlay. `set(name, value)` writes only to overlay; no
  leakage between chains. Coerces values to strings on write. (`fe68531`)
- **v0.6.4 — `extract` and `set` step runners.** Extract uses v0.3
  `JsonPathEvaluator` and writes to scope. Set supports literal values or
  `$ref` to prior step output paths (`$.steps.N.output.foo`). (`e1ab198`)
- **v0.6.5 — `assert` step runner.** Bridges DSL `{kind, operator, expected}`
  shape to v0.3 `AssertionDefinition::fromArray` and delegates to the
  existing evaluator. Mixed status/header/body.json/timing matchers
  supported. (`4cd5e2c`)
- **v0.6.7 — `delay` step runner.** 1ms–60000ms bounds-checked
  `usleep`. `good-first-issue`-friendly. (`47b8e03`)
- **v0.6.8 — `FailurePolicy`.** `stop` (default) / `continue` /
  `retry: {max, backoff_ms}` with exponential backoff. Bounds clamped
  to safe defaults. (`bf44cb7`)
- **v0.6.6 — `ChainRunner` orchestrator + artisan + endpoint.**
  Creates `RunSession` (with `summary_json.chain_id`), dispatches each
  step to its runner, applies `FailurePolicy`, emits the same
  `session.*`/`step.*`/`request.*` events that JUnit/JSON reporters
  consume. New `php artisan postman-clone:run-chain <path>` with the same
  flags as `postman-clone:run`. Sync endpoint at
  `POST /api/chains/{id}/run` returns the completed session. (`69ceefb`)
- **v0.6.2 — Chain editor UI.** Sidebar "Chains" section + drag-and-drop
  step ordering + per-step inline editors (request / extract / set /
  assert (raw JSON) / delay). `PUT /api/chains/{id}` schema-validates
  server-side; writes back as JSON (YAML source files get a sibling .json
  with a migration warning). (`0aa30f7`)
- **v0.6.9 — Chain recipes.** Three working recipes shipped under
  `docs/recipes/chains/` with one-page READMEs + runnable .chain.yml +
  Pest tests against a Guzzle MockHandler: login flow, paginated walk,
  soft-delete cleanup. README links to all three. Loop-step gaps for
  paginated/cleanup documented as v0.7 follow-ups. (`af113c6`)

### Changed

- New chain step runners under `src/Services/Chains/StepRunners/`.
- `RunSession.summary_json` carries `chain_id` when populated by a chain.
- `CollectionEntry` now distinguishes between request-collections and
  chain-collections only at the registry level — no model changes.

### Deferred follow-ups

- Conditional `branch` step (parking lot).
- `loop` step for paginated walks + bulk delete (filed in v0.7 follow-ups).
- TestsEditor UI reuse in chain `assert` step editor (currently raw JSON).
- SSE for `POST /api/chains/{id}/run` (currently sync; SSE pattern from
  v0.4 RunSessionController applies).
- File-lock on chain `PUT` write (single-user dev tool today; multi-user
  would need it).

### Tests

- PHP: 429 passing (was 362 in v0.5; +67 new across chain DTOs, schema
  validator, loader, scope, all five step runners, failure policy,
  ChainRunner, RunChainCommand, endpoints, recipes).
- SPA: 182 passing (was 177 in v0.5; +5 new in chain editor).
- 2 baseline `DogfoodTicketScapeCollectionTest` failures unchanged.
- PHPStan level 5: 0 errors.

## [0.5.0] — 2026-05-11

Sharing & Reproducibility milestone — any failure becomes a teammate's exact
reproduction in one click. Curl, permalink, GitHub issue, replay bundle,
snippet generators in three languages, structural diff between two runs.

### Added

- **v0.5.1 — Copy as curl with secret toggle.** Server-side `CurlRenderer`
  feeds both the SPA Copy menu and the GitHub issue body (Task 5). Handles
  all four body modes (raw / urlencoded / form-data / binary) and all four
  auth schemes. Two toggle states (mask / include secrets), persisted in
  the UI store. (`1daa898`)
- **v0.5.2 — Permalink to a stored run.** Stable `/postman/runs/{id}` deep
  link. Read-only `RunDetailView` renders method/URL/headers/body/response
  + the v0.3 `AssertionsPanel`. "Replay" button opens the request as a
  new editable tab. (`3c5de43`)
- **v0.5.7 — Export single request as Postman v2.1 fragment.**
  `PostmanFragmentExporter` produces v2.1-compatible single items that
  re-import cleanly through `PostmanV21Parser`. All body modes, auth
  schemes, and the assertion shim round-trip. (`8036bd1`)
- **v0.5.6 — Snippet generators.** Three runnable templates: PHP Guzzle,
  JS fetch, Python requests. Pluggable `SnippetGeneratorInterface` +
  `SnippetRegistry` so adding a language is one new class. (`ac3a780`)
- **v0.5.3 — GitHub issue enrichment.** Issue body now carries masked
  curl, response headers table, body excerpt (≤2 KB, collapsed), timing,
  env name, run permalink, package version + branch + commit. 65535-char
  GitHub cap respected with response excerpt truncated first. Stable
  section headers (`## Request` / `## Response` / `## Environment` /
  `## Reproduce`) for grep-friendly downstream tooling. (`de6f372`)
- **v0.5.4 — Run bundle export.** Single JSON file with collection slice
  + env (secrets redacted) + run output. Schema versioned and documented
  at `docs/specs/2026-05-11-run-bundle-schema.md`. 5 MB body cap with
  `bundle_metadata.body_truncated_at_export` flag. Download via
  `POST /api/runs/{id}/bundle/export`. (`9a3e780`)
- **v0.5.5 — Run bundle import + replay.** Validates schema, shows a
  preview, on confirm creates a new collection (or nests as folder),
  stores the run as a synthetic `Run` with `is_imported: true`.
  Imported runs are read-only; replay opens the request as a new tab.
  Migration `add_is_imported_to_runs`. Round-trip with v0.5.4 verified.
  (`d159691`)
- **v0.5.8 — Diff view between two history runs.** `RunDiffer` walks
  both JSON trees and emits `{path, kind, left, right}` entries
  (added/removed/changed/type_changed). Side-by-side
  `/runs/{a}/diff/{b}` view with kind-colored tables. "Compare with…"
  dropdown lists the last 10 runs of the same request. (`b800414`)

### Changed

- `IssueBodyComposer` extended to carry the full run context. v0.1
  inputs still work (backward-compatible).
- `Run` table gained `is_imported` column (nullable boolean).
- `CollectionEntry.source` union extended with `'imported'`.

### Deferred follow-ups

(See `## v0.4 follow-ups` in `docs/backlog.md`; no new v0.5 follow-ups
filed during this milestone.)

### Tests

- PHP: 362 passing (was 270 in v0.4; +92 new across curl renderer,
  permalink endpoint, fragment exporter, snippets, issue body composer,
  bundle export/import, diff service, diff endpoint, round-trip).
- SPA: 177 passing (was 155 in v0.4; +22 new across curl button,
  permalink view, fragment build, snippet build, bundle import dialog,
  diff view).
- 2 baseline `DogfoodTicketScapeCollectionTest` failures unchanged.
- PHPStan level 5: 0 errors.

## [0.4.0] — 2026-05-11

Runner & CI milestone — collections run from the UI sidebar or
`php artisan postman-clone:run` in CI. Server-side `CollectionRunner` reuses
v0.2's executor and v0.3's evaluator so UI/CLI/chain runs share one
evaluation path. Reports compatible with GitHub Actions, GitLab CI, and
Bitbucket Pipelines test viewers.

### Added

- **v0.4.6 — Memory storage driver.** New `StorageInterface` abstraction
  over the run-record writer. `MemoryStorage` is array-backed and skips
  disk; default `DatabaseStorage` wraps `Run::create`. Toggle via
  `POSTMAN_CLONE_STORAGE_DRIVER=memory`. (`99f9702`, doc `b3d57bf`)
- **v0.4.1 — Folder/collection runner with live SSE progress.** Right-click
  a folder in the sidebar → "Run". New `RunSession` aggregate persists
  totals + status. `CollectionRunner` reuses `RequestExecutor` and
  `AssertionEvaluator` — no duplicated evaluation. Progress streams over
  `text/event-stream` with a 1 MB buffer cap + `event: lag` frames.
  Tag-filter throws `RuntimeException` (and 422) instead of silently
  matching nothing. (`28a9b35`, `6a9fb76`)
- **v0.4.2 — Run report UI + timing histogram.** New "Runs" sidebar
  section lists past sessions. Clicking opens a workspace tab with a
  summary card, p50/p95/p99 timing histogram (pure SVG, no deps), and
  per-request expandable rows showing full request/response/headers and
  per-assertion outcomes. Failed-only filter. (`44ee593`)
- **v0.4.4 — JUnit XML reporter.** Compatible with GitHub Actions +
  GitLab CI + Bitbucket Pipelines parsers. Uses `XMLWriter` for safe
  encoding; distinguishes `<failure>` (assertion miss) from `<error>`
  (transport miss). CDATA-safe against embedded `]]>`. (`be9769c`)
- **v0.4.5 — JSON reporter.** Documented schema at
  `docs/specs/2026-05-11-run-report-schema.md`. Stable key order,
  ISO 8601 UTC timestamps, trailing newline. (`adbac5d`)
- **v0.4.3 — `php artisan postman-clone:run` artisan command.** Flags:
  `--env`, `--report=junit:./report.xml,json:./report.json` (repeatable),
  `--bail`, `--filter=name:auth`. Exit codes 0 (pass), 1 (fail),
  2 (infrastructure). Auto-defaults `storage.driver=memory` unless
  `--persist` is passed. Progress line per request. (`4c46821`)
- **v0.4.7 — Iterations + CSV/JSON data file.** `--data=path.csv`
  parses CSV (with embedded commas, CRLF, quoted strings, empty-row
  warnings) or JSON arrays. Each row drives one iteration of every
  matching request; data-row values overlay env vars per iteration.
  `--iterations=N` for plain repetition without a data file. Per-run
  `iteration` index persisted for traceability. (`af7f497`)
- **v0.4.8 — CI recipes.** Copy-pasteable workflows for GitHub Actions,
  GitLab CI, and Bitbucket Pipelines under `docs/ci/`. Walk-through at
  `docs/recipes/run-collection-in-ci.md`. README "Running in CI"
  section links to all three. (`ca71272`)

### Changed

- **Config key clarification.** `config('postman-clone.storage.driver')`
  now selects the writer abstraction (`database` | `memory`). The
  previous role of that key (selecting the backing connection) moved
  to `storage.connection_driver`. Env var `POSTMAN_CLONE_STORAGE` keeps
  working for the connection selection. New env var
  `POSTMAN_CLONE_STORAGE_DRIVER` controls the writer abstraction.
- `HistoryRecorder` is now constructor-injected with `StorageInterface`.
  The `Run::create` + prune logic moved into `DatabaseStorage`.
- `Run` table gained `run_session_id` (nullable) so each Run aggregates
  under a `RunSession`.

### Deferred follow-ups

Filed under `## v0.4 follow-ups` in `docs/backlog.md`:

- **v0.4.f1** — Async `RequestExecutor` for true abort (current poll-
  between-requests can't interrupt mid-request).
- **v0.4.f2** — Data-file picker UI in the SPA run modal (CLI ships
  Task 7; SPA picker deferred).
- **v0.4.f3** — Surface CSV row warnings in `postman-clone:run` output
  (currently swallowed).
- **v0.4.f4** — Typed `UnsupportedFilterException` (replacing
  message-prefix catch).

### Tests

- PHP: 270 passing (was 217 in v0.3; +53 new across storage drivers,
  runner, reporters, artisan command, iteration data, SSE controller,
  endpoint show).
- SPA: 155 passing (was 142 in v0.3; +13 new across runner modal, run
  report, timing histogram, runs list, run-sessions store).
- 2 baseline `DogfoodTicketScapeCollectionTest` failures unchanged.
- PHPStan level 5: 0 errors.

## [0.3.0] — 2026-05-11

Assertions & Schema milestone — QC declares contracts (status, headers, JSONPath,
JSON Schema) and gets pass/fail without writing JavaScript. Assertions evaluate
server-side so the same evaluator runs from the UI, future CI runner (v0.4), and
future chain steps (v0.6).

### Added

- **v0.3.1 — Per-request Tests tab + executor pipeline.** New `AssertionDefinition`,
  `AssertionOutcome`, `EvaluationResult` DTOs. `AssertionEvaluator` invoked by
  `RequestExecutor` after the response lands; evaluation flows through
  `ResultDto::withEvaluation` into the run payload and onto `Run.assertions_json`.
  Database migration adds `assertions_json` + `extracted_json` columns. SPA gains
  a Tests sub-tab in the request editor with a minimal matcher editor.
  (`aaa4ece`)
- **v0.3.3 — Matcher library + JSONPath subset.** `MatcherLibrary` ships ten
  operators (`equals`, `not_equals`, `contains`, `not_contains`, `matches`,
  `exists`, `not_exists`, `is_type`, `in_range`, `length`). `JsonPathEvaluator`
  supports `$`, dotted paths, `[idx]`, and `[*]` wildcard projection. The
  evaluator covers `status`, `header`, `body.json`, `body.text`, and
  `response_time_ms` matchers. (`fea20c9`, `d9a7eca`)
- **v0.3.4 — Pass/fail UI on response viewer.** Green/red strip on
  `ResponseStatusBar`. New Tests tab on the response viewer renders an
  `AssertionsPanel` with per-row pass/fail, matcher, operator, expected, actual
  or failure reason. `(passing/total)` badge on the tab. (`0cf038d`)
- **v0.3.2 — JSON Schema body matcher.** `JsonSchemaEvaluator` wraps
  `opis/json-schema` ^2.4 (Draft 7+) with path-tagged single-line failure
  messages. Inline-schema variant ships now; schema-from-file and
  schema-from-URL deferred. (`51499fd`)
- **v0.3.7 — Expected-status pill on URL bar.** Bidirectional sync — typing in
  the pill creates a `status==N` assertion; editing the row in the Tests tab
  updates the pill; clearing either removes the assertion.
  (`c644eea`)
- **v0.3.6 — Variable extraction matcher.** `extract` matcher pulls a JSONPath
  value out of the response and writes it into a session-local
  `transientOverrides` slice. Substitution layer merges transients on top of
  overrides on top of config. Extracted values are masked through
  `SecretMasker` before persistence so token-shaped fields don't leak into
  history. Env drawer surfaces transient rows with a Clear affordance.
  (`d8b6dda`, `11fe062`)
- **v0.3.5 — Save current response as expected sample.** Dialog generates a
  JSON Schema and default matchers from the captured response. Strictness:
  Strict / Loose / Required-only. Confirm appends the schema + default
  matchers and calls a new `POST /api/assertions/evaluate` dry-run endpoint
  to re-evaluate the captured response, turning the pass/fail strip green
  immediately. (`4491da1`, `999b644`, `4bd4ac9`)
- **v0.3.8 — Postman v2.1-compatible storage of assertions.**
  `PostmanV21Parser` reads from `postman_clone.assertions` (native) or falls
  back to a v2.1 `event.script.exec` shim — a JSON payload embedded in
  comment lines — for round-tripping through Postman.app. Native wins on
  load. (`295e2be`)

### Changed

- `RequestExecutor` accepts an optional `assertions` payload and invokes
  `AssertionEvaluator` after building the result.
- `ResultDto` carries an `evaluation: EvaluationResult|null` field.
- `HistoryRecorder` persists `assertions_json` and `extracted_json` (the
  latter masked).
- `Tab.assertions: Assertion[]` field added; tabs-store persist version bumped
  v2 → v3 with default-empty migration.
- Env store gains `transientOverrides` slice + `setExtracted` /
  `clearTransientOverride` setters. Plain `create()`, no `persist` middleware
  — transients are always session-local.
- `PostmanV21Parser` extracts assertions per request via a new
  `parseAssertions()` helper before constructing the `Request` DTO.

### Deferred follow-ups

- **v0.3.f1 — Schema source variants** for `body.schema` (file path relative to
  collection root, HTTPS URL).
- **v0.3.f2 — Strict equals operator** (Type-sensitive companion to the
  intentional loose-`==` `equals` used to bridge HTML input strings and ints).
- **v0.3.f3 — JSONPath null disambiguation** (currently "missed path" and
  "literal null" both return `null`).
- **v0.3.f4 — Real Postman.app dogfood fixture** for the assertion parser
  (currently inline fixtures).
- **v0.3.f5 — `<th scope="col">` a11y** on `AssertionsPanel`.

### Tests

- PHP: 217 passing (was 159 in v0.2; +58 new across evaluator, matcher
  library, JSONPath, schema validator, extract matcher, expected-sample
  builder, controller, evaluate endpoint, parser shim).
- SPA: 142 passing (was 121 in v0.2; +21 new across Tests editor, assertions
  panel, pass-fail strip, expected-status pill, transient overrides,
  extracted-rows env panel, save-as-expected dialog).
- 2 baseline `DogfoodTicketScapeCollectionTest` failures unchanged.
- PHPStan level 5: 0 errors.

## [0.2.0] — 2026-05-10

Editor & Variables milestone — the developer-facing editing surface goes from
"good enough to fire a request" to "you can see and edit the request before
it leaves your machine."

### Added

- **v0.2.1 — Variable highlighting in body editor + RTL audit.** The
  green/blue/red `{{var}}` resolution coloring (already present in URL bar
  and key/value tables) now layers on top of JSON syntax in the body
  editor. Hover popover lists every variable in the field with its resolved
  value (or "unresolved", or `••••••` for secrets). Arabic RTL fixtures
  exercised. (`fda15c4`, `2c38955`, `e5032c4`)
- **v0.2.2 — Lazy-loaded Monaco editor for body and response.**
  `monaco-editor` and `@monaco-editor/react` are code-split into their own
  chunk so the initial SPA bundle stays the same size (actually slightly
  smaller). `JsonCodeArea` retained as a config-flagged escape hatch
  (`config.editor.experimental_legacy_textarea`) for one release.
  (`ab8972f`, `36096aa`, `912608d`)
- **v0.2.3 — Clickable `{{var}}` tokens.** Click any token to open the env
  drawer focused on that variable's input — round-trip from "this var is
  unresolved" to "set the override" in one click. Keyboard accessible
  (Enter/Space activation). (`ed6b0c9`, `1d5f238`)
- **v0.2.4 — `/api/preview` returns a structured resolution map.** The
  endpoint now accepts a full request draft (URL, headers, params, body)
  and returns `resolved_url`, `masked_headers`, `masked_params`,
  `masked_body`, and `unresolved_keys[]`. Cycles are surfaced (no infinite
  loop). Legacy `url`-only callers still work. (`3db0f8d`, `76d799f`)
- **v0.2.5 — Auth helpers as a first-class tab.** Bearer / Basic / API Key
  (header or query) / OAuth2 client-credentials. OAuth2 tokens are cached
  with TTL and a 30-second safety window; on upstream 401 the token is
  refreshed and the request retried once. Postman v2.1 `auth` field is
  parsed and round-trip safe. (`3b1b482`, `516995f`, `218af24`, `770311d`)
- **v0.2.6 — JSON validation indicator + Format / Minify / Sort Keys.**
  Live ✓/✗ indicator (debounced 250ms) with first-error `line:col` on
  hover. Minify is byte-for-byte reversible by Format. Sort Keys toggle
  persists per developer. (`364625c`, `e2be3c1`, `b76fae4`)
- **v0.2.7 — Body-type tabs (urlencoded / form-data / binary).** Replaces
  the v0.1 dropdown stub. urlencoded encodes via `http_build_query`;
  form-data builds proper Guzzle multipart with file rows; binary streams
  the file. User-set `Content-Type` always wins over the synthesized one.
  Multipart upload boundary between SPA and controller documented inline.
  `PostmanV21Parser` extended to read Postman's `formdata` (no hyphen) and
  `file` modes. (`24ddee8`, `400b697`, `97498c1`, `3a03c28`, `8541db5`)
- **v0.2.8 — Smart curl paste.** Pasting a `curl …` line into the URL bar
  triggers a confirmation dialog showing the parsed request (method, URL,
  headers, params, body, auth, warnings). Confirm patches the active tab.
  Pure-TS dependency-free shell tokenizer; 32 fixtures + 60+ unit tests.
  (`8f4935b`, `e00407f`)

### Documentation

- New 12-month roadmap: `docs/specs/2026-05-10-backlog-roadmap-design.md`
  with 6 milestones (v0.2 → v0.7), milestone-themed structure, audience
  tags, and full parking-lot rationale.
- Backlog (`docs/backlog.md`) rewritten as a 51-item user-story-and-criteria
  document. v0.2 entries patched mid-implementation to reflect actual
  codebase state where the original spec assumed greenfield.
- v0.2 follow-ups filed (`v0.2.f1` Monaco `{{var}}` token provider,
  `v0.2.f2` Monaco theme parity with `--pc-*`, `v0.2.f3` Playwright +
  unmount disposal tests, `v0.2.f4` configurable OAuth2 cache path,
  `v0.2.f5` pad curl fixture sweep to 50). Each is bounded and most are
  `good-first-issue`.

### Changed

- `body-editor.tsx` toolbar: dropdown replaced by tab strip; Format button
  joined by ✓/✗ indicator + Minify + Sort Keys.
- `RequestExecutor::deriveBody` now centralizes Content-Type synthesis —
  every body type respects user-set headers identically.
- `tabs-store` persist version bumped to `2`; v0→v1 (`subTab` default) and
  v1→v2 (`auth: null` default) migrations chain correctly.

### Known regressions

- **Variable highlighting in the body editor regressed** when the v0.2.2
  Monaco cutover replaced `JsonCodeArea`. URL bar / params / headers /
  response viewer still highlight. The fallback flag
  (`config.editor.experimental_legacy_textarea`) restores the v0.2.1
  behavior temporarily. Tracked as `v0.2.f1` — Monaco token provider for
  `{{var}}`.

### Tests

- PHP: 155 passing (was 61 in v0.1; +94 new across preview, body types,
  auth, parser).
- SPA: 121 passing (was 9 in v0.1; +112 new across highlight composition,
  click-to-edit flow, body type editor, auth editor, curl parser, Monaco
  area, JSON validation).
- 2 baseline `DogfoodTicketScapeCollectionTest` failures are pre-existing
  (parent-repo collection naming) and unchanged through this milestone.
- PHPStan level 5: 0 errors.

## [0.1.0] — 2026-05-02

### Added

- Laravel 11 / 12 service provider mounting at `/postman` (configurable).
- Postman v2.1 collection parser and tree-of-requests renderer.
- Server-side request execution via Guzzle with response cap, redirect
  following, and structured error classification (network / dns / tls /
  timeout).
- Environments from config + per-developer JSON override file (gitignored)
  with UI editing from the "Manage env" slide-over.
- Variable substitution (`{{var}}`) with 3-hop recursive resolution and
  cycle protection.
- Run history persisted to a self-contained SQLite file (or consumer DB
  when `POSTMAN_CLONE_STORAGE=database`). Trim-on-write retention.
- Secrets resolved server-side, masked in stored payloads + URL preview.
- React 18 + TypeScript + Tailwind SPA pre-built and shipped (no Node
  required at install).
- Three-pane workspace: collection tree, tabbed request editor
  (method / URL / params / headers / body), response viewer with status
  badge, timing, size, JSON pretty-print, headers tab.
- History sidebar with one-click replay of past runs.
- Configurable access control: env allowlist + middleware + Gate.
- Theming via CSS custom properties driven by config.
- `php artisan postman-clone:install` setup command.

### Tests

- 61 backend tests (Pest + Testbench) covering parser, env resolver,
  variable substitution, request execution, history recording, all HTTP
  endpoints, access control, install command.
- 9 SPA tests (Vitest + happy-dom) covering API client, tabs store, and
  KeyValueTable component.
- PHPStan level 5 with Larastan — 0 errors.

[0.6.0]: https://github.com/hazem-hammad/postman-clone/releases/tag/v0.6.0
[0.5.0]: https://github.com/hazem-hammad/postman-clone/releases/tag/v0.5.0
[0.4.0]: https://github.com/hazem-hammad/postman-clone/releases/tag/v0.4.0
[0.3.0]: https://github.com/hazem-hammad/postman-clone/releases/tag/v0.3.0
[0.2.0]: https://github.com/hazem-hammad/postman-clone/releases/tag/v0.2.0
[0.1.0]: https://github.com/hazem-hammad/postman-clone/releases/tag/v0.1.0
[Unreleased]: https://github.com/hazem-hammad/postman-clone/compare/v0.6.0...HEAD
