<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

it('returns evaluation outcomes alongside the run result', function (): void {
    $this->app->instance(Client::class, new Client([
        'handler' => HandlerStack::create(new MockHandler([new Response(200, [], '{"ok":true}')])),
    ]));

    $response = $this->postJson('/postman/api/runs', [
        'method' => 'GET',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'auth' => null,
        'environment_id' => null,
        'collection_id' => null,
        'request_id' => null,
        'request_name' => null,
        'assertions' => [
            ['id' => 'a1', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 200],
        ],
    ]);

    $response->assertOk();
    $response->assertJsonPath('result.evaluation.passed', true);
    $response->assertJsonPath('result.evaluation.outcomes.0.ok', true);
    $response->assertJsonPath('result.evaluation.outcomes.0.actual', 200);
});

it('persists assertion outcomes on the run record', function (): void {
    $this->app->instance(Client::class, new Client([
        'handler' => HandlerStack::create(new MockHandler([new Response(500, [], 'oops')])),
    ]));

    $response = $this->postJson('/postman/api/runs', [
        'method' => 'GET',
        'url' => 'https://api.example.com/x',
        'headers' => [], 'params' => [], 'body_mode' => null, 'body' => null,
        'auth' => null, 'environment_id' => null,
        'collection_id' => null, 'request_id' => null, 'request_name' => null,
        'assertions' => [
            ['id' => 'a1', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 200],
        ],
    ]);

    $runId = $response->json('run_id');
    $stored = \HazemHammad\PostmanClone\Models\Run::find($runId);

    expect($stored->assertions_json)->toBeArray();
    expect($stored->assertions_json[0]['ok'])->toBeFalse();
    expect($stored->assertions_json[0]['actual'])->toBe(500);
});
