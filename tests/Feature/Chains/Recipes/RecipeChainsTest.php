<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response;
use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Chains\Chain;
use HazemHammad\PostmanClone\Services\Chains\ChainLoader;
use HazemHammad\PostmanClone\Services\Chains\ChainRunner;

/*
 * v0.6.9 — proves each shipped recipe chain actually runs against a
 * mocked HTTP backend. Each test loads the YAML directly out of
 * `docs/recipes/chains/`, so the recipe files we ship to users ARE the
 * fixtures — they can't drift away from a working state without
 * tripping this suite.
 *
 * Recipes that document a v0.7 follow-up (paginated walk, soft-delete
 * cleanup) are only exercised for their single-iteration v0.6 path.
 * Comments call out what the loop would replace once v0.7 ships.
 */

beforeEach(function (): void {
    // Register the recipe fixture collection so ChainRunner can resolve
    // every `request_id` referenced in the recipe YAML files.
    config()->set('postman-clone.collections', [
        realpath(__DIR__ . '/../../../Fixtures/chains/recipes/recipes-collection.postman_collection.json'),
    ]);
});

/**
 * @param  array<int, Response>  $responses
 * @param  array<int, PsrRequest>|null  $capturedRequests
 */
function recipeRunnerWithMock(array $responses, ?array &$capturedRequests = null): ChainRunner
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

function loadRecipeChain(string $name): Chain
{
    return ChainLoader::loadFromFile(__DIR__ . '/../../../../docs/recipes/chains/' . $name);
}

function newRecipeSession(Chain $chain): RunSession
{
    return RunSession::create([
        'collection_id' => 'chain:' . $chain->id,
        'status' => 'pending',
    ]);
}

it('runs the login-flow recipe end to end', function (): void {
    $captured = [];
    $runner = recipeRunnerWithMock([
        // POST /auth/login → returns a token.
        new Response(200, [], '{"token":"tok-abc-123"}'),
        // GET /me with Authorization: Bearer tok-abc-123 → 200.
        new Response(200, [], '{"id":42,"email":"qa@example.com"}'),
        // POST /auth/logout.
        new Response(204, []),
    ], $captured);

    $chain = loadRecipeChain('login-flow.chain.yml');
    $session = newRecipeSession($chain);

    $result = $runner->run($chain, $session);

    // Three request steps wrote Run rows; extract + assert do not.
    expect($result->status)->toBe('passed');
    expect($result->total)->toBe(3);
    expect($result->passed)->toBe(3);
    expect(Run::where('run_session_id', $session->id)->count())->toBe(3);

    // The second outgoing HTTP call (GET /me) must have picked up the
    // extracted token in its Authorization header — this is the load-
    // bearing proof that `extract` wrote into the chain scope and the
    // substitutor read it back out.
    expect($captured)->toHaveCount(3);
    expect($captured[1]->getHeaderLine('Authorization'))->toBe('Bearer tok-abc-123');
    // Logout should also have the same bearer applied (the recipe
    // doesn't clear the variable mid-chain).
    expect($captured[2]->getHeaderLine('Authorization'))->toBe('Bearer tok-abc-123');
});

it('runs the paginated-walk recipe for one page transition', function (): void {
    // v0.6 has no loop step; this exercises the single page-transition
    // path. v0.7 will replace the second request with a loop body.
    $captured = [];
    $runner = recipeRunnerWithMock([
        // First call uses the seeded `page=1`.
        new Response(200, [], '{"items":["a","b"],"next_page":"2"}'),
        // Second call should use `page=2` extracted from the first body.
        new Response(200, [], '{"items":["c","d"],"next_page":null}'),
    ], $captured);

    $chain = loadRecipeChain('paginated-walk.chain.yml');
    $session = newRecipeSession($chain);

    $result = $runner->run($chain, $session);

    expect($result->status)->toBe('passed');
    expect($result->total)->toBe(2);
    expect($result->passed)->toBe(2);
    expect(Run::where('run_session_id', $session->id)->count())->toBe(2);

    expect($captured)->toHaveCount(2);
    // First page request hit ?page=1.
    expect((string) $captured[0]->getUri())->toContain('page=1');
    // Second page request hit ?page=2 (the extracted next_page).
    expect((string) $captured[1]->getUri())->toContain('page=2');
});

it('runs the soft-delete-cleanup recipe for one id', function (): void {
    // v0.6 has no loop step; this exercises a single delete. v0.7 will
    // replace the extract+delete pair with a loop over `$.ids[*]`.
    $captured = [];
    $runner = recipeRunnerWithMock([
        // List endpoint returns three stale ids.
        new Response(200, [], '{"ids":["fixture-a","fixture-b","fixture-c"]}'),
        // Soft-delete of the first id.
        new Response(204, []),
    ], $captured);

    $chain = loadRecipeChain('soft-delete-cleanup.chain.yml');
    $session = newRecipeSession($chain);

    $result = $runner->run($chain, $session);

    expect($result->status)->toBe('passed');
    expect($result->total)->toBe(2);
    expect($result->passed)->toBe(2);
    expect(Run::where('run_session_id', $session->id)->count())->toBe(2);

    expect($captured)->toHaveCount(2);
    // DELETE was called with the first id extracted via $.ids[0].
    expect($captured[1]->getMethod())->toBe('DELETE');
    expect((string) $captured[1]->getUri())->toContain('fixture-a');
});
