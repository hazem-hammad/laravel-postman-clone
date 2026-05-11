<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

beforeEach(function (): void {
    config()->set('postman-clone.collections', [
        realpath(__DIR__ . '/../../Fixtures/chains/chain-runner-collection.postman_collection.json'),
    ]);
    config()->set('postman-clone.chains', [
        realpath(__DIR__ . '/../../Fixtures/chains/runner-login-then-detail.chain.yml'),
    ]);

    $stack = HandlerStack::create(new MockHandler([
        new Response(200, [], '{"order_id":"abc-123"}'),
        new Response(200, [], '{"ok":true}'),
    ]));
    app()->instance(Client::class, new Client(['handler' => $stack]));
});

it('returns the completed RunSession JSON when the chain finishes', function (): void {
    $response = $this->postJson('/postman/api/chains/runner-login-then-detail/run');

    $response->assertOk();
    $response->assertJsonStructure([
        'id',
        'chain_id',
        'chain_name',
        'status',
        'total',
        'passed',
        'failed',
        'summary_json',
    ]);
    $response->assertJson([
        'chain_id' => 'runner-login-then-detail',
        'status' => 'passed',
        'total' => 2,
        'passed' => 2,
        'failed' => 0,
    ]);
});

it('returns 404 when the chain id is not registered', function (): void {
    $response = $this->postJson('/postman/api/chains/does-not-exist/run');

    $response->assertStatus(404);
});
