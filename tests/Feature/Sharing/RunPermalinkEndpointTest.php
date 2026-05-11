<?php

use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Models\RunSession;
use Illuminate\Support\Facades\Gate;

it('returns full run payload + session + request_name on GET /api/runs/{id}/detail', function () {
    $session = RunSession::create([
        'collection_id' => 'cfg:abc',
        'folder_id' => null,
        'environment_id' => 'staging',
        'status' => 'passed',
        'total' => 1, 'passed' => 1, 'failed' => 0, 'skipped' => 0,
    ]);

    $run = Run::create([
        'run_session_id' => $session->id,
        'method' => 'POST',
        'url_raw' => '{{host}}/login',
        'url_resolved' => 'https://api.example.com/login',
        'request_name' => 'Login',
        'collection_id' => 'cfg:abc',
        'request_id' => 'auth/login',
        'environment_id' => 'staging',
        'response_status' => 200,
        'timing_ms' => 142,
        'request_payload_json' => ['headers' => [['key' => 'X', 'value' => '1']]],
        'response_headers_json' => ['content-type' => ['application/json']],
        'response_body' => '{"ok":true}',
        'response_body_truncated' => false,
        'response_size_bytes' => 11,
        'assertions_json' => [['id' => 'a1', 'ok' => true]],
        'extracted_json' => ['token' => 'xyz'],
    ]);

    $res = $this->getJson("/postman/api/runs/{$run->id}/detail");

    $res->assertStatus(200);
    expect($res->json('run.id'))->toBe($run->id);
    expect($res->json('run.method'))->toBe('POST');
    expect($res->json('run.url_resolved'))->toBe('https://api.example.com/login');
    expect($res->json('run.response_status'))->toBe(200);
    expect($res->json('run.timing_ms'))->toBe(142);
    expect($res->json('run.request_payload_json.headers.0.key'))->toBe('X');
    expect($res->json('run.response_headers_json.content-type.0'))->toBe('application/json');
    expect($res->json('run.response_body'))->toBe('{"ok":true}');
    expect($res->json('run.assertions_json.0.id'))->toBe('a1');
    expect($res->json('run.extracted_json.token'))->toBe('xyz');
    expect($res->json('request_name'))->toBe('Login');
    expect($res->json('session.id'))->toBe($session->id);
    expect($res->json('session.status'))->toBe('passed');
});

it('returns session=null and collection_name=null for an ad-hoc run', function () {
    $run = Run::create([
        'method' => 'GET',
        'url_raw' => 'https://x',
        'url_resolved' => 'https://x',
        'request_payload_json' => [],
        'response_body_truncated' => false,
    ]);

    $res = $this->getJson("/postman/api/runs/{$run->id}/detail");

    $res->assertStatus(200);
    expect($res->json('session'))->toBeNull();
    expect($res->json('collection_name'))->toBeNull();
});

it('returns 404 for an unknown run id', function () {
    $this->getJson('/postman/api/runs/999999/detail')->assertStatus(404);
});

it('returns 403 when the access gate denies', function () {
    config()->set('postman-clone.access.enabled_environments', [app()->environment()]);
    config()->set('postman-clone.access.gate', 'viewPostmanClone');
    Gate::define('viewPostmanClone', fn ($user = null) => false);

    $run = Run::create([
        'method' => 'GET', 'url_raw' => 'x', 'url_resolved' => 'x',
        'request_payload_json' => [], 'response_body_truncated' => false,
    ]);

    $this->getJson("/postman/api/runs/{$run->id}/detail")->assertStatus(403);
});
