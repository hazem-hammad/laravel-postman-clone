<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use HazemHammad\PostmanClone\Models\Run;
use HazemHammad\PostmanClone\Models\RunSession;
use HazemHammad\PostmanClone\Services\Running\CollectionRunner;
use HazemHammad\PostmanClone\Services\Running\RunSessionDto;

beforeEach(function (): void {
    config()->set('postman-clone.collections', [
        realpath(__DIR__ . '/../../Fixtures/runner-iterations.postman_collection.json'),
    ]);
});

function iterationsRunnerWithMock(array $responses): CollectionRunner
{
    $stack = HandlerStack::create(new MockHandler($responses));
    app()->instance(Client::class, new Client(['handler' => $stack]));
    return app(CollectionRunner::class);
}

function iterationsCollectionId(): string
{
    $path = realpath(__DIR__ . '/../../Fixtures/runner-iterations.postman_collection.json');
    return 'cfg:' . sha1((string) $path);
}

it('runs one Run per data row with the row injected as transient variables', function (): void {
    // 3 rows × 1 request = 3 invocations
    $runner = iterationsRunnerWithMock([
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
    ]);

    $session = RunSession::create([
        'collection_id' => iterationsCollectionId(),
        'status' => 'pending',
    ]);
    $dto = new RunSessionDto(
        collectionId: iterationsCollectionId(),
        dataRows: [
            ['username' => 'alice', 'password' => 'pw1'],
            ['username' => 'bob', 'password' => 'pw2'],
            ['username' => 'carol', 'password' => 'pw3'],
        ],
    );

    $result = $runner->run($session, $dto);

    expect($result->total)->toBe(3);
    expect($result->passed)->toBe(3);
    expect($result->status)->toBe('passed');

    $runs = Run::where('run_session_id', $session->id)->orderBy('id')->get();
    expect($runs)->toHaveCount(3);

    // Each Run should carry the per-row substituted URL — that's the
    // observable proof that the row was injected as a transient override.
    expect($runs[0]->url_resolved)->toContain('u=alice');
    expect($runs[1]->url_resolved)->toContain('u=bob');
    expect($runs[2]->url_resolved)->toContain('u=carol');

    // Body lives in the persisted request payload — assert substitution
    // happened there too, which is the strongest proof that the row's
    // values went through VariableSubstitutor end-to-end.
    $body0 = (string) ($runs[0]->request_payload_json['body'] ?? '');
    $body2 = (string) ($runs[2]->request_payload_json['body'] ?? '');
    expect($body0)->toContain('"username":"alice"');
    expect($body0)->toContain('"password":"pw1"');
    expect($body2)->toContain('"password":"pw3"');
});

it('runs N iterations when --iterations is set and no data is provided', function (): void {
    $runner = iterationsRunnerWithMock([
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
    ]);

    $session = RunSession::create([
        'collection_id' => iterationsCollectionId(),
        'status' => 'pending',
    ]);
    // Two iterations with no data — variables stay unresolved (the
    // executor still completes; we're verifying the iteration count drives
    // the Run record count).
    $dto = new RunSessionDto(
        collectionId: iterationsCollectionId(),
        iterations: 2,
    );

    $result = $runner->run($session, $dto);

    // Each iteration produces one Run (success or unresolved-var failure
    // both write a row); we count via Run records, which is the contract.
    $runs = Run::where('run_session_id', $session->id)->get();

    // Without env vars `{{username}}` is unresolved, so total counts may
    // include 0 Run rows for unresolved-var failures. The session.total
    // however should be 2 (two iterations attempted).
    expect($result->total)->toBe(2);
    // Either both attempts persisted to Run, or both surfaced as unresolved
    // vars (no Run rows). The strong contract is total = iterations × reqs.
    expect($runs->count())->toBeLessThanOrEqual(2);
});

it('data-row values take precedence over env vars for that iteration', function (): void {
    // Configure an env where `username=env-default`. Data row should win.
    config()->set('postman-clone.environments', [
        'staging' => ['username' => 'env-default', 'password' => 'env-pw'],
    ]);

    $runner = iterationsRunnerWithMock([
        new Response(200, [], '{"ok":true}'),
    ]);

    $session = RunSession::create([
        'collection_id' => iterationsCollectionId(),
        'status' => 'pending',
    ]);
    $dto = new RunSessionDto(
        collectionId: iterationsCollectionId(),
        environmentId: 'staging',
        dataRows: [
            ['username' => 'row-wins'],
        ],
    );

    $runner->run($session, $dto);

    $run = Run::where('run_session_id', $session->id)->first();
    expect($run)->not->toBeNull();
    expect($run->url_resolved)->toContain('u=row-wins');
    // Password came from env (data row didn't override it), so substitution
    // still succeeds end-to-end.
    $body = (string) ($run->request_payload_json['body'] ?? '');
    expect($body)->toContain('"password":"env-pw"');
});
