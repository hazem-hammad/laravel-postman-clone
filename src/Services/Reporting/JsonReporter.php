<?php

namespace HazemHammad\PostmanClone\Services\Reporting;

use HazemHammad\PostmanClone\Models\RunSession;

/**
 * v0.4.5 — machine-readable JSON reporter for custom dashboards. Sibling
 * to {@see JunitXmlReporter}: same lifecycle, different audience. The
 * JUnit output targets CI test-result viewers (GitHub Actions, GitLab,
 * Bitbucket); this one targets bespoke tooling — dashboards, slack bots,
 * downstream aggregators — that wants a stable, typed shape it can pull
 * apart with `jq` or any JSON parser.
 *
 * Schema documented in `docs/specs/2026-05-11-run-report-schema.md`.
 *
 * Design notes:
 *
 *  - Timestamps are ISO 8601 UTC with a trailing `Z`. The runner saves
 *    `started_at` / `ended_at` as Carbon instances; we coerce both to UTC
 *    explicitly so a server in a non-UTC timezone still emits the
 *    canonical wire format.
 *  - Item `status` is the four-state taxonomy the spec promises:
 *    `passed` | `failed` | `error` | `skipped`. We derive it from the
 *    runner's `ok` + `error_kind` fields the same way the JUnit reporter
 *    chooses between `<failure>` and `<error>` — assertion failures
 *    are `failed`, transport / pre-flight errors are `error`.
 *  - The file written by the caller MUST end with a trailing newline
 *    (POSIX convention), so `close()` appends one before returning.
 *  - Output uses `JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES` so it stays
 *    human-greppable when committed as a CI artefact, and URLs / paths
 *    don't get mangled by backslash-escapes.
 */
class JsonReporter implements ReporterInterface
{
    private ?RunSession $session = null;

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $items = [];

    /**
     * Snapshot of session totals from `session.finished` — we prefer this
     * over recounting our buffered items because the session aggregate is
     * the source of truth (it sees aborted / unresolved-variable cases
     * even when we may have missed an intermediate event).
     *
     * @var array{total:int,passed:int,failed:int,skipped:int}|null
     */
    private ?array $finalTotals = null;

    public function open(RunSession $session): void
    {
        $this->session = $session;
        $this->items = [];
        $this->finalTotals = null;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function event(string $type, array $payload): void
    {
        if ($type === 'request.skipped') {
            $this->items[] = [
                'request_path' => $this->pathFromPayload($payload),
                'request_name' => (string) ($payload['request_name'] ?? 'request'),
                'status' => 'skipped',
                'timing_ms' => 0,
                'response_status' => null,
                'assertions' => [],
            ];
            return;
        }

        if ($type === 'request.finished') {
            $this->items[] = $this->buildFinishedItem($payload);
            return;
        }

        if ($type === 'session.finished') {
            $this->finalTotals = [
                'total' => (int) ($payload['total'] ?? 0),
                'passed' => (int) ($payload['passed'] ?? 0),
                'failed' => (int) ($payload['failed'] ?? 0),
                'skipped' => (int) ($payload['skipped'] ?? 0),
            ];
        }
    }

    public function close(): string
    {
        $session = $this->session;

        $doc = [
            'run_session_id' => $session?->id ?? 0,
            'started_at' => $this->formatTimestamp($session?->started_at),
            'ended_at' => $this->formatTimestamp($session?->ended_at),
            'env' => $session?->environment_id,
            'total' => $this->finalTotals['total'] ?? count($this->items),
            'passed' => $this->finalTotals['passed'] ?? $this->countItemsByStatus('passed'),
            'failed' => $this->finalTotals['failed'] ?? $this->countItemsByStatus('failed'),
            'skipped' => $this->finalTotals['skipped'] ?? $this->countItemsByStatus('skipped'),
            'items' => $this->items,
        ];

        $json = json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            // json_encode only fails on malformed UTF-8 or recursion — both
            // are runner bugs, not user errors. Fall back to a minimal
            // skeleton so CI still gets a parseable artefact.
            $json = '{"run_session_id":' . ($session?->id ?? 0) . ',"error":"json_encode_failed"}';
        }

        return $json . "\n";
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function buildFinishedItem(array $payload): array
    {
        $ok = (bool) ($payload['ok'] ?? false);
        $errorKind = $payload['error_kind'] ?? null;
        $status = $ok ? 'passed' : ($errorKind !== null ? 'error' : 'failed');

        $assertions = [];
        $evaluation = $payload['evaluation'] ?? null;
        if (is_array($evaluation) && isset($evaluation['outcomes']) && is_array($evaluation['outcomes'])) {
            foreach ($evaluation['outcomes'] as $outcome) {
                if (! is_array($outcome)) {
                    continue;
                }
                $assertions[] = [
                    'matcher' => (string) ($outcome['matcher'] ?? 'assertion'),
                    'operator' => (string) ($outcome['operator'] ?? 'unknown'),
                    'expected' => $outcome['expected'] ?? null,
                    'actual' => $outcome['actual'] ?? null,
                    'ok' => (bool) ($outcome['ok'] ?? false),
                ];
            }
        }

        $item = [
            'request_path' => $this->pathFromPayload($payload),
            'request_name' => (string) ($payload['request_name'] ?? 'request'),
            'status' => $status,
            'timing_ms' => (int) ($payload['timing_ms'] ?? 0),
            'response_status' => isset($payload['response_status']) ? (int) $payload['response_status'] : null,
            'assertions' => $assertions,
        ];

        if ($status === 'error') {
            $item['error_kind'] = (string) $errorKind;
            $item['error_message'] = (string) ($payload['error_message'] ?? $errorKind);
        }

        return $item;
    }

    /**
     * Derive a stable, slash-delimited request path for the dashboard
     * consumer. The runner doesn't currently track folder breadcrumbs in
     * the reporter payload (v0.6 chains will add that), so for now we
     * fall back to the request name. Splitting this out keeps the call
     * sites uniform and makes the path field forward-compatible.
     *
     * @param array<string, mixed> $payload
     */
    private function pathFromPayload(array $payload): string
    {
        $path = $payload['request_path'] ?? null;
        if (is_string($path) && $path !== '') {
            return $path;
        }
        return (string) ($payload['request_name'] ?? 'request');
    }

    private function countItemsByStatus(string $status): int
    {
        return count(array_filter($this->items, static fn (array $i): bool => ($i['status'] ?? null) === $status));
    }

    /**
     * Coerce any Carbon-like instance to ISO 8601 UTC with a `Z` suffix.
     * `null` becomes an empty string so the shape stays predictable for
     * consumers that key off `started_at` / `ended_at` directly.
     */
    private function formatTimestamp(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if ($value instanceof \DateTimeInterface) {
            // Convert through the Unix timestamp so the source timezone is
            // discarded — `setTimezone` on a Carbon clone would otherwise
            // mutate by reference in some PHP versions. UTC-with-Z is the
            // canonical wire format consumers expect.
            return (new \DateTimeImmutable('@' . $value->getTimestamp()))
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s\Z');
        }
        return (string) $value;
    }
}
