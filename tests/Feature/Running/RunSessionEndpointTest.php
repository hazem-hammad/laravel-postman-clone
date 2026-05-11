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
