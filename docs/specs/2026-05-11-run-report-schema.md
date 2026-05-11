# Run report JSON schema (v0.4.5)

Stable, versioned shape emitted by `JsonReporter` for every
`CollectionRunner` invocation. Targets bespoke dashboards, slack bots,
trend trackers — any tooling that wants a typed view of a run session
without screen-scraping the JUnit XML.

Sibling to the JUnit reporter: same lifecycle, same source events,
different audience. Use JUnit when you want native test-result viewing
in GitHub Actions / GitLab CI / Bitbucket Pipelines; use this when you
want to feed runs into custom tooling.

## Stability contract

- The top-level keys listed below are stable across v0.4.x.
- Additive changes (new top-level keys, new item fields) ship in minor
  versions. Existing field names and types never change without a major
  bump.
- Consumers MUST ignore unknown fields.

## File layout

- One JSON document per session.
- Encoded UTF-8, no BOM.
- Pretty-printed with two-space indent.
- Forward slashes left unescaped (URLs and paths stay human-readable).
- Always ends with a trailing newline (`\n`, POSIX convention).

## Top-level shape

```json
{
  "run_session_id": 42,
  "started_at": "2026-05-11T18:00:00Z",
  "ended_at":   "2026-05-11T18:00:03Z",
  "env": "staging",
  "total": 5,
  "passed": 4,
  "failed": 1,
  "skipped": 0,
  "items": [ ... ]
}
```

| Field            | Type             | Notes                                                                                          |
| ---------------- | ---------------- | ---------------------------------------------------------------------------------------------- |
| `run_session_id` | `int`            | Primary key of the `run_sessions` row that drove this report.                                  |
| `started_at`     | `string`         | ISO 8601 UTC, `Z` suffix. Empty string if the session never started.                           |
| `ended_at`       | `string`         | ISO 8601 UTC, `Z` suffix. Empty string if the session never finished (e.g. aborted mid-flight). |
| `env`            | `string \| null` | Environment id used for variable resolution, or `null` if the session ran without an env.      |
| `total`          | `int`            | Total requests the runner walked over (including skipped).                                     |
| `passed`         | `int`            | Items with `status: passed`.                                                                   |
| `failed`         | `int`            | Items with `status: failed` (assertion failure).                                               |
| `skipped`        | `int`            | Items with `status: skipped` (filtered out).                                                   |
| `items`          | `array`          | One entry per request in walk order. May be empty.                                             |

### Note on totals

The `passed` / `failed` / `skipped` counts come from the session
aggregate (`run_sessions.summary_json`), which the runner updates
incrementally. Transport-level errors are counted in the session's
`failed` total — they are user-visible failures, just not assertion
failures. The `items[].status === "error"` taxonomy below is finer-
grained than the totals and is the right field to filter on when you
want to distinguish "test failed" from "request couldn't even run".

## Item shape

```json
{
  "request_path": "auth/login",
  "request_name": "Login",
  "status": "passed",
  "timing_ms": 142,
  "response_status": 200,
  "assertions": [
    { "matcher": "status", "operator": "equals", "expected": 200, "actual": 200, "ok": true }
  ]
}
```

| Field             | Type             | Notes                                                                                                          |
| ----------------- | ---------------- | -------------------------------------------------------------------------------------------------------------- |
| `request_path`    | `string`         | Folder-breadcrumb path to the request. Falls back to `request_name` until v0.6 chains add real breadcrumbs.    |
| `request_name`    | `string`         | The request's name as it appears in the collection.                                                            |
| `status`          | `string`         | One of `passed` \| `failed` \| `error` \| `skipped` (see below).                                               |
| `timing_ms`       | `int`            | Round-trip time. `0` for skipped items.                                                                        |
| `response_status` | `int \| null`    | HTTP status returned. `null` for skipped items and transport errors that never got a response.                 |
| `assertions`      | `array`          | One entry per evaluated assertion. Empty when the request had no assertions or was skipped/errored pre-eval.   |

### Error fields (only present when `status === "error"`)

| Field           | Type     | Notes                                                                                       |
| --------------- | -------- | ------------------------------------------------------------------------------------------- |
| `error_kind`    | `string` | Stable token: `timeout`, `dns`, `tls`, `network`, `unresolved_variable`, etc.               |
| `error_message` | `string` | Human-readable detail. Safe to display but not machine-parseable across runner versions.    |

### Status taxonomy

- `passed` — request completed AND every assertion's `ok` is true.
- `failed` — request completed BUT at least one assertion's `ok` is false.
- `error` — request never completed (transport / pre-flight error such as
  timeout, DNS, TLS, or unresolved variable). `error_kind` and
  `error_message` are populated; `assertions` is empty.
- `skipped` — request filtered out by `--filter=tag:...`. Totals still
  include it under `skipped`.

## Assertion shape

```json
{ "matcher": "status", "operator": "equals", "expected": 200, "actual": 200, "ok": true }
```

| Field      | Type             | Notes                                                                                                |
| ---------- | ---------------- | ---------------------------------------------------------------------------------------------------- |
| `matcher`  | `string`         | What was checked: `status`, `header`, `body`, `json`, `schema`, etc. (see `AssertionDefinition`).    |
| `operator` | `string`         | How: `equals`, `contains`, `matches`, `lt`, `gt`, etc.                                               |
| `expected` | `mixed`          | The expected value, as authored. Type matches the matcher (often `int` or `string`).                 |
| `actual`   | `mixed`          | The observed value pulled from the response. `null` if the matcher couldn't resolve it.              |
| `ok`       | `bool`           | `true` when the assertion held, `false` when it didn't.                                              |

## Round-trip guarantee

Every document the reporter emits parses with vanilla `json_decode($s, true)`
without error. CI consumers can rely on `jq .total report.json` or any
equivalent.

## Versioning

Bump the date in this file's name (and add a `schema_version` field) when
introducing a breaking change. Until then, this document IS the schema.
