<?php

use HazemHammad\PostmanClone\Models\Run;

it('renders curl from a request draft via POST /api/run/curl', function (): void {
    $res = $this->postJson('/postman/api/run/curl', [
        'method' => 'POST',
        'url' => 'https://api.example.com/items',
        'headers' => [['key' => 'X-Trace', 'value' => 'abc']],
        'params' => [['key' => 'q', 'value' => 'hello']],
        'body_mode' => 'raw',
        'body' => '{"a":1}',
        'include_secrets' => false,
    ]);

    $res->assertStatus(200);
    $curl = $res->json('curl');
    expect($curl)
        ->toBeString()
        ->toContain('curl -X POST')
        ->toContain("'https://api.example.com/items?q=hello'")
        ->toContain("-H 'X-Trace: abc'")
        ->toContain("--data '{\"a\":1}'");
});

it('masks env secrets when include_secrets is false', function (): void {
    // EnvironmentResolver flags a value as secret if it matches an $_ENV /
    // $_SERVER entry whose key contains a sensitive keyword (TOKEN, KEY,
    // SECRET, ...). Set one up so the value gets onto the secrets list.
    $_ENV['POSTMAN_CLONE_TEST_TOKEN'] = 'sk-secret';
    config()->set('postman-clone.environments', [
        'local' => ['token' => 'sk-secret'],
    ]);

    $res = $this->postJson('/postman/api/run/curl', [
        'method' => 'GET',
        'url' => 'https://x.test/items',
        'headers' => [['key' => 'Authorization', 'value' => 'Bearer {{token}}']],
        'environment_id' => 'local',
        'include_secrets' => false,
    ]);

    $res->assertStatus(200);
    expect($res->json('curl'))
        ->toContain('Authorization: Bearer ••••••')
        ->not->toContain('sk-secret');

    unset($_ENV['POSTMAN_CLONE_TEST_TOKEN']);
});

it('reveals secrets in the rendered curl when include_secrets is true', function (): void {
    $_ENV['POSTMAN_CLONE_TEST_TOKEN'] = 'sk-secret';
    config()->set('postman-clone.environments', [
        'local' => ['token' => 'sk-secret'],
    ]);

    $res = $this->postJson('/postman/api/run/curl', [
        'method' => 'GET',
        'url' => 'https://x.test/items',
        'headers' => [['key' => 'Authorization', 'value' => 'Bearer {{token}}']],
        'environment_id' => 'local',
        'include_secrets' => true,
    ]);

    $res->assertStatus(200);
    expect($res->json('curl'))->toContain('Authorization: Bearer sk-secret');

    unset($_ENV['POSTMAN_CLONE_TEST_TOKEN']);
});

it('renders curl from a stored Run by id', function (): void {
    $run = Run::query()->create([
        'method' => 'POST',
        'url_raw' => 'https://api.example.com/items',
        'url_resolved' => 'https://api.example.com/items',
        'request_payload_json' => [
            'headers' => [['key' => 'X-Trace', 'value' => 'abc']],
            'params' => [],
            'body_mode' => 'raw',
            'body' => '{"a":1}',
            'auth' => null,
        ],
        'response_status' => 200,
        'response_headers_json' => [],
        'response_body' => '',
        'response_body_truncated' => false,
        'response_size_bytes' => 0,
        'timing_ms' => 12,
    ]);

    $res = $this->postJson('/postman/api/run/curl', ['run_id' => $run->id]);
    $res->assertStatus(200);
    expect($res->json('curl'))
        ->toContain("curl -X POST 'https://api.example.com/items'")
        ->toContain("-H 'X-Trace: abc'")
        ->toContain("--data '{\"a\":1}'");
});

it('404s when run_id does not exist', function (): void {
    $res = $this->postJson('/postman/api/run/curl', ['run_id' => 9999]);
    $res->assertStatus(404);
});

it('422s on an invalid draft payload', function (): void {
    $res = $this->postJson('/postman/api/run/curl', [
        'method' => 'NOTAMETHOD',
        'url' => '',
    ]);
    $res->assertStatus(422);
});
