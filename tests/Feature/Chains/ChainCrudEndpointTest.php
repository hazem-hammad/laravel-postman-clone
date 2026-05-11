<?php

use HazemHammad\PostmanClone\Services\Chains\ChainLoader;

/**
 * v0.6.2 — verifies the chain CRUD surface used by the SPA editor.
 *
 * The PUT path writes back to disk; tests stage a sandbox copy under
 * the system temp dir so the on-disk fixture is never mutated by a test
 * run. `registerChain()` rewires `postman-clone.chains` to point at the
 * sandbox copy.
 */
function chainSandboxPath(string $name): string
{
    $dir = sys_get_temp_dir().'/postman-clone-chain-crud-tests';
    if (! is_dir($dir)) {
        mkdir($dir, 0777, true);
    }

    return $dir.'/'.$name;
}

/**
 * Stage a chain on disk with the given inline-id by copying a JSON
 * fixture and overwriting the `id` field so each test can assert
 * against a stable, test-local id.
 */
function registerChain(string $id, string $sandboxName): string
{
    $dst = chainSandboxPath($sandboxName);
    $body = [
        'id' => $id,
        'name' => 'Editor test',
        'steps' => [
            [
                'type' => 'request',
                'name' => 'Fetch orders',
                'request_id' => 'orders-list',
            ],
        ],
    ];
    file_put_contents($dst, json_encode($body, JSON_PRETTY_PRINT));
    config()->set('postman-clone.chains', [$dst]);

    return $dst;
}

it('GET /api/chains returns the configured list with step counts', function (): void {
    registerChain('crud-test', 'crud-test.chain.json');

    $response = $this->getJson('/postman/api/chains');

    $response->assertOk();
    $body = $response->json();
    expect($body)->toHaveKey('data');
    expect($body['data'])->toBeArray();
    expect($body['data'])->toHaveCount(1);
    expect($body['data'][0]['id'])->toBe('crud-test');
    expect($body['data'][0])->toHaveKey('name');
    expect($body['data'][0]['step_count'])->toBeInt();
    expect($body['data'][0]['step_count'])->toBeGreaterThan(0);
});

it('GET /api/chains/{id} returns the full chain document', function (): void {
    registerChain('crud-show', 'crud-show.chain.json');

    $response = $this->getJson('/postman/api/chains/crud-show');

    $response->assertOk();
    $body = $response->json();
    expect($body['id'])->toBe('crud-show');
    expect($body)->toHaveKey('name');
    expect($body['steps'])->toBeArray();
    expect($body['steps'])->not->toBeEmpty();
});

it('GET /api/chains/{id} returns 404 for unknown ids', function (): void {
    config()->set('postman-clone.chains', []);

    $response = $this->getJson('/postman/api/chains/does-not-exist');

    $response->assertStatus(404);
});

it('PUT /api/chains/{id} accepts a valid update and persists to disk', function (): void {
    $path = registerChain('crud-update', 'crud-update.chain.json');

    $updated = [
        'id' => 'crud-update',
        'name' => 'Renamed via editor',
        'steps' => [
            [
                'type' => 'request',
                'name' => 'Login',
                'request_id' => 'auth-login',
            ],
            [
                'type' => 'delay',
                'name' => 'Pause',
                'ms' => 250,
            ],
        ],
    ];

    $response = $this->putJson('/postman/api/chains/crud-update', $updated);

    $response->assertOk();
    $body = $response->json();
    expect($body['data']['name'])->toBe('Renamed via editor');
    expect($body['data']['steps'])->toHaveCount(2);

    // Re-read from disk via the loader to confirm the change persisted.
    $reloaded = ChainLoader::loadFromFile($path);
    expect($reloaded->name)->toBe('Renamed via editor');
    expect($reloaded->steps)->toHaveCount(2);
    expect($reloaded->steps[1]->isDelay())->toBeTrue();
    expect($reloaded->steps[1]->ms())->toBe(250);
});

it('PUT /api/chains/{id} rejects a schema-invalid update with 422', function (): void {
    registerChain('crud-invalid', 'crud-invalid.chain.json');

    $invalid = [
        'id' => 'crud-invalid',
        'name' => 'Broken',
        // No `steps` array — schema requires it.
    ];

    $response = $this->putJson('/postman/api/chains/crud-invalid', $invalid);

    $response->assertStatus(422);
    expect($response->json('message'))->toContain('schema validation');
});

it('PUT /api/chains/{id} rejects a body whose id does not match the URL', function (): void {
    registerChain('crud-mismatch', 'crud-mismatch.chain.json');

    $mismatched = [
        'id' => 'a-different-id',
        'name' => 'Wrong id',
        'steps' => [
            ['type' => 'delay', 'name' => 'Wait', 'ms' => 10],
        ],
    ];

    $response = $this->putJson('/postman/api/chains/crud-mismatch', $mismatched);

    $response->assertStatus(422);
    expect($response->json('message'))->toContain('match');
});

it('PUT /api/chains/{id} returns 404 for unknown ids', function (): void {
    config()->set('postman-clone.chains', []);

    $response = $this->putJson('/postman/api/chains/does-not-exist', [
        'id' => 'does-not-exist',
        'name' => 'x',
        'steps' => [['type' => 'delay', 'name' => 'd', 'ms' => 1]],
    ]);

    $response->assertStatus(404);
});
