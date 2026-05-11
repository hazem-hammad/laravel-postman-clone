<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use HazemHammad\PostmanClone\Models\RunSession;

beforeEach(function (): void {
    config()->set('postman-clone.collections', [
        $this->fixturePath('runner-collection.postman_collection.json'),
    ]);
});

it('creates a pending run session and returns its stream url', function (): void {
    $collectionId = 'cfg:' . sha1($this->fixturePath('runner-collection.postman_collection.json'));

    $response = $this->postJson('/postman/api/run-sessions', [
        'collection_id' => $collectionId,
    ]);

    $response->assertOk();
    $response->assertJsonStructure(['id', 'stream_url', 'options']);
    $id = $response->json('id');
    expect(RunSession::find($id))->not->toBeNull();
    expect($response->json('stream_url'))->toContain("/postman/api/run-sessions/{$id}/stream");
});

it('streams SSE frames driving CollectionRunner end to end', function (): void {
    $this->app->instance(Client::class, new Client([
        'handler' => HandlerStack::create(new MockHandler([
            new Response(200, [], '{"ok":true}'),
            new Response(200, [], '{"ok":true}'),
            new Response(200, [], '{"ok":true}'),
        ])),
    ]));

    $collectionId = 'cfg:' . sha1($this->fixturePath('runner-collection.postman_collection.json'));
    $create = $this->postJson('/postman/api/run-sessions', ['collection_id' => $collectionId]);
    $id = $create->json('id');

    // StreamedResponse — content-type and frame format both matter; the
    // SPA's EventSource needs the right MIME, the parser needs `event:`/
    // `data:` line pairs.
    $response = $this->get($create->json('stream_url'));
    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('text/event-stream');
    expect($response->headers->get('X-Accel-Buffering'))->toBe('no');

    $body = $response->streamedContent();
    expect($body)->toContain('event: session.started');
    expect($body)->toContain('event: request.finished');
    expect($body)->toContain('event: session.finished');

    $session = RunSession::find($id);
    expect($session->status)->toBe('passed');
    expect($session->total)->toBe(3);
});

it('marks a session aborted via DELETE', function (): void {
    $collectionId = 'cfg:' . sha1($this->fixturePath('runner-collection.postman_collection.json'));
    $create = $this->postJson('/postman/api/run-sessions', ['collection_id' => $collectionId]);
    $id = $create->json('id');

    $response = $this->deleteJson("/postman/api/run-sessions/{$id}");
    $response->assertOk();
    expect(RunSession::find($id)->status)->toBe('aborted');
});

it('returns 404 for an unknown session show/destroy', function (): void {
    $this->getJson('/postman/api/run-sessions/99999')->assertNotFound();
    $this->deleteJson('/postman/api/run-sessions/99999')->assertNotFound();
});

it('show endpoint embeds child Run records with outcomes for the report UI', function (): void {
    // Drive a real session so child Runs exist with realistic shape; we
    // can't just `Run::create()` directly because the SPA contract relies
    // on the same `assertions_json` shape the executor produces.
    $this->app->instance(Client::class, new Client([
        'handler' => HandlerStack::create(new MockHandler([
            new Response(200, [], '{"ok":true}'),
            new Response(500, [], '{"err":true}'),
            new Response(200, [], '{"ok":true}'),
        ])),
    ]));

    $collectionId = 'cfg:' . sha1($this->fixturePath('runner-collection.postman_collection.json'));
    $create = $this->postJson('/postman/api/run-sessions', ['collection_id' => $collectionId]);
    $id = $create->json('id');
    $this->get($create->json('stream_url'))->streamedContent();

    $response = $this->getJson("/postman/api/run-sessions/{$id}");
    $response->assertOk();
    $response->assertJsonStructure([
        'id', 'status', 'total', 'passed', 'failed', 'skipped',
        'items' => [['run_id', 'request_id', 'method', 'response_status', 'timing_ms', 'ok', 'outcomes']],
    ]);
    expect(count($response->json('items')))->toBe(3);
    // Each item carries its own `ok` flag derived from response + outcomes,
    // so the report UI can filter to failures without re-evaluating.
    $items = $response->json('items');
    expect(array_column($items, 'response_status'))->toEqual([200, 500, 200]);
});
