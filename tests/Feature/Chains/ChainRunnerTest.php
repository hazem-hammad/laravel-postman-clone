<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response;
use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Chains\ChainLoader;
use HazemHammad\PostmanClone\Services\Chains\ChainRunner;

beforeEach(function (): void {
    // Register the chain-friendly fixture collection so ChainRunner can
    // resolve `request_id` references to real Request DTOs.
    config()->set('postman-clone.collections', [
        realpath(__DIR__ . '/../../Fixtures/chains/chain-runner-collection.postman_collection.json'),
    ]);
});

function chainRunnerWithMock(array $responses, ?array &$capturedRequests = null): ChainRunner
{
    $capturedRequests = [];
    $handler = new MockHandler($responses);
    $stack = HandlerStack::create($handler);
    $stack->push(function (callable $next) use (&$capturedRequests) {
        return function (PsrRequest $request, array $options) use ($next, &$capturedRequests) {
            $capturedRequests[] = $request;
            return $next($request, $options);
        };
    });
    app()->instance(Client::class, new Client(['handler' => $stack]));
    return app(ChainRunner::class);
}

function loadChainFixture(string $name): \HazemHammad\PostmanClone\Services\Chains\Chain
{
    return ChainLoader::loadFromFile(__DIR__ . '/../../Fixtures/chains/' . $name);
}

it('runs a 3-step chain: request -> extract -> request using extracted var', function (): void {
    $captured = [];
    $runner = chainRunnerWithMock([
        new Response(200, [], '{"order_id":"abc-123"}'),
        new Response(200, [], '{"ok":true}'),
    ], $captured);

    $chain = loadChainFixture('runner-login-then-detail.chain.yml');
    $session = RunSession::create([
        'collection_id' => 'chain:' . $chain->id,
        'status' => 'pending',
    ]);

    $result = $runner->run($chain, $session);

    expect($result->status)->toBe('passed');
    expect($result->total)->toBe(2);
    expect($result->passed)->toBe(2);

    // Both request steps wrote Run rows; the extract step does not.
    expect(Run::where('run_session_id', $session->id)->count())->toBe(2);

    // The second URL must contain the extracted value, proving the
    // chain-local overlay is feeding into the substitution layer.
    expect($captured)->toHaveCount(2);
    expect((string) $captured[1]->getUri())->toContain('abc-123');
});

it('aborts the chain on failure when on_fail policy is stop', function (): void {
    $captured = [];
    $runner = chainRunnerWithMock([
        new Response(500, [], 'boom'),
        new Response(200, [], '{"ok":true}'),
    ], $captured);

    $chain = loadChainFixture('runner-bail-stop.chain.yml');
    $session = RunSession::create([
        'collection_id' => 'chain:' . $chain->id,
        'status' => 'pending',
    ]);

    $result = $runner->run($chain, $session);

    expect($result->status)->toBe('failed');
    // Only the first request left the executor — the second response in
    // the mock queue should be untouched.
    expect($captured)->toHaveCount(1);
    expect($result->total)->toBe(1);
    expect($result->failed)->toBe(1);
});

it('keeps walking after a failure when on_fail policy is continue', function (): void {
    $captured = [];
    $runner = chainRunnerWithMock([
        new Response(500, [], 'boom'),
        new Response(200, [], '{"ok":true}'),
    ], $captured);

    $chain = loadChainFixture('runner-continue.chain.yml');
    $session = RunSession::create([
        'collection_id' => 'chain:' . $chain->id,
        'status' => 'pending',
    ]);

    $result = $runner->run($chain, $session);

    // First step failed, second step still ran -> overall failed.
    expect($result->status)->toBe('failed');
    expect($captured)->toHaveCount(2);
    expect($result->total)->toBe(2);
    expect($result->failed)->toBe(1);
    expect($result->passed)->toBe(1);
});

it('retries a failing step up to max with exponential backoff', function (): void {
    $captured = [];
    $runner = chainRunnerWithMock([
        new Response(500, [], 'boom'),
        new Response(500, [], 'boom'),
        new Response(200, [], '{"ok":true}'),
    ], $captured);

    $chain = loadChainFixture('runner-retry.chain.yml');
    $session = RunSession::create([
        'collection_id' => 'chain:' . $chain->id,
        'status' => 'pending',
    ]);

    $result = $runner->run($chain, $session);

    expect($result->status)->toBe('passed');
    // Three attempts total — three HTTP calls, three Run rows.
    expect($captured)->toHaveCount(3);
    expect(Run::where('run_session_id', $session->id)->count())->toBe(3);
    expect($result->total)->toBe(3);
    expect($result->passed)->toBe(1);
    expect($result->failed)->toBe(2);
});
