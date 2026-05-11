# postman-clone backlog

A 12-month roadmap optimized for **developer and QC productivity** in any
Laravel app that mounts the package. Six versioned milestones, each anchored
on one user-pain theme. Every item carries a user story, acceptance criteria,
and a test plan.

**Design rationale and structuring decisions:**
[`docs/specs/2026-05-10-backlog-roadmap-design.md`](specs/2026-05-10-backlog-roadmap-design.md)

**Last updated:** 2026-05-10 — v0.1.0 shipped 2026-05-02.

---

## Glossary of tags

- **audience** — `dev` / `qc` / `both`. Whose pain this item solves.
- **size** — `S` (≤1 day) / `M` (2–4 days) / `L` (≥1 week).
- **theme** — `editor` / `assertions` / `runner` / `sharing` / `workflow` / `platform`.
- **good-first-issue** — bounded scope, no TicketScape context, ideal for OSS contributors.
- **breaking** — requires a config flag, migration, or deprecation cycle.
- **Depends on** — IDs of items that must ship first.

Hard constraints respected by every item: **self-hosted only**, **no JS
sandbox in core**, **PHPStan level 5 stays clean**, **every item has a test**.

---

## v0.2 — Editor & Variables

**Target:** 2026-07
**Headline outcome:** A developer never wonders if their request is
well-formed before hitting Send. JSON bodies, variables, and auth become
first-class to write and read.

**What good looks like at end of v0.2:**
- Every `{{var}}` in URL, params, headers, and body is colored by resolution
  state (resolves / missing / secret-masked) before the request fires.
- Body editor has Monaco with JSON/XML/text language support, lazy-loaded so
  the SPA initial bundle does not balloon.
- Auth is configured from a dedicated tab — Bearer, Basic, API Key, OAuth2
  client-credentials — not by hand-editing headers.
- Pasting a `curl …` line into the URL bar autofills method, URL, headers,
  and body.

---

### v0.2.1 — Variable resolution highlighting in URL/params/headers/body
**Audience:** both  **Size:** M  **Tags:** [editor] [good-first-issue]
**Depends on:** —

**Problem.** The body editor shows raw `{{base_url}}/v1/orders/{{order_id}}`
text inside JSON / urlencoded payloads with no resolution feedback. (v0.1
already shipped the overlay for URL bar + params + headers tables — body is
the remaining gap.)

**Proposal.** v0.1 ships `VariableHighlightedInput` (green/blue/red token
coloring + hover popover) wired into the URL bar
(`components/request-editor/method-url-bar.tsx`) and both key/value tables
(`components/request-editor/key-value-table.tsx`). v0.2.1 closes the remaining
gaps: extend the highlighting into the body editor (which today uses JSON
syntax-highlighting only, via `lib/highlight-json.tsx` inside
`components/json-code-area.tsx`), audit RTL behavior across all four sites
with Arabic test fixtures, and lock down the green/blue/red contract with
Vitest snapshot tests.

**Acceptance criteria.**
- Body editor renders all three resolution states (green/blue/red) for
  `{{var}}` tokens, layered on top of JSON syntax highlighting.
- URL bar, params, and headers tables retain their existing behavior
  (regression-tested in this item).
- Hover popover shows resolved value, "unresolved" tag, or `●●●` for secrets,
  in all four sites.
- RTL fixtures (Arabic content) render with correct token boundaries.
- Vitest snapshot tests cover each state in each site (URL bar, params,
  headers, body); Pest feature test confirms `/api/preview` resolution map
  matches the SPA's tokenizer for a mixed-state input.

**Out of scope.** Inline editing of variable value (handled in v0.2.3),
Monaco token provider (handled in v0.2.2 — Monaco may absorb body highlighting
when it lands, but v0.2.1 ships first against the existing `JsonCodeArea`).

---

### v0.2.2 — Monaco editor for body and response (lazy-loaded)
**Audience:** dev  **Size:** M  **Tags:** [editor]
**Depends on:** —

**Problem.** Plain `<textarea>` for JSON bodies and responses means no syntax
highlighting, no folding, no auto-format, no error squiggles, no search-in-
response. Real debugging is slow.

**Proposal.** Replace request body and response body textareas with two Monaco
editor instances per active tab. Lazy-load `monaco-editor` so it is fetched
on first body open, not at SPA boot. Languages: JSON, XML, plaintext;
auto-detect from `Content-Type`. Theme tokens map to `--pc-primary` and the
existing CSS variable palette so the editor matches the workspace.

**Acceptance criteria.**
- Initial SPA bundle size unchanged (Monaco code-split into its own chunk).
- Editors disposed on tab close (no memory leaks across many tabs).
- JSON folding, format-on-Cmd-Shift-F, find-in-response (Cmd-F) all work.
- Vitest test asserts editor mount/unmount lifecycle; Playwright snapshot
  test of a tab opened with JSON body.

**Out of scope.** Custom `{{var}}` token provider — handled in v0.2.3.
Streaming response rendering — handled in v0.7.3.

---

### v0.2.3 — Quick-edit env override from URL token click
**Audience:** both  **Size:** S  **Tags:** [editor] [good-first-issue]
**Depends on:** v0.2.1

**Problem.** When a `{{var}}` is unresolved, the developer has to abandon the
request, open the env overrides drawer, find the right variable, type a
value, save, and return — minimum five clicks.

**Proposal.** Make every variable token from v0.2.1 clickable. A click opens
the env overrides drawer scoped to that variable, with the input focused
and a save-on-blur affordance. The token in the URL bar updates its color
the moment the override saves.

**Acceptance criteria.**
- Click on red token opens drawer with variable key prefilled and input focused.
- Save triggers `EnvironmentWriter` and broadcasts a SPA store update so the
  URL bar re-renders without a manual refresh.
- Pest test confirms `EnvironmentWriter::set()` is called once per save.
- Vitest test simulates click → drawer open → save → token re-render.

**Out of scope.** Promoting an override to the shared config (parked).

---

### v0.2.4 — `/api/preview` endpoint exposes resolved URL with masked secrets
**Audience:** dev  **Size:** S  **Tags:** [editor]
**Depends on:** —

**Problem.** v0.1's `RequestRunnerController::preview` returns
`{ url, missing? }` — only the URL is resolved. Devs still can't see what
*headers, params, or body* will actually go out. Today they have to send
the request and read the resolution from history.

**Proposal.** Extend the existing `POST /api/preview` controller to accept
the full request draft (URL, params, headers, body) and return a structured
response: `{ resolved_url, resolved_params, masked_headers, masked_body,
unresolved_keys[] }`. Reuses `VariableSubstitutor` and `SecretMasker`
(both already in `src/Services/`). The SPA shows the resolved URL in a
subtitle below the raw URL bar and surfaces unresolved keys via the
existing variable-highlight tooltips.

**Acceptance criteria.**
- Endpoint returns 200 with the resolution map; never executes the request.
- Secrets in URL, headers, params, and body are masked in the response.
- Cyclic variable references populate `unresolved_keys` rather than
  infinite-looping (`VariableSubstitutor` already cycle-protects; this item
  just surfaces the result).
- Backward compat: legacy single-URL callers still get a usable response
  shape (`url` field stays populated alongside the new structured fields).
- Pest feature test covers: happy path, missing var, secret masking, cycle,
  legacy URL-only request, full draft request.
- Vitest test confirms the SPA subtitle updates as the user types.

**Out of scope.** Live preview as user types (debounce comes free; no design
work). Surfacing resolved body inside the body editor as a read-only diff —
out of scope; revisit once chains (v0.6) need it.

---

### v0.2.5 — Auth helpers tab: Bearer, Basic, API Key, OAuth2 client-credentials
**Audience:** both  **Size:** M  **Tags:** [editor]
**Depends on:** —

**Problem.** Every developer hand-types `Authorization: Bearer {{token}}`
into the headers table. Basic auth is base64-encoded by hand. API keys end
up in either headers or query params depending on who set them up. There is
no consistency across requests in the same collection.

**Proposal.** New "Auth" tab in the request editor (peer of Headers, Body)
with four selectable schemes: None, Bearer, Basic, API Key (header or query),
OAuth2 client-credentials. Form fields are scheme-specific. The chosen scheme
is stored on the request and synthesized into headers/params at execution
time — not duplicated into the user-editable headers table.

**Acceptance criteria.**
- Scheme dropdown switches the form panel; values persist per request in the
  collection JSON (Postman v2.1-compatible `auth` field).
- OAuth2 client-credentials: tokens are fetched server-side once, cached for
  the configured TTL, and refreshed on 401.
- Pest test covers each scheme synthesizing the correct outgoing request.
- Vitest test covers form switching and field validation.

**Out of scope.** OAuth2 authorization-code flow with browser redirect (it
would need a popup — defer until there is real demand).

---

### v0.2.6 — Inline JSON validation + format/minify buttons
**Audience:** both  **Size:** S  **Tags:** [editor] [good-first-issue]
**Depends on:** v0.2.2

**Problem.** Invalid JSON in a request body is only caught when the request
fails server-side. Users format JSON by pasting into external tools. v0.1's
body editor already shows a Format button when the body looks JSON-ish, but
there is no validation feedback and no Minify.

**Proposal.** Harden the existing toolbar in `components/request-editor/
body-editor.tsx`: a live ✓/✗ indicator (with first-error `line:col` on
hover), a Minify button (round-trip JSON.parse → JSON.stringify with no
spacing), and an optional Sort Keys toggle. After v0.2.2 lands Monaco,
Format/Minify delegate to Monaco's built-in JSON formatter; until then both
use the same `JSON.parse`/`JSON.stringify` round-trip the current Format
button uses.

**Acceptance criteria.**
- Indicator updates live as the user types (debounced 250ms to avoid
  thrash on every keystroke).
- Format respects 2-space indent (matching the existing button).
- Minify produces output that round-trips through Format byte-for-byte.
- Sort Keys toggle persists per-developer (UI store), defaults off.
- Vitest test covers all three states (valid / invalid / empty), Format
  button, Minify button, Sort Keys toggle.

**Out of scope.** XML / YAML formatters (different scope; v0.7).

---

### v0.2.7 — Body-type tabs: none / form / urlencoded / raw / binary
**Audience:** dev  **Size:** S  **Tags:** [editor]
**Depends on:** v0.2.2

**Problem.** v0.1's body editor exposes a `bodyMode` dropdown with three
values — `none`, `raw`, and `urlencoded` — but `urlencoded` is a stub
(displays "urlencoded editor not yet implemented"), and `form-data` and
`binary` are absent. Multipart uploads force devs out to Postman/curl.

**Proposal.** Replace the dropdown with a tab strip: `none` / `raw` /
`urlencoded` / `form-data` / `binary`. Implement urlencoded: a key/value
table; on send, encode as `application/x-www-form-urlencoded`. Implement
form-data: a key/value table with a per-row "file" toggle that swaps the
value cell for a file picker; on send, build a multipart Guzzle body with
correct boundaries. Implement binary: a single file picker; on send, stream
the file bytes as the body. All three drive the outgoing `Content-Type`
header (synthesized, not user-edited).

**Acceptance criteria.**
- Each type round-trips through the collection JSON via `PostmanV21Parser`
  without data loss (extends `tab.body` shape — document the schema).
- `form-data` with a file row produces a Guzzle multipart request with
  correct boundaries (assert via Pest using a captured outgoing request).
- `binary` reads the file via Guzzle's stream wrapper (no full in-memory
  buffering for files <10 MB; larger handled in v0.7.3).
- Synthesized `Content-Type` does not collide with a user-set header
  (user-set wins; new test covers this).
- Pest test covers each body type via `RequestExecutor`; Vitest test covers
  tab switching, file row toggle, and binary picker.

**Out of scope.** GraphQL body type (parked). Chunked uploads >10 MB
(v0.7.3). Inline preview of binary file contents.

---

### v0.2.8 — Smart paste: paste curl into URL bar, autofill request
**Audience:** dev  **Size:** M  **Tags:** [editor]
**Depends on:** v0.2.5, v0.2.7

**Problem.** Developers regularly receive curl snippets from teammates,
bug reports, or browser DevTools "Copy as cURL". Today they manually parse
the snippet into the request editor.

**Proposal.** When the URL bar's paste-handler detects content starting
with `curl ` (or matching a curl heuristic), confirm with the user
("Detected a curl command. Import as request?"), then parse method, URL,
headers, body, and known auth schemes into the active tab. Use a hardened
parser (single dependency, fuzz-tested via Pest) — not regex.

**Acceptance criteria.**
- Curl with `-X`, `-H`, `--data`, `--data-raw`, `-u`, `--form`, `-F` all
  parse correctly into request fields.
- Unknown flags surface a non-blocking warning; the rest of the import succeeds.
- Confirmation prompt prevents accidental overwrite of an in-progress draft.
- Pest test runs a fuzz suite of 50 known-good curl examples.
- Vitest test covers paste interception and field population.

**Out of scope.** Round-trip "export as curl" — handled in v0.5.1.

---

### v0.2 follow-ups (filed during implementation)

Small items surfaced by reviewers during v0.2 execution. Each is bounded
and `good-first-issue`-friendly. Land in v0.2.x patches or fold into the
v0.2.0 release if a contributor picks them up before tag.

- **v0.2.f1 — Monaco `{{var}}` token provider.** Closes the documented
  body-editor variable-highlighting regression introduced when `JsonCodeArea`
  was replaced by Monaco in v0.2.2. Register a Monaco tokens provider keyed
  to `useActiveVariables()` that emits the same green/blue/red token states
  the URL bar / params / headers already render. Audience: dev. Size: M.
- **v0.2.f2 — Monaco theme bound to `--pc-*` tokens.** Today Monaco is
  hard-coded to `vs-dark`; light-mode users see a dark editor inside a light
  app. Define `pc-light` and `pc-dark` themes via `monaco.editor.defineTheme`
  driven by the existing `default_mode` config. Audience: both. Size: S.
  `good-first-issue`.
- **v0.2.f3 — Playwright snapshot + unmount-disposal Vitest for Monaco.**
  Tests today mock `@monaco-editor/react` (happy-dom can't mount it). Add a
  Playwright snapshot of a tab with a JSON body and a Vitest test asserting
  Monaco is disposed on tab close. Audience: dev. Size: S.
- **v0.2.f4 — Configurable OAuth2 token cache path.** Replace the hard-coded
  `storage_path('postman-clone/oauth-tokens.json')` in
  `RequestRunnerController::oauthCache()` with
  `config('postman-clone.oauth_token_cache_path', ...)` — matches how every
  other path in the package is config-driven. Audience: dev. Size: S.
  `good-first-issue`.
- **v0.2.f5 — Pad curl fixture sweep to 50.** v0.2.8 shipped 32 fixtures vs.
  the planned 50. Add `-G --data-urlencode`, Windows `^` continuation,
  `--url` long form, repeated `-H`, IPv6 hosts, query+anchor, quote-mixing.
  Audience: dev. Size: S. `good-first-issue`.

---

### v0.4 follow-ups (filed during implementation)

- **v0.4.f1 — Async `RequestExecutor` for true abort.** v0.4.1 polls
  `RunSession.status` between requests but cannot interrupt an in-flight
  Guzzle call (executor uses synchronous `$client->send`). Refactor to
  `sendAsync()` + `Promise::cancel()` so abort interrupts mid-request.
  Touches every existing executor test — sequence with a v0.5 or v0.6
  release where the executor is already being modified.
  Audience: dev. Size: L.

- **v0.4.f2 — Data-file picker UI in the SPA run modal.** v0.4.7 shipped
  the CSV/JSON iteration data loader and `--data` CLI flag, but the SPA
  run modal still expects manual iteration count only. Add a file picker
  next to the iteration counter; on file select, parse client-side, show
  a preview of the first 5 rows, and POST to `/api/run-sessions` with the
  parsed `dataRows` array. Audience: qc. Size: M.

- **v0.4.f3 — Surface CSV row warnings in `postman-clone:run` output.**
  `RunCommand` currently swallows the warnings produced by
  `IterationData::fromCsvWithWarnings`. Call the with-warnings variant
  and surface each warning via `$this->warn()` so users see "skipped
  empty row at line 5" instead of silently dropping rows.
  Audience: dev. Size: S. `good-first-issue`.

- **v0.4.f4 — Typed exception for unsupported filters.** `RequestFilter`
  throws `\RuntimeException` for unsupported `tag:` expressions; the
  command catches by message-prefix match. Introduce a typed
  `UnsupportedFilterException` so the catch is structural, not
  stringly-typed. Audience: dev. Size: S. `good-first-issue`.

---

## v0.3 — Assertions & Schema

**Target:** 2026-09
**Headline outcome:** QC declares contracts (status, headers, JSON shape,
JSONPath values) and gets pass/fail without writing one line of JavaScript.

**What good looks like at end of v0.3:**
- Every request can declare expected status, headers, body schema, and
  JSONPath assertions.
- "Save current response as expected sample" generates a starting JSON
  Schema and a default matcher set in one click.
- Response viewer shows a green/red strip and a per-assertion list with
  exact failure reasons (path, expected, actual).
- All assertions persist in the collection JSON in a Postman-v2.1-compatible
  shape so the same collection can run elsewhere.

---

### v0.3.1 — Per-request "Tests" tab with declarative matchers
**Audience:** qc  **Size:** M  **Tags:** [assertions]
**Depends on:** —

**Problem.** A QC engineer cannot say "this request is correct when the
status is 200, the `X-Request-Id` header exists, and `data.email` matches
`/@.+\..+/`" without dropping into JavaScript. There is no scriptless
contract today.

**Proposal.** New "Tests" tab in the request editor. Tests are an ordered
list of declarative assertions; each is a row with a matcher type, target
path, operator, and expected value. Matcher types in v0.3.1: `status`,
`header`, `body.json` (JSONPath), `body.text` (substring or regex),
`response_time_ms`. Saved into the collection JSON under a new
`postman_clone.assertions` array (Postman-v2.1-compatible event slot).

**Acceptance criteria.**
- Adding/editing/deleting a row persists into the collection JSON via the
  existing collection writer.
- Schema is documented in the spec and validated on load (no silent drops).
- Pest test for each matcher type's evaluation.
- Vitest test for the editor UI.

**Out of scope.** Full schema validation (v0.3.2). Variable extraction (v0.3.6).

---

### v0.3.2 — JSON Schema validation against response body
**Audience:** qc  **Size:** M  **Tags:** [assertions]
**Depends on:** v0.3.1

**Problem.** Field-by-field assertions don't catch breaking changes like
"a new required field appeared" or "an existing field changed type". Schema
validation does. Today there is no way to declare a response shape.

**Proposal.** Add a `body.schema` matcher to the v0.3.1 list. Schema sources:
inline JSON Schema text, file reference (relative to the collection),
or a URL. On execution, validate the response body via a server-side JSON
Schema library; surface failures as path-tagged diff lines.

**Acceptance criteria.**
- All three sources (inline / file / URL) load correctly.
- Failing schema run reports the exact path and reason (`/data/email: expected string, got null`).
- File path resolution is relative to the collection root, not the consumer app.
- Pest tests cover happy path, missing required field, type mismatch, additional property.

**Out of scope.** OpenAPI spec import — parked. Schema codegen from sample
response — handled in v0.3.5.

---

### v0.3.3 — Matcher library: equals/contains/regex/exists/type/range/length
**Audience:** qc  **Size:** S  **Tags:** [assertions]
**Depends on:** v0.3.1

**Problem.** v0.3.1 supports a small operator set per matcher type. QC needs
the full common library: equality, containment, regex, existence, type
checks, numeric ranges, string/array length.

**Proposal.** Operator dropdown is the same across all matcher types where
it makes sense. Operators: `equals`, `not_equals`, `contains`, `not_contains`,
`matches` (regex), `exists`, `not_exists`, `is_type` (string/number/bool/null/array/object),
`in_range` (min, max), `length` (with sub-operator).

**Acceptance criteria.**
- Each operator is a documented evaluator function with its own Pest test.
- UI hides operators that don't apply to the chosen matcher type
  (e.g. `in_range` hidden when target is a header).
- Failure messages are operator-aware ("expected length ≥3, got 1").

**Out of scope.** Custom user-defined matchers — parked.

---

### v0.3.4 — Pass/fail UI on response viewer
**Audience:** both  **Size:** S  **Tags:** [assertions]
**Depends on:** v0.3.1

**Problem.** Even with assertions in place, today's response viewer shows
only status, timing, size — no aggregate pass/fail signal. QC has to scan
the assertion editor to see results.

**Proposal.** Add a top strip to the response viewer: green if all
assertions pass, red if any fail, neutral grey if no assertions defined.
Below the strip, a collapsible per-assertion list with: matcher type,
path, expected, actual, pass/fail. Click an assertion to jump to its row
in the Tests tab.

**Acceptance criteria.**
- Strip renders correct color for all three states.
- Per-assertion list is virtualized for >50 assertions.
- Vitest snapshot test for each state.
- Click-to-jump scrolls the Tests tab to the right row.

**Out of scope.** History-level aggregate (handled in v0.4.2 run report).

---

### v0.3.5 — "Save current response as expected sample" → schema + matchers
**Audience:** qc  **Size:** M  **Tags:** [assertions]
**Depends on:** v0.3.2, v0.3.3

**Problem.** Authoring a JSON Schema from scratch is tedious. QC engineers
have a known-good response in front of them — they want to make *that* the
contract.

**Proposal.** Button on the response viewer: "Save as expected". A modal
proposes a generated JSON Schema (with strictness slider: strict / loose /
required-only) plus a default matcher set (status equals, response time
under N×p95). User accepts or edits, then the assertions are written into
the request's Tests tab.

**Acceptance criteria.**
- Schema generator handles nested objects, arrays of mixed types, nullable fields.
- Strictness slider visibly changes the generated schema.
- Generated assertions immediately turn the response viewer strip green
  (the response that generated them is the one being asserted).
- Pest test for the schema generator with 10 sample responses.

**Out of scope.** Schema diff between two saved samples — handled in v0.5.8.

---

### v0.3.6 — Variable extraction matchers (`extract data.id as {{order_id}}`)
**Audience:** both  **Size:** S  **Tags:** [assertions] [workflow]
**Depends on:** v0.3.1

**Problem.** Chained workflows ("create an order, then look it up by id")
require capturing values from one response and using them in the next.
Today this is impossible without JS scripting.

**Proposal.** Add an `extract` matcher that evaluates a JSONPath against
the response body and writes the result into a chain-local variable. In
v0.3 the variable is set in the workspace's running env (process-local,
not persisted); in v0.6 it becomes the foundation of chain DSL `extract`
steps. Same UI affordance, different scope.

**Acceptance criteria.**
- Extraction runs only after all `assert` matchers pass (or always, configurable).
- Extracted value is visible in the env overrides drawer for the running session.
- The variable is *not* persisted to disk (no accidental secret leakage).
- Pest test for extraction → subsequent request resolves the variable.

**Out of scope.** Multi-step chains — v0.6.

---

### v0.3.7 — Per-request expected status code
**Audience:** qc  **Size:** S  **Tags:** [assertions] [good-first-issue]
**Depends on:** v0.3.1

**Problem.** The most common assertion ("this should return 200") still
requires opening the Tests tab and adding a row. The cost-to-value ratio
is wrong for such a frequent operation.

**Proposal.** Add an "Expected status" field directly on the request
editor's main bar (next to method/URL). When set, it auto-creates a
`status equals N` assertion in the Tests tab; when cleared, removes it.
Bidirectional sync — editing the assertion in the Tests tab updates the
field and vice versa.

**Acceptance criteria.**
- Sync works in both directions without infinite loop.
- Empty field = no auto-assertion (preserves "no expectation" mode).
- Pest test covers persistence to collection JSON.
- Vitest test covers bidirectional sync.

**Out of scope.** Multi-status expectations like "200 or 201" — use a
range matcher in v0.3.3.

---

### v0.3.8 — Postman-v2.1-compatible storage of assertions in collection JSON
**Audience:** dev  **Size:** S  **Tags:** [platform]
**Depends on:** v0.3.1

**Problem.** Storing assertions in a custom field breaks portability: the
same collection won't validate elsewhere. We need round-trip safety.

**Proposal.** Persist assertions in two formats simultaneously: a
postman-clone-native shape under `postman_clone.assertions` (rich, typed)
and a Postman-v2.1-compatible `event.script.exec` representation (a
serialized script header that decodes back to native on load). On read,
prefer native; fall back to v2.1 with a one-time migration write.

**Acceptance criteria.**
- Round-trip through Postman.app (export from postman-clone, import in
  Postman, re-import) preserves all assertions.
- The v2.1 representation is documented in the spec.
- Migration write is idempotent.
- Pest dogfood test using a real exported file.

**Out of scope.** Newman-equivalent execution of v2.1 assertions — handled
in v0.4.3 CLI runner.

---

## v0.4 — Runner & CI

**Target:** 2026-11
**Headline outcome:** Regression sweeps run from the UI or
`php artisan postman-clone:run` in CI, with a JUnit-compatible report.
Newman-equivalent for the self-hosted world.

**What good looks like at end of v0.4:**
- A QC engineer can run a folder or the whole collection from the sidebar
  and watch live progress.
- The same collection runs in CI via an artisan command, emitting JUnit
  XML and machine-readable JSON.
- Iterations and CSV/JSON data files let one request run N times with
  parameterized data.
- CI recipes for GitHub Actions, GitLab CI, and Bitbucket Pipelines are
  copy-pasteable.

---

### v0.4.1 — Folder/collection runner UI: scope, live progress, abort
**Audience:** qc  **Size:** M  **Tags:** [runner]
**Depends on:** v0.3.4

**Problem.** Today running 50 requests means clicking Send 50 times. There
is no way to do regression sweeps inside the workspace.

**Proposal.** Right-click a folder or the collection root → "Run". A modal
picks env, iteration count, optional filters. Run kicks off server-side
(reusing `RequestExecutor`); progress streams to the SPA via
Server-Sent Events: per-request status, pass/fail, elapsed. Abort button
sends a cancel signal.

**Acceptance criteria.**
- SSE stream survives slow consumers (server buffers up to 1 MB then drops oldest).
- Abort cancels in-flight Guzzle calls (using Guzzle promise cancellation).
- Pest test covers run-of-3-requests with one failure → SSE event sequence asserted.
- Vitest test covers progress UI and abort button.

**Out of scope.** Parallel execution — serial only in v0.4. Parallel
opens consistency questions (rate limits, ordered side-effects); revisit
based on demand.

---

### v0.4.2 — Run report: pass/fail by request, full capture, timing histogram
**Audience:** qc  **Size:** M  **Tags:** [runner]
**Depends on:** v0.4.1

**Problem.** A run produces 50 results but no consumable artifact. QC
can't share or archive what just happened.

**Proposal.** Every run produces a `Run` record (already a model in v0.1)
with child `RunStep` records: full request, full response, all assertion
outcomes, timing. New "Runs" tab in the sidebar lists past runs; clicking
opens a report view: summary card, timing histogram, list of failed
requests, expandable per-request capture.

**Acceptance criteria.**
- Run reports persist beyond SPA reload (database-backed).
- Timing histogram bucketed at p50/p95/p99.
- Failed-only filter works.
- Pest tests for `RunReport` query and aggregation.
- Vitest snapshot for the report view.

**Out of scope.** Cross-run trends — v0.5.8 diff view.

---

### v0.4.3 — `postman-clone:run` artisan command with `--env`, `--report`, `--bail`, `--filter`
**Audience:** both  **Size:** M  **Tags:** [runner]
**Depends on:** v0.4.1, v0.4.4, v0.4.5

**Problem.** Newman runs Postman v2.1 collections in CI. The package needs
its own equivalent so a self-hosted team can run the same collection in
their pipeline without leaving the package.

**Proposal.** `php artisan postman-clone:run <collection-name-or-path>
[--env=staging] [--report=junit:./report.xml,json:./report.json] [--bail]
[--filter=tag:smoke]`. Reuses `RequestExecutor`, `CollectionLoader`,
matchers — same code path as the UI runner. Exit code is 0 on full pass,
1 on any failure, 2 on infrastructure error.

**Acceptance criteria.**
- All four flags work, individually and combined.
- Multiple `--report` values emit multiple files in one run.
- Exit code matches the documented contract.
- Pest test covers each flag.
- A CI recipe (v0.4.8) actually invokes this command.

**Out of scope.** Watch mode (rerun on file change) — v0.7.

---

### v0.4.4 — JUnit XML report output
**Audience:** qc  **Size:** S  **Tags:** [runner]
**Depends on:** v0.4.2

**Problem.** GitHub Actions, GitLab CI, and Bitbucket Pipelines all parse
JUnit XML for native test-result UI. Without it, run failures are buried
in stdout.

**Proposal.** Add a `JunitReportWriter` service. Each request becomes a
`<testcase>`; assertion failures become `<failure>` children with the
matcher path and expected/actual. Suite name = collection or folder path.

**Acceptance criteria.**
- Output validates against the JUnit schema used by GH Actions and GitLab.
- Pest test parses the output and asserts structure.
- Edge case: zero requests → still emits a valid empty `<testsuite>`.

**Out of scope.** TAP and TeamCity formats — parked, add when asked.

---

### v0.4.5 — JSON report output
**Audience:** dev  **Size:** S  **Tags:** [runner]
**Depends on:** v0.4.2

**Problem.** Custom dashboards need a machine-readable run summary. JUnit
is shaped for test runners, not for arbitrary tooling.

**Proposal.** Add a `JsonReportWriter` that emits a documented schema:
`{ run_id, started_at, ended_at, env, total, passed, failed, skipped,
items: [{ request_path, status, assertions: [...], timing_ms }] }`.

**Acceptance criteria.**
- Schema documented in the spec.
- Pest snapshot test on a 5-item run report.
- File ends with a trailing newline (POSIX).

**Out of scope.** Streaming JSON for very large runs — v0.7.

---

### v0.4.6 — Memory storage driver (no SQLite write in CI)
**Audience:** dev  **Size:** S  **Tags:** [platform]
**Depends on:** —

**Problem.** Running the package in CI today writes to a SQLite file just
to record history that no one reads. Disk writes slow CI and complicate
container ephemerality.

**Proposal.** Add `'driver' => 'memory'` option to the storage config. All
history reads/writes go through an in-process array-backed implementation.
Default storage stays SQLite; CI opts in via env var or config override.

**Acceptance criteria.**
- Memory driver implements the same interface as SQLite driver.
- All existing history Pest tests pass against memory driver via Testbench parameter.
- README documents the CI use case.

**Out of scope.** Persistent in-memory across requests (it's per-process by design).

---

### v0.4.7 — Iterations + CSV/JSON data file (single request, N rows)
**Audience:** qc  **Size:** M  **Tags:** [runner]
**Depends on:** v0.4.1

**Problem.** Common QC pattern: "run this login request 20 times with these
20 user/password pairs". Today: 20 manual edits.

**Proposal.** In the run modal, allow attaching a data file (CSV or JSON
array). Each row maps to a one-iteration variable scope (`{{username}}`,
`{{password}}`). Total runs = max(rows, iteration count). Each iteration
gets its own `RunStep` with the row index logged.

**Acceptance criteria.**
- CSV with header row maps headers to variable names.
- JSON array of objects maps each object's keys to variable names.
- Empty rows in CSV are skipped with a warning, not silently.
- Pest tests for both formats.
- Vitest test for the data-file picker UI.

**Out of scope.** XLSX support — too heavy for v0.x.

---

### v0.4.8 — CI recipes: GitHub Actions, GitLab CI, Bitbucket Pipelines
**Audience:** both  **Size:** S  **Tags:** [runner] [good-first-issue]
**Depends on:** v0.4.3, v0.4.4

**Problem.** Even with the runner CLI, teams adopt CI recipes faster
when they can copy-paste a known-good config.

**Proposal.** Add three files under `docs/ci/`: `github-actions.yml`,
`gitlab-ci.yml`, `bitbucket-pipelines.yml`. Each wires checkout →
PHP setup → `composer install` → `php artisan postman-clone:run` with
JUnit upload to the platform's test-result viewer.

**Acceptance criteria.**
- Each recipe has been validated by running it (commit hash referenced
  in the doc).
- README links to all three.
- Each recipe specifies a minimum PHP/Laravel version range.

**Out of scope.** Containerized recipes (Dockerfile + image) — parked.

---

## v0.5 — Sharing & Reproducibility

**Target:** 2027-01
**Headline outcome:** Any failure becomes a teammate's exact reproduction
in one click — curl, permalink, GitHub issue, or replay bundle.

**What good looks like at end of v0.5:**
- "Copy as curl" produces a single line that reproduces the exact
  outgoing request, with optional secret redaction.
- Every history entry has a stable permalink that another developer in the
  same team can open and replay.
- "File GitHub issue" pre-fills request, response, headers, timing, env name.
- Diffing two history runs of the same request shows a side-by-side response diff.

---

### v0.5.1 — Copy as curl with resolved variables (toggle: include/exclude secrets)
**Audience:** dev  **Size:** S  **Tags:** [sharing] [good-first-issue]
**Depends on:** v0.2.4

**Problem.** Sharing a failing request with a teammate who is not running
postman-clone means re-typing it. There is no canonical export.

**Proposal.** "Copy as curl" button on response viewer toolbar and on every
history entry's context menu. Two modes via a single toggle: include
secrets (resolved values, plain text) or exclude secrets (resolved
non-secrets, secret values replaced with placeholders). Multi-line curl
with `\` continuation for readability.

**Acceptance criteria.**
- All body types (raw, form-data, urlencoded, binary) round-trip through
  curl correctly.
- Toggle state persists across sessions per user.
- Vitest test covers both toggle states.
- Pest test on the server-side helper (curl string is always built from
  the same source-of-truth as the executed request).

**Out of scope.** Bash heredoc style — keep it single-line continuation.

---

### v0.5.2 — Permalink to a stored run (read-only deep link)
**Audience:** both  **Size:** S  **Tags:** [sharing]
**Depends on:** v0.4.2

**Problem.** "It failed in this run" — there is no way to send a teammate
to the exact run record.

**Proposal.** Every `Run` and `RunStep` has a stable URL:
`/postman/runs/<run-id>` and `/postman/runs/<run-id>#step-<n>`. Visiting
loads the run report in read-only mode (no replay button — that's v0.5.5).
Existing access middleware still gates visibility; permalinks do not bypass it.

**Acceptance criteria.**
- URL is shareable (clicking it on another machine, signed in, opens the
  same view).
- Read-only mode disables editing affordances.
- 404 on missing or out-of-permission run.
- Pest tests for permission gates.

**Out of scope.** Public unauthenticated permalinks — opt-in feature, parked.

---

### v0.5.3 — "File GitHub issue" enrichment with full context
**Audience:** qc  **Size:** M  **Tags:** [sharing]
**Depends on:** v0.5.1, v0.5.2

**Problem.** v0.1 has GitHub issue creation but the body is minimal. QC
re-types request/response details into the issue body.

**Proposal.** Extend `IssueBodyComposer` to include: resolved curl (no
secrets), full response headers, response body excerpt (≤2 KB,
collapsed `<details>`), request timing, env name, run permalink,
postman-clone version, branch + commit. Markdown-formatted with stable
section headers a script could parse later.

**Acceptance criteria.**
- Body never exceeds GitHub's 65535 char issue limit (truncate response
  excerpt with a "see permalink" link).
- Secrets are masked even in the body excerpt.
- Pest tests cover the truncation and masking paths.
- Section headers are stable across versions (so dashboards can grep them).

**Out of scope.** Auto-labels based on response status — v0.6 maybe.

---

### v0.5.4 — Shareable run bundle: collection slice + env (no secrets) + run output
**Audience:** qc  **Size:** M  **Tags:** [sharing]
**Depends on:** v0.4.2

**Problem.** Even a permalink does not help when the teammate is not on
your network or not yet onboarded to postman-clone. There is no portable
package of a run.

**Proposal.** "Export run bundle" produces a single `.json` containing:
just the requests involved in this run (collection slice), the env
variables (secrets stripped, replaced with placeholders), the run output
(steps + assertions). The bundle is portable across postman-clone
instances and across teams.

**Acceptance criteria.**
- Bundle size capped at 5 MB (response bodies truncated otherwise, with
  a flag in the bundle metadata).
- Schema documented and versioned.
- Pest test round-trips an export through v0.5.5 import.
- Secret masking is exhaustive (no leakage in any field).

**Out of scope.** Encrypted bundles — parked.

---

### v0.5.5 — Import shared bundle: replay teammate's request locally
**Audience:** dev  **Size:** M  **Tags:** [sharing]
**Depends on:** v0.5.4

**Problem.** A bundle is useless without an import path.

**Proposal.** "Import bundle" picks the file, validates the schema, opens
a preview ("This bundle contains 3 requests, 1 env, 1 run. Import where?")
with a target picker (new collection, existing collection-as-folder).
After import, the run is browsable but read-only; replaying a request opens
it in a new tab where the user can edit and resend.

**Acceptance criteria.**
- Schema mismatch shows a friendly error, not a stack trace.
- Imported requests are clearly marked as "imported from <bundle>".
- Pest test covers happy path and three error cases (bad schema, oversize,
  duplicate IDs).
- Vitest test for the preview-and-confirm flow.

**Out of scope.** Auto-merge into existing requests — too risky, defer.

---

### v0.5.6 — Snippet generators: PHP Guzzle, JS fetch, Python requests
**Audience:** dev  **Size:** M  **Tags:** [sharing]
**Depends on:** v0.5.1

**Problem.** Devs reproduce a request in their language of choice. Today
they translate curl by hand.

**Proposal.** "Copy as snippet" dropdown with three initial templates:
PHP (Guzzle), JS (fetch), Python (requests). Each generated snippet is
runnable as-is (with secret-handling notes inline as comments). Templates
live in `resources/snippets/` so contributors can add languages.

**Acceptance criteria.**
- Each template covers all body types from v0.2.7.
- Snippet output has a one-line header comment with timestamp + run ID.
- Pest test runs each generated PHP snippet through `eval`-equivalent
  isolation and asserts round-trip equivalence.
- Adding a new template language is documented as a contributor guide.

**Out of scope.** Go, Rust, Ruby — `good-first-issue` follow-ups.

---

### v0.5.7 — Export single request as Postman v2.1 fragment
**Audience:** both  **Size:** S  **Tags:** [sharing]
**Depends on:** v0.3.8

**Problem.** OSS bug reports ("here's a failing request, can you reproduce?")
are best shared as a Postman fragment people can drop into any Postman-
compatible tool.

**Proposal.** "Copy as Postman fragment" produces a single-request v2.1
JSON, including any auth and assertions, in clipboard.

**Acceptance criteria.**
- Pasting the fragment into Postman.app opens a usable request.
- Postman-clone's own importer accepts the fragment and creates a request.
- Pest round-trip test.

**Out of scope.** Whole-folder export to v2.1 — already supported by the
existing collection serializer.

---

### v0.5.8 — Diff view: side-by-side response diff between two history runs
**Audience:** qc  **Size:** M  **Tags:** [sharing]
**Depends on:** v0.4.2

**Problem.** "Was this 500 a regression or always broken?" needs a diff
between the latest run and a prior known-good run. Today: side-by-side
browser tabs, manual scroll.

**Proposal.** Pick any two history entries for the same request → "Diff".
Side-by-side viewer: status, headers, body. JSON bodies use a structural
diff (path-aware) rather than text diff. Highlights additions, removals,
type changes.

**Acceptance criteria.**
- JSON diff is path-aware (`data.email: "a@b" → "a@c"`, not byte-level).
- Diff view scales to 1 MB responses without freezing (virtualized rows).
- Vitest tests for additions/removals/type-changes.
- Pest test on the structural diff service.

**Out of scope.** Diff against a saved expected sample — covered by v0.3.5
assertions, not a sharing feature.

---

## v0.6 — Workflows & Chaining

**Target:** 2027-03
**Headline outcome:** Chain requests with a typed declarative DSL —
`login → list → details → logout` — without writing JavaScript.

**What good looks like at end of v0.6:**
- A chain is a YAML/JSON document listing steps; each step is a request
  reference plus optional `extract`, `assert`, `delay`, `on-fail`.
- Chains run from the UI runner and the artisan CLI; they emit the same
  JUnit/JSON reports as a flat run.
- Variables extracted in step N are available in step N+1 with chain-local
  scoping (no leakage between chains).
- The package ships three documented recipes: login flow, paginated list
  walk, soft-delete cleanup.

---

### v0.6.1 — Chain DSL spec (YAML/JSON: steps, extract, set, assert, delay, on-fail)
**Audience:** both  **Size:** L  **Tags:** [workflow]
**Depends on:** v0.3.6, v0.4.3

**Problem.** Without a typed grammar, chains will drift into ad-hoc shell
scripts. We need a single spec everyone — UI, CLI, importer, IDE — agrees on.

**Proposal.** Define `Chain` schema: ordered `steps[]` where each step is
one of `request`, `extract`, `set`, `assert`, `delay`, `branch` (later).
Schema lives in `docs/specs/chain-dsl.md` and is validated on load via a
JSON Schema. YAML and JSON are both first-class on disk; canonical form
is JSON. No JS expressions — only typed operators from v0.3.3.

**Acceptance criteria.**
- Schema document approved before implementation begins.
- Round-trip YAML ↔ JSON via the canonical loader.
- Chain runner is implemented strictly against the schema (no "magic"
  fields).
- 10 fixture chains cover every step type; all parse and run green.
- The spec includes a forward-compatibility section (how to add step types
  without breaking old chains).

**Out of scope.** Conditional branching — comes in v0.6.x as a follow-up
once the basic shape is proven.

---

### v0.6.2 — Chain editor UI: drag requests into ordered steps
**Audience:** both  **Size:** M  **Tags:** [workflow]
**Depends on:** v0.6.1

**Problem.** Editing a YAML chain by hand is fine for power users; QC
needs a visual editor.

**Proposal.** New "Chains" section in the sidebar. Drag-and-drop ordering;
inline editors for `extract`, `assert`, `delay`. Each step shows its
status icon (resolved request reference, missing variable, etc.).

**Acceptance criteria.**
- Drag reorder persists to the chain file via the canonical writer.
- Step inline editors validate against the v0.6.1 schema.
- Vitest tests for drag interactions.
- Pest test for chain-file write.

**Out of scope.** Visual graph view (DAG-style) — parked.

---

### v0.6.3 — Chain-local variable scoping (no leakage between chains)
**Audience:** dev  **Size:** S  **Tags:** [workflow]
**Depends on:** v0.6.1

**Problem.** Variables extracted by one chain must not pollute the next
chain or the user's free-form requests.

**Proposal.** When a chain runs, allocate a child variable scope that
shadows the env. All `extract` and `set` writes go to the child scope.
On chain end (success or failure), the scope is discarded.

**Acceptance criteria.**
- Two chains running back-to-back never see each other's variables.
- Free-form requests after a chain completes do not see chain variables.
- Pest test asserts scope isolation explicitly.

**Out of scope.** Persistent chain-scoped variables (would invite the
multi-user concerns parked in Post-v1.x).

---

### v0.6.4 — `extract` and `set` steps
**Audience:** both  **Size:** S  **Tags:** [workflow]
**Depends on:** v0.6.1, v0.3.6

**Problem.** v0.3.6 prototyped variable extraction at request scope. The
chain DSL needs first-class `extract` and `set` steps.

**Proposal.** Lift v0.3.6 extraction logic into a `ChainStepRunner` for
`extract`. Add `set` (literal value or computed-from-prior-step value).
Both write to the chain-local scope from v0.6.3.

**Acceptance criteria.**
- `extract` step uses the same JSONPath evaluator as v0.3.2.
- `set` step accepts string, number, bool, or `$ref` to a prior-step
  output path.
- Pest tests covering both step types in isolation and in chain context.

**Out of scope.** Computed expressions (`a + b`) — that's the JS sandbox
we ruled out.

---

### v0.6.5 — `assert` step reusing v0.3 matchers
**Audience:** qc  **Size:** S  **Tags:** [workflow]
**Depends on:** v0.6.1, v0.3.3

**Problem.** Chain steps need assertions just like flat requests.

**Proposal.** `assert` step takes the same matcher list shape as a request's
Tests tab. Failure semantics (block / warn / continue) are governed by the
chain's `on-fail` policy (v0.6.8).

**Acceptance criteria.**
- All v0.3.3 matchers usable from a chain step.
- Test failure inside a chain produces a typed result in the run report.
- Pest test runs a 3-step chain with one assertion failure and verifies
  reporting.

**Out of scope.** Chain-level assertions ("did the whole chain take less
than 5s?") — captured by v0.4.2 timing histogram.

---

### v0.6.6 — Chain integrated into v0.4 runner (UI + CLI + reports)
**Audience:** both  **Size:** M  **Tags:** [workflow]
**Depends on:** v0.6.1, v0.4.1, v0.4.3

**Problem.** Chains are useless if they only run from a hand-written test.

**Proposal.** UI runner gets a "Run chain" mode (sibling to "Run folder").
CLI gains `php artisan postman-clone:run-chain <chain-name>` with the same
flag surface as `run`. Reports use the same JUnit/JSON writers but emit
chain-aware structure (suite = chain, testcase = step).

**Acceptance criteria.**
- Both UI and CLI invocations produce identical reports for the same chain.
- JUnit chain reports are a strict superset of flat-run reports (downstream
  parsers don't break).
- Pest tests cover both invocations.

**Out of scope.** Cross-chain scheduling — parked.

---

### v0.6.7 — `delay` step for rate-limit-friendly chains
**Audience:** dev  **Size:** S  **Tags:** [workflow] [good-first-issue]
**Depends on:** v0.6.1

**Problem.** Real APIs rate-limit. A chain that fires 10 requests in 100ms
gets throttled.

**Proposal.** `delay: { ms: 500 }` step. In the runner, this is a literal
async wait. Documented as the right tool when you need pacing; assertions
around timing belong in v0.3 not here.

**Acceptance criteria.**
- Min delay 1ms, max 60s (guard against accidental hour-long delays).
- CLI runner respects the delay (does not skip in `--bail` mode).
- Pest test validates timing with a tolerance.

**Out of scope.** Conditional delays. Use a `branch` step (post-v0.6).

---

### v0.6.8 — Failure recovery: continue / stop / retry-N
**Audience:** both  **Size:** S  **Tags:** [workflow]
**Depends on:** v0.6.1

**Problem.** A chain step can fail for many reasons — network blip, transient
500, real assertion failure. The chain author needs to choose how to react.

**Proposal.** Each step gets an optional `on_fail: stop | continue |
retry: { max: 3, backoff_ms: 500 }`. Default is `stop`. Retry uses
exponential backoff with the configured base.

**Acceptance criteria.**
- All three policies validated by the chain schema.
- Retry is reflected in the run report (each attempt as its own step
  result).
- Pest test for each policy.

**Out of scope.** Conditional retry based on error type — parked.

---

### v0.6.9 — Recipes in docs: login flow, paginated list, soft-delete cleanup
**Audience:** both  **Size:** S  **Tags:** [workflow] [good-first-issue]
**Depends on:** v0.6.1, v0.6.6

**Problem.** Documentation without recipes is a tutorial-shaped wishlist.

**Proposal.** Add `docs/recipes/` with three working chains: (a) login
→ extract token → call protected → logout, (b) paginated list walk
(loop until `next_page` is null), (c) soft-delete cleanup (list test data,
delete each).

**Acceptance criteria.**
- Each recipe is a real file under `docs/recipes/<name>/chain.yml` and
  runs green against a fixture API in tests.
- Each recipe has a 1-page README explaining the user pain it solves.
- README links from main `README.md`.

**Out of scope.** Auto-generated recipes from real production traffic — too
much surface, parked.

---

## v0.7 — Polish & Performance

**Target:** 2027-05
**Headline outcome:** Stays fast, accessible, and keyboard-driven at
5000-request collections.

**What good looks like at end of v0.7:**
- Opening a 5000-request collection feels indistinguishable from opening
  a 50-request one (no scroll lag, no startup spike).
- Cmd-K opens a command palette covering every action; power users never
  reach for a mouse.
- The workspace passes WCAG AA on the response panel and assertion editor.
- Theme tokens are editable from the settings drawer; brand integrators
  can match their app without forking CSS.

---

### v0.7.1 — Virtualized collection tree (react-window)
**Audience:** dev  **Size:** M  **Tags:** [platform]
**Depends on:** —

**Problem.** A 5000-request collection renders 5000 DOM nodes in the
sidebar tree. Scrolling lags. Initial render takes >1s.

**Proposal.** Replace the sidebar tree with `react-window` virtualization.
Only visible rows render; expansion state is managed in a lightweight
store. Folder open/close is instant regardless of size.

**Acceptance criteria.**
- 5000-row tree opens in <100ms p95 on a mid-tier laptop.
- Search (v0.7.2) interoperates with virtualization (highlight + jump-to).
- Playwright benchmark in `tests/visual/` records the p95 open-time for a
  5000-request fixture; CI fails if it regresses by >20%.

**Out of scope.** Lazy-load child folders from disk — collections are JSON,
load is bounded.

---

### v0.7.2 — Collection search (fuzzy on names + URLs + headers + body)
**Audience:** both  **Size:** M  **Tags:** [platform] [good-first-issue]
**Depends on:** v0.7.1

**Problem.** Finding a request in a 5000-row tree by hand is impossible.

**Proposal.** Search field above the tree. Fuzzy match (Fuse.js or
fuzzysort) over: request name, URL, every header value, body text.
Results live-filter the virtualized tree; matched substrings are
highlighted.

**Acceptance criteria.**
- Search responsiveness under 50ms for 5000 requests.
- Match highlighting works across all four target fields.
- Vitest tests for each field type.

**Out of scope.** Saved searches — parked.

---

### v0.7.3 — Response streaming: chunked render + paged viewer for >5MB bodies
**Audience:** dev  **Size:** L  **Tags:** [platform]
**Depends on:** v0.2.2

**Problem.** A 50 MB response freezes the SPA. Today the executor reads
the whole body into memory and ships it to the SPA in one chunk.

**Proposal.** Stream the response body to disk on the server side. The
SPA fetches it through a paged endpoint (chunks of N KB) on demand. The
viewer renders the first N pages eagerly, then lazy-loads on scroll.

**Acceptance criteria.**
- 50 MB response loads in the viewer with <100 MB SPA memory and no UI
  freeze.
- Server-side disk usage is bounded (configurable per-response cap).
- Pest test exercises the streaming path with a 10 MB fixture.
- Vitest test on the lazy-load.

**Out of scope.** SSE / chunked-streaming protocols on the *response* side
(as the connection itself) — parked.

---

### v0.7.4 — Monaco worker prewarm on idle
**Audience:** dev  **Size:** S  **Tags:** [platform]
**Depends on:** v0.2.2

**Problem.** First Monaco mount has a noticeable warm-up cost (workers,
language services). The user feels it the first time they open a body.

**Proposal.** When the SPA is idle (`requestIdleCallback`), pre-instantiate
a hidden Monaco instance to warm the worker bundle and language services.
Discard after warm-up; subsequent real mounts hit the warmed cache.

**Acceptance criteria.**
- First-real-mount p95 latency drops by ≥40% in a benchmark.
- Idle work yields to user input (no input lag).
- Vitest test asserts the warm-up scheduling.

**Out of scope.** Other heavy modules — they don't have the same cold start.

---

### v0.7.5 — Keyboard-first: command palette, send hotkey, tab-switcher
**Audience:** dev  **Size:** M  **Tags:** [platform]
**Depends on:** —

**Problem.** Power users want a mouse-free workflow. Today: Send button is
mouse-only, no command palette, no tab navigation hotkeys.

**Proposal.** Command palette (`Cmd-K`) listing every action with fuzzy
search, recent, and pinned. Hotkeys: `Cmd-Enter` send, `Cmd-Shift-K`
quick tab switcher (recent tabs first), `Cmd-/` help overlay listing all
hotkeys. Hotkeys configurable via a JSON file (parked future).

**Acceptance criteria.**
- All actions in the command palette are also discoverable through the UI
  (no hidden-only commands).
- Help overlay lists every hotkey with a description.
- Vitest tests for palette open/search/execute and each hotkey.
- Accessibility: palette is screen-reader-friendly.

**Out of scope.** User-configurable hotkeys — `good-first-issue` follow-up.

---

### v0.7.6 — Accessibility pass: ARIA, focus order, contrast, screen-reader response panel
**Audience:** both  **Size:** M  **Tags:** [platform]
**Depends on:** —

**Problem.** The workspace has not been audited against WCAG. Some color
tokens fail contrast; focus order skips around; the response panel is not
screen-reader-friendly.

**Proposal.** Full WCAG-AA pass: ARIA labels on all interactive elements,
explicit focus order, contrast tokens audited and adjusted (with
visual snapshots), screen-reader-friendly response panel (status announced,
body excerpt readable with `aria-live` for run progress).

**Acceptance criteria.**
- axe-core finds zero AA violations on every primary view.
- Tab order is documented and tested.
- Vitest accessibility tests on the response viewer, request editor,
  Tests tab, runner UI.

**Out of scope.** WCAG AAA — out of scope, document AAA gaps as known issues.

---

### v0.7.7 — Theme tokens editable from settings drawer
**Audience:** both  **Size:** S  **Tags:** [platform] [good-first-issue]
**Depends on:** —

**Problem.** Brand integrators want the workspace to match their app
(`--pc-primary`, font, radius). Today they fork CSS.

**Proposal.** Add a "Theme" section in the settings drawer with color
pickers and number inputs for the documented `--pc-*` tokens. Changes
preview live; saving persists to a per-developer override file
(gitignored, like env overrides). Reset to default in one click.

**Acceptance criteria.**
- All documented `--pc-*` tokens are editable (matching the spec list).
- Live preview does not require a reload.
- Pest test for the persistence layer.
- Vitest test for the picker UI.

**Out of scope.** Importing a Postman color theme — parked.

---

### v0.7.8 — Visual regression test harness (Playwright + screenshot baselines)
**Audience:** dev  **Size:** M  **Tags:** [platform]
**Depends on:** —

**Problem.** SPA-level changes (CSS, layout, theme) regress without anyone
noticing until visual inspection.

**Proposal.** Add Playwright-based visual regression: baseline screenshots
of every primary view (workspace, request editor with each body type,
response viewer with each status, runner, chains). Stored under
`tests/visual/__screenshots__/`. CI fails on diff above a configurable
threshold; a contributor command updates baselines after intentional changes.

**Acceptance criteria.**
- All primary views have a baseline.
- CI runs the harness on every PR.
- Threshold and update-baseline command are documented.
- Cross-platform stability (Linux baselines work in CI; macOS dev-time
  diffs documented and ignorable).

**Out of scope.** Cross-browser visual matrix — Chromium only in v0.7.

---

### v0.7.9 — Lint warnings for collections >1000 requests without folders
**Audience:** both  **Size:** S  **Tags:** [platform]
**Depends on:** —

**Problem.** Collections grow flat, then they become unsearchable, then
they become a 5000-row scroll. By the time someone notices, restructuring
is painful.

**Proposal.** On collection load, lint and surface warnings: "1247
requests in flat list — consider folders", "duplicate request name",
"unused environment variable". Warnings appear in a non-modal banner
with a "dismiss for this collection" affordance.

**Acceptance criteria.**
- Three lint rules implemented; framework supports adding more in a
  contributor PR.
- Dismiss state persists per developer per collection.
- Pest tests for each rule.
- Vitest test for the banner.

**Out of scope.** Auto-restructure — too opinionated, parked.

---

## Parking lot (Post-v1.x)

Real ideas, intentionally not promised in the 12 months. Each is parked
for a stated reason. Items move into a milestone only when the reason
no longer holds and a maintainer writes the user-story-and-criteria block.

| Item | Reason parked |
|---|---|
| MCP server | Different audience axis (AI agents, not human devs/QC). Don't dilute the human-pain focus. Revisit after v0.7. |
| `postman-clone:generate` from `routes/api.php` | TicketScape already has a curated collection. Useful for greenfield consumers; not on the dev/QC critical path. |
| Per-user history & env partitioning | Multi-user concerns. Current per-developer JSON override model covers solo-dev workflows. Revisit if/when prod-ready hosting becomes a goal. |
| Full audit log | Pairs with per-user partitioning. Same trigger. |
| JS sandbox (pre-request / test scripts) | Explicitly off the table — too much surface area. Use the typed assertion + chain DSL. |
| Mock servers | Real value, large new subsystem. Revisit after v0.6 chains; chains may obsolete some mock use cases. |
| WebSocket / GraphQL-first-class / gRPC / SSE clients | Protocol expansion; none on the critical pain path. Revisit per protocol on demand. |
| OpenAPI → collection import | Import surface; revisit when a new consumer ships and needs onboarding. |
| Insomnia import | Same trigger. |
| UI write-back to collection JSON file | Risky; needs a round-trip-safe serializer. Stays risky. |
| OAuth2 authorization-code (browser-popup) flow | Defer until a consumer asks. |
| Cross-run trends / dashboards | After v0.5.8 diff is in production for a while. |
| Encrypted bundles | After v0.5.4 bundle format stabilizes. |
| User-configurable hotkeys | `good-first-issue` follow-up to v0.7.5. |
| Public unauthenticated permalinks | Opt-in feature — revisit if a real use case appears. |
| Container CI recipes (Dockerfile + image) | After v0.4.8 baseline recipes prove out. |

---

## How to contribute

1. Pick an item tagged `good-first-issue`. Read its acceptance criteria
   and out-of-scope sections — both are non-negotiable boundaries.
2. Open a draft PR referencing the item ID (`v0.2.1`).
3. Match the existing test style (Pest for PHP, Vitest for SPA). PHPStan
   level 5 must stay clean.
4. If you find scope creep, file a follow-up item rather than expanding
   the current PR.

If you have a user-pain idea not on the backlog, open an issue with the
template: who feels the pain, what they tried, what the desired outcome
is. Maintainers convert valid pain into a backlog item.
