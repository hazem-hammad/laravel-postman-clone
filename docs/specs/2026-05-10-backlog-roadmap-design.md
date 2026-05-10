# postman-clone backlog & roadmap — design

**Date:** 2026-05-10
**Status:** approved
**Companion:** [`docs/backlog.md`](../backlog.md) — the live, item-level roadmap.
**Supersedes:** the slim `docs/backlog.md` shipped with v0.1.0 (Monaco / MCP /
parity dump).

---

## 1. Why this exists

v0.1.0 shipped May 2 2026 with a working three-pane workspace, server-side
Guzzle execution, SQLite history, env overrides, GitHub issue creation, and 70
tests at PHPStan level 5. The package is usable. It is not yet *productive* for
the two audiences who actually open it every day:

- **Developers** — write requests, switch envs, debug responses, share repros.
- **QC / QA** — run regression sweeps, declare contracts, file reproducible
  bugs.

The previous backlog (`v0.2 polish` / `v0.3 power tools` / `Post-v0.x` dump)
read as a feature wishlist. It did not name the people whose pain it solved or
the order in which their pain should be reduced. This document fixes that.

## 2. Goals

1. Give devs and QC a 12-month roadmap with one anchoring outcome per release.
2. Make every item independently implementable: user story, acceptance
   criteria, test plan, out-of-scope, dependencies.
3. Stay self-hosted, no-cloud, OSS-friendly, and PHPStan-L5-clean.
4. Make it trivial for an external contributor to pick a `good-first-issue`
   and submit a PR without TicketScape-specific context.

## 3. Non-goals

- No JavaScript sandbox in core. Pre-request / test scripts (Postman-style
  JS execution) stay out — too much surface area for an OSS package and
  hostile to declarative review. Use the typed assertion + chain DSL instead.
- No SaaS / cloud-sync workspace. Everything runs in the consumer's Laravel
  app. No telemetry by default.
- No "prototype now, harden later" items. Every backlog entry has a test plan;
  shipping does not regress static analysis or coverage.
- No retroactive Postman parity for its own sake. Mock servers, WebSocket /
  gRPC / SSE first-class clients, OpenAPI / Insomnia import — all real,
  all parked, all revisited only when a backlog item makes them critical-path.

## 4. Audience-driven framing

Both audiences are first-class. Items carry an `audience` tag:

| audience | meaning |
|---|---|
| `dev` | Pain is felt by developers writing/debugging requests |
| `qc` | Pain is felt by testers running suites and filing bugs |
| `both` | Pain is shared; solving it lifts both audiences |

A balanced backlog (~⅓ each) is healthier than over-indexing on one audience.
The 51 v0.x items split 18 dev / 14 qc / 19 both.

## 5. Structuring approach

**Milestone-themed + cross-cutting tags.** Six versioned milestones; each has
one anchoring theme that names the user pain it removes. Within a milestone,
tags (`audience`, `size`, `theme`, `good-first-issue`, `breaking`,
`depends-on`) make the list filterable.

Considered and rejected:

- **Track-based swimlanes** — more flexible for a real squad, but loses the
  release narrative needed for a 12-month roadmap.
- **Outcome-driven KPIs** — strongest justification per item but requires
  baselines we don't have, and feels contrived in an OSS context.

## 6. Milestone map

| Version | Target | Theme | Headline outcome |
|---|---|---|---|
| v0.2 | 2026-07 | Editor & Variables | Devs never wonder if their request is well-formed before sending. |
| v0.3 | 2026-09 | Assertions & Schema | QC declares contracts and gets pass/fail without writing JS. |
| v0.4 | 2026-11 | Runner & CI | Regression sweeps run from the UI or `php artisan postman-clone:run` in CI. |
| v0.5 | 2027-01 | Sharing & Reproducibility | Any failure becomes a teammate's exact reproduction in one click. |
| v0.6 | 2027-03 | Workflows & Chaining | Chain requests with a typed declarative DSL — no JS sandbox. |
| v0.7 | 2027-05 | Polish & Performance | Stays fast, accessible, keyboard-driven at 5000-request collections. |

Order rationale: **Editor → Assertions → Runner** is the deliberate critical
path. You cannot build a useful regression runner without assertions; you
cannot author useful assertions without a tolerable editor. Sharing comes
fourth because it depends on having something *worth* sharing (asserted runs).
Workflows come fifth because chains compose v0.3 assertions and v0.4 runner
output. Polish closes the cycle — done last because it should not pre-empt
features that change the surface it polishes.

## 7. Item template

Every item in `backlog.md` follows this shape:

```markdown
### vX.Y.N — <Title>
**Audience:** dev | qc | both
**Size:** S (≤1 day) | M (2–4 days) | L (≥1 week)
**Tags:** [theme] [good-first-issue?] [breaking?]
**Depends on:** vX.Y.M, …

**Problem.** One sentence on the user-visible pain.
**Proposal.** 2–4 sentences on the chosen solution (not implementation steps).
**Acceptance criteria.**
- 3–5 bullets, each independently verifiable.
- Last bullet is always a test plan.

**Out of scope.** What this item explicitly does NOT do.
```

Sizing guidance:

- **S** — one engineer, ≤1 day, no architectural decisions. Most
  `good-first-issue` candidates live here.
- **M** — one engineer, 2–4 days, may touch 2–3 layers (HTTP / service / SPA).
- **L** — one engineer, ≥1 week, or requires an upstream design discussion
  before starting (e.g., the chain DSL spec).

## 8. Tag taxonomy

| Tag | Type | Meaning |
|---|---|---|
| `audience` | enum | `dev` / `qc` / `both` |
| `size` | enum | `S` / `M` / `L` |
| `theme` | enum | `editor` / `assertions` / `runner` / `sharing` / `workflow` / `platform` |
| `good-first-issue` | bool | Bounded scope, no TicketScape context, ideal for OSS contributors |
| `breaking` | bool | Requires a config flag, migration, or deprecation cycle |
| `depends-on` | list | Other backlog item IDs that must ship first |

A milestone may contain items from any theme (e.g. v0.3 is "Assertions &
Schema" but item 0.3.6 carries the `workflow` theme tag because it bridges to
v0.6). Theme tag follows the *nature* of the work; milestone follows the
*release* it ships in.

## 9. Parking lot rationale

These items are real but explicitly not promised in the 12 months. Each is
parked for a stated reason:

- **MCP server** — different audience axis (AI agents, not human devs/QC).
  Don't dilute the human-pain focus. Revisit after v0.7 or when an explicit
  AI-tooling milestone is justified.
- **`postman-clone:generate` (scaffold collection from `routes/api.php`)** —
  TicketScape already maintains a curated collection. Useful for greenfield
  consumers but not on the dev/QC critical path.
- **Per-user history & env partitioning** — multi-user concerns; current
  per-developer JSON override model already covers solo-dev workflows.
  Revisit if/when prod-ready hosting becomes a goal.
- **Full audit log** — pairs with the above; same trigger.
- **JS sandbox (pre-request / test scripts)** — explicitly off the table.
  See §3.
- **Mock servers** — real value but a large new subsystem; revisit once
  v0.6 chains exist (chains may obsolete some mock use cases).
- **WebSocket / GraphQL-first-class / gRPC / SSE** — protocol expansion;
  none on the critical pain path. Revisit per protocol when a consuming
  team asks.
- **OpenAPI → collection / Insomnia import** — import surface; revisit when
  a new consumer ships and needs onboarding from a non-Postman source.
- **UI write-back to collection JSON file** — flagged risky in original
  backlog (round-trip-safe serializer required). Stays risky.
- **Theme tokens editable via UI** — moved *into* v0.7.7. The originally
  parked item is no longer parked.

## 10. Governance

**How items move.** Items can move milestones if scope changes, but the
audience and acceptance criteria do not. Moving an item is a one-line note
in the relevant section.

**How a release closes.** A milestone ships when every item flagged for it
is `done` (acceptance criteria satisfied + tests merged). Items that miss
the cut are explicitly moved, not silently rolled.

**How contributors pick.** External contributors filter `good-first-issue`
tag. The item's "Out of scope" section is a non-negotiable boundary — PRs
expanding scope get a polite redirect to a follow-up item.

**How new items enter.** A user-pain report becomes a backlog item only when
a maintainer writes the user-story-and-criteria block. No "TBD" entries.
No items without a test plan.

## 11. Success criteria for this roadmap

1. By v0.4 a QC engineer can run the full TicketScape Postman collection in
   CI with assertions and get a JUnit report.
2. By v0.5 a dev who hits a 500 in the SPA can produce a one-click GitHub
   issue with the full request/response/timing/env name in the body.
3. By v0.7 the package handles a 5000-request collection without a
   noticeable scroll lag and passes WCAG AA on the workspace.
4. At every release boundary, PHPStan stays at level 5, every new feature
   has a test, and `good-first-issue` items remain a real on-ramp for
   external contributors.

## 12. Open questions

None at design approval. Future questions will surface as items move from
`pending` to `in-progress` and acceptance criteria get challenged by
implementation reality.
