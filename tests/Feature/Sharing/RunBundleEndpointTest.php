<?php

use HazemHammad\PostmanClone\Models\Run;
use Illuminate\Support\Facades\Gate;

/**
 * v0.5.4 — `POST /api/runs/{id}/bundle/export` endpoint. The controller is
 * a thin shell over `RunBundleExporter` (covered exhaustively in
 * `RunBundleExporterTest`), so this file focuses on the HTTP envelope:
 * status code, download headers, 404 on missing run, gate denial.
 */

it('returns 200 with a JSON bundle attachment for an existing run', function () {
    $run = Run::create([
        'method' => 'GET',
        'url_raw' => 'https://api.example.com/ping',
        'url_resolved' => 'https://api.example.com/ping',
        'request_payload_json' => [],
        'response_status' => 200,
        'response_body' => 'pong',
        'response_body_truncated' => false,
    ]);

    $res = $this->postJson("/postman/api/runs/{$run->id}/bundle/export");

    $res->assertStatus(200);
    $res->assertHeader('Content-Type', 'application/json; charset=utf-8');
    $res->assertHeader(
        'Content-Disposition',
        'attachment; filename="run-' . $run->id . '-bundle.json"',
    );

    $bundle = json_decode($res->getContent(), true);
    expect($bundle['bundle_version'])->toBe(1);
    expect($bundle['run']['id'])->toBe($run->id);
});

it('returns 404 when the run id is unknown', function () {
    $this->postJson('/postman/api/runs/999999/bundle/export')->assertStatus(404);
});

it('returns 403 when the access gate denies', function () {
    config()->set('postman-clone.access.enabled_environments', [app()->environment()]);
    config()->set('postman-clone.access.gate', 'viewPostmanClone');
    Gate::define('viewPostmanClone', fn ($user = null) => false);

    $run = Run::create([
        'method' => 'GET',
        'url_raw' => 'x',
        'url_resolved' => 'x',
        'request_payload_json' => [],
        'response_body_truncated' => false,
    ]);

    $this->postJson("/postman/api/runs/{$run->id}/bundle/export")->assertStatus(403);
});
