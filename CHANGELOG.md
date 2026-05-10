# Changelog

All notable changes to `hazem-hammad/postman-clone` are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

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

[0.2.0]: https://github.com/hazem-hammad/postman-clone/releases/tag/v0.2.0
[0.1.0]: https://github.com/hazem-hammad/postman-clone/releases/tag/v0.1.0
[Unreleased]: https://github.com/hazem-hammad/postman-clone/compare/v0.2.0...HEAD
