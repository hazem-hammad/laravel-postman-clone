# Run bundle schema (v0.5.4)

Stable, versioned envelope produced by `RunBundleExporter` and consumed by
`RunBundleImporter` (Task 7). A bundle captures **one run** along with
*enough surrounding context* that a teammate on a different machine can
re-run the exact request — without ever importing the whole collection or
sharing secret values.

A bundle is a single JSON file. Exporting from a run produces a download
named `run-{id}-bundle.json`. The same file goes back in via the importer.

## Stability contract

- `bundle_version` is **the** compatibility flag. Importer accepts `1` only
  for v0.5.x. Future schema-breaking changes bump this integer.
- Top-level keys listed below are stable across v0.5.x.
- Additive changes (new top-level keys, new fields inside `run`) ship in
  minor versions. Existing field names and types never change without a
  major bump.
- Consumers MUST ignore unknown fields.

## File layout

- One JSON document per run.
- Encoded UTF-8, no BOM.
- Pretty-printed with two-space indent (matches the run-report convention).
- Forward slashes left unescaped — URLs stay human-readable.

## Top-level shape

```json
{
  "bundle_version": 1,
  "exported_at": "2026-05-11T18:30:00Z",
  "exporter": "postman-clone/0.5.0-dev",
  "collection_slice": {
    "name": "TicketScape API",
    "requests": [
      { "name": "Login", "request": { "method": "POST", "header": [...], "url": {...}, "body": {...} } }
    ]
  },
  "environment": {
    "id": "staging",
    "variables": [
      { "name": "host", "value": "api.example.com", "is_secret": false },
      { "name": "token", "value": "<redacted>",     "is_secret": true  }
    ]
  },
  "run": {
    "id": 42,
    "method": "POST",
    "url_raw": "{{host}}/login",
    "url_resolved": "https://api.example.com/login",
    "response_status": 200,
    "timing_ms": 142,
    "request_payload_json": {...},
    "response_headers_json": {...},
    "response_body": "...",
    "response_body_truncated": false,
    "response_size_bytes": 11,
    "assertions": [
      { "id": "a1", "matcher": "status", "operator": "equals", "expected": 200, "actual": 200, "ok": true, "reason": null }
    ],
    "extracted": {"token": "xyz"},
    "created_at": "2026-05-11T10:00:00Z",
    "bundle_metadata": {
      "body_truncated_at_export": false
    }
  }
}
```

## Field details

### `collection_slice.requests`

Each entry is the **single-item Postman v2.1 shape** produced by
`PostmanFragmentExporter` (Task 3) — `{name, request: {method, header, url, body?, auth?}, ...}`.
By design we only emit the request the run actually executed, not the full
collection. Importer treats this slice as a mini-collection it can append
to a chosen target.

When the source run was ad-hoc (no `collection_id`), `collection_slice.name`
falls back to `"Ad-hoc"` and the request name comes from `Run.request_name`
or `"{METHOD} {url}"`.

### `environment.variables`

Resolved environment used by the run. Secrets are stripped:

- `is_secret: true`  → `value` is the literal string `"<redacted>"`.
- `is_secret: false` → `value` is the resolved string.

Detection reuses `EnvironmentResolver::resolve()`'s `is_secret` flag — the
heuristic is "matches an env var whose key contains a sensitive keyword"
(see `EnvironmentResolver::isSecretValue`). False positives are acceptable;
false negatives (leaking a real secret) are not.

When the source run had no `environment_id`, this whole block is omitted.

### `run.response_body`

Hard cap of **5 MB** at export time. If the stored body is larger, the
exporter truncates it to 5 MB and sets
`run.bundle_metadata.body_truncated_at_export: true`. The flag is always
present (false when no truncation happened) so importers can detect it
without a `hasOwnProperty` check.

The original `Run.response_body_truncated` (set by the runner) is preserved
verbatim — it means "the runner truncated this when capturing the
response", and is orthogonal to the bundle-level cap.

### `run.assertions` / `run.extracted`

Renamed from the model's `assertions_json` / `extracted_json` for human
readability in the JSON file. Both are nullable; an empty assertions array
collapses to `null` to match the model's nullable column.

### `bundle_metadata`

Reserved object inside `run` for exporter-side flags. Currently only
`body_truncated_at_export`. Future flags (e.g. `secrets_redacted_count`)
land here without bumping `bundle_version`.

## Out of scope

- Encrypted bundles (parked for v1.x).
- Multi-run bundles — one run per file. Tooling can zip multiples if it
  wants batch transfer.
- Round-tripping the whole parent collection — by design we keep bundles
  small and focused on reproducing the failure.
