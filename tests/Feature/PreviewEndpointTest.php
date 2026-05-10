<?php

beforeEach(function (): void {
    config()->set('postman-clone.access.enabled_environments', [app()->environment()]);
});

it('still returns the legacy {url} shape for URL-only callers', function (): void {
    config()->set('postman-clone.environments', [
        'test' => ['host' => 'api.example.com'],
    ]);

    $response = $this->postJson('/postman/api/preview', [
        'url' => 'https://{{host}}/v1/orders',
        'environment_id' => 'test',
    ]);

    $response->assertOk();
    $response->assertJsonPath('url', 'https://api.example.com/v1/orders');
    $response->assertJsonPath('resolved_url', 'https://api.example.com/v1/orders');
    $response->assertJsonPath('unresolved_keys', []);
});

it('resolves the full request draft', function (): void {
    // Mark `sk-abc123` as a secret by exposing it via a sensitive env key —
    // this is the same trick `RequestRunnerTest::preview` uses.
    $_SERVER['POSTMAN_CLONE_TEST_TOKEN'] = 'sk-abc123';
    config()->set('postman-clone.environments', [
        'test' => [
            'host' => 'api.example.com',
            'token' => 'sk-abc123',
            'page' => '7',
        ],
    ]);

    try {
        $response = $this->postJson('/postman/api/preview', [
            'url' => 'https://{{host}}/orders',
            'environment_id' => 'test',
            'headers' => [
                ['key' => 'Authorization', 'value' => 'Bearer {{token}}'],
            ],
            'params' => [
                ['key' => 'page', 'value' => '{{page}}'],
            ],
            'body' => '{"id": "{{token}}"}',
        ]);

        $response->assertOk();
        $response->assertJsonPath('resolved_url', 'https://api.example.com/orders');
        $response->assertJsonPath('masked_headers.0.value', 'Bearer ••••••');
        $response->assertJsonPath('masked_params.0.value', '7');
        $response->assertJsonPath('masked_body', '{"id": "••••••"}');
        $response->assertJsonPath('unresolved_keys', []);
    } finally {
        unset($_SERVER['POSTMAN_CLONE_TEST_TOKEN']);
    }
});

it('reports unresolved keys without throwing', function (): void {
    $response = $this->postJson('/postman/api/preview', [
        'url' => 'https://{{ghost}}/orders?id={{also_missing}}',
        'environment_id' => null,
    ]);

    $response->assertOk();
    $response->assertJsonPath('unresolved_keys', ['ghost', 'also_missing']);
});

it('handles cyclic vars without infinite loop', function (): void {
    config()->set('postman-clone.environments', [
        'test' => [
            'a' => '{{b}}',
            'b' => '{{a}}',
        ],
    ]);

    $response = $this->postJson('/postman/api/preview', [
        'url' => '{{a}}',
        'environment_id' => 'test',
    ]);

    $response->assertOk();
    expect($response->json('unresolved_keys'))->not->toBeEmpty();
});
