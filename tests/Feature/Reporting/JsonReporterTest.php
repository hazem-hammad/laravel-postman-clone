<?php

use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Reporting\JsonReporter;

function jsonSession(int $id = 42, ?string $env = 'staging'): RunSession
{
    $session = new RunSession();
    $session->id = $id;
    $session->collection_id = 'cfg:demo';
    $session->environment_id = $env;
    $session->status = 'pending';
    $session->started_at = \Illuminate\Support\Carbon::parse('2026-05-11T18:00:00Z');
    $session->ended_at = \Illuminate\Support\Carbon::parse('2026-05-11T18:00:03Z');
    return $session;
}

function decodeReport(string $json): array
{
    expect(str_ends_with($json, "\n"))->toBeTrue();
    /** @var array<string, mixed>|null $decoded */
    $decoded = json_decode($json, true);
    expect($decoded)->toBeArray();
    return $decoded;
}

it('emits an empty report shape for a session with no items', function (): void {
    $reporter = new JsonReporter();
    $reporter->open(jsonSession());
    $reporter->event('session.started', ['session_id' => 42]);
    $reporter->event('session.finished', [
        'session_id' => 42, 'status' => 'passed',
        'total' => 0, 'passed' => 0, 'failed' => 0, 'skipped' => 0,
    ]);
    $out = $reporter->close();

    $doc = decodeReport($out);
    expect($doc['run_session_id'])->toBe(42);
    expect($doc['env'])->toBe('staging');
    expect($doc['total'])->toBe(0);
    expect($doc['passed'])->toBe(0);
    expect($doc['failed'])->toBe(0);
    expect($doc['skipped'])->toBe(0);
    expect($doc['items'])->toBe([]);
    expect($doc['started_at'])->toBe('2026-05-11T18:00:00Z');
    expect($doc['ended_at'])->toBe('2026-05-11T18:00:03Z');
});

it('classifies each item as passed | failed | error | skipped per the schema', function (): void {
    $reporter = new JsonReporter();
    $reporter->open(jsonSession());

    // 1. passed
    $reporter->event('request.finished', [
        'request_name' => 'GET /health', 'ok' => true,
        'response_status' => 200, 'timing_ms' => 142, 'error_kind' => null,
        'evaluation' => ['passed' => true, 'outcomes' => [[
            'matcher' => 'status', 'operator' => 'equals',
            'expected' => 200, 'actual' => 200, 'ok' => true,
        ]], 'extracted' => []],
    ]);
    // 2. failed (assertion)
    $reporter->event('request.finished', [
        'request_name' => 'POST /login', 'ok' => false,
        'response_status' => 500, 'timing_ms' => 89, 'error_kind' => null,
        'evaluation' => ['passed' => false, 'outcomes' => [[
            'matcher' => 'status', 'operator' => 'equals',
            'expected' => 200, 'actual' => 500, 'ok' => false,
            'reason' => 'status: expected 200, got 500',
        ]], 'extracted' => []],
    ]);
    // 3. error (transport)
    $reporter->event('request.finished', [
        'request_name' => 'GET /timeout', 'ok' => false,
        'response_status' => null, 'timing_ms' => 5000,
        'error_kind' => 'timeout', 'error_message' => 'cURL error 28: timed out',
        'evaluation' => null,
    ]);
    // 4. passed (no assertions)
    $reporter->event('request.finished', [
        'request_name' => 'GET /me', 'ok' => true,
        'response_status' => 204, 'timing_ms' => 11, 'error_kind' => null,
        'evaluation' => null,
    ]);
    // 5. skipped (filter mismatch)
    $reporter->event('request.skipped', [
        'request_name' => 'GET /admin',
    ]);

    $reporter->event('session.finished', [
        'total' => 5, 'passed' => 2, 'failed' => 1, 'skipped' => 1,
    ]);

    $doc = decodeReport($reporter->close());

    expect($doc['total'])->toBe(5);
    expect($doc['passed'])->toBe(2);
    expect($doc['failed'])->toBe(1);
    expect($doc['skipped'])->toBe(1);

    $items = $doc['items'];
    expect($items)->toHaveCount(5);
    expect($items[0]['status'])->toBe('passed');
    expect($items[0]['request_name'])->toBe('GET /health');
    expect($items[0]['response_status'])->toBe(200);
    expect($items[0]['timing_ms'])->toBe(142);
    expect($items[0]['assertions'])->toHaveCount(1);
    expect($items[0]['assertions'][0]['ok'])->toBeTrue();

    expect($items[1]['status'])->toBe('failed');
    expect($items[1]['assertions'][0]['ok'])->toBeFalse();
    expect($items[1]['assertions'][0]['expected'])->toBe(200);
    expect($items[1]['assertions'][0]['actual'])->toBe(500);

    expect($items[2]['status'])->toBe('error');
    expect($items[2]['error_kind'])->toBe('timeout');
    expect($items[2]['error_message'])->toContain('timed out');
    expect($items[2]['response_status'])->toBeNull();

    expect($items[3]['status'])->toBe('passed');
    expect($items[3]['assertions'])->toBe([]);

    expect($items[4]['status'])->toBe('skipped');
    expect($items[4]['timing_ms'])->toBe(0);
});

it('falls back to counting buffered items when no session.finished event arrived', function (): void {
    $reporter = new JsonReporter();
    $reporter->open(jsonSession());
    $reporter->event('request.finished', [
        'request_name' => 'GET /a', 'ok' => true,
        'response_status' => 200, 'timing_ms' => 10,
    ]);
    $reporter->event('request.finished', [
        'request_name' => 'GET /b', 'ok' => false,
        'response_status' => 500, 'timing_ms' => 20,
    ]);
    // intentionally no session.finished
    $doc = decodeReport($reporter->close());
    expect($doc['total'])->toBe(2);
    expect($doc['passed'])->toBe(1);
    expect($doc['failed'])->toBe(1);
    expect($doc['skipped'])->toBe(0);
});

it('output ends with a single trailing newline and is pretty-printed', function (): void {
    $reporter = new JsonReporter();
    $reporter->open(jsonSession());
    $reporter->event('session.finished', ['total' => 0, 'passed' => 0, 'failed' => 0, 'skipped' => 0]);
    $out = $reporter->close();

    expect(str_ends_with($out, "\n"))->toBeTrue();
    expect(str_ends_with($out, "\n\n"))->toBeFalse();
    // pretty-printed → contains newline between fields
    expect(substr_count($out, "\n"))->toBeGreaterThan(2);
    // unescaped slashes — URLs should not contain backslashes
    expect($out)->not->toContain('\/');
});

it('emits ISO-8601 timestamps with a literal Z suffix (UTC canonical form)', function (): void {
    $session = jsonSession();

    $reporter = new JsonReporter();
    $reporter->open($session);
    $reporter->event('session.finished', ['total' => 0, 'passed' => 0, 'failed' => 0, 'skipped' => 0]);

    $doc = decodeReport($reporter->close());
    // Z suffix is the canonical wire format — neither +00:00 nor naive.
    expect($doc['started_at'])->toEndWith('Z');
    expect($doc['ended_at'])->toEndWith('Z');
    expect($doc['started_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/');
    expect($doc['ended_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/');
});

it('emits an empty string for started_at / ended_at when the session never ran', function (): void {
    $session = jsonSession();
    $session->started_at = null;
    $session->ended_at = null;

    $reporter = new JsonReporter();
    $reporter->open($session);
    $reporter->event('session.finished', ['total' => 0, 'passed' => 0, 'failed' => 0, 'skipped' => 0]);

    $doc = decodeReport($reporter->close());
    expect($doc['started_at'])->toBe('');
    expect($doc['ended_at'])->toBe('');
});

it('matches the documented schema shape exactly for a representative session', function (): void {
    $reporter = new JsonReporter();
    $reporter->open(jsonSession(42, 'staging'));

    $reporter->event('request.finished', [
        'request_name' => 'auth/login', 'ok' => true,
        'response_status' => 200, 'timing_ms' => 142, 'error_kind' => null,
        'evaluation' => ['passed' => true, 'outcomes' => [[
            'matcher' => 'status', 'operator' => 'equals',
            'expected' => 200, 'actual' => 200, 'ok' => true,
        ]], 'extracted' => []],
    ]);
    $reporter->event('session.finished', [
        'total' => 1, 'passed' => 1, 'failed' => 0, 'skipped' => 0,
    ]);

    $doc = decodeReport($reporter->close());
    // The exact shape promised in docs/specs/2026-05-11-run-report-schema.md
    expect(array_keys($doc))->toBe([
        'run_session_id', 'started_at', 'ended_at', 'env',
        'total', 'passed', 'failed', 'skipped', 'items',
    ]);
    expect(array_keys($doc['items'][0]))->toBe([
        'request_path', 'request_name', 'status', 'timing_ms',
        'response_status', 'assertions',
    ]);
    expect(array_keys($doc['items'][0]['assertions'][0]))->toBe([
        'matcher', 'operator', 'expected', 'actual', 'ok',
    ]);
});
