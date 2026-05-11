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
        realpath(__DIR__ . '/../../Fixtures/runner-collection.postman_collection.json'),
    ]);
});

function collectionRunnerWithMock(array $responses): CollectionRunner
{
    $stack = HandlerStack::create(new MockHandler($responses));
    app()->instance(Client::class, new Client(['handler' => $stack]));
    return app(CollectionRunner::class);
}

function fixtureCollectionId(): string
{
    $path = realpath(__DIR__ . '/../../Fixtures/runner-collection.postman_collection.json');
    return 'cfg:' . sha1((string) $path);
}

it('runs a flat list of requests against a mock and aggregates outcomes', function (): void {
    $runner = collectionRunnerWithMock([
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
        new Response(500, [], 'boom'),
    ]);

    $session = RunSession::create([
        'collection_id' => fixtureCollectionId(),
        'status' => 'pending',
    ]);
    $dto = new RunSessionDto(collectionId: fixtureCollectionId());

    $result = $runner->run($session, $dto);

    expect($result->total)->toBe(3);
    expect($result->passed)->toBe(2);
    expect($result->failed)->toBe(1);
    expect($result->status)->toBe('failed');
    expect(Run::where('run_session_id', $session->id)->count())->toBe(3);
});

it('aborts the run when bail is true and a request fails', function (): void {
    $runner = collectionRunnerWithMock([
        new Response(500, [], 'boom'),
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
    ]);

    $session = RunSession::create([
        'collection_id' => fixtureCollectionId(),
        'status' => 'pending',
    ]);
    $dto = new RunSessionDto(collectionId: fixtureCollectionId(), bail: true);

    $result = $runner->run($session, $dto);

    expect($result->total)->toBe(1);
    expect($result->failed)->toBe(1);
    expect($result->passed)->toBe(0);
    expect($result->status)->toBe('failed');
    expect(Run::where('run_session_id', $session->id)->count())->toBe(1);
});

it('respects the name filter and skips non-matching requests', function (): void {
    $runner = collectionRunnerWithMock([
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
    ]);

    $session = RunSession::create([
        'collection_id' => fixtureCollectionId(),
        'status' => 'pending',
    ]);
    // Filter on "smoke" — request names: "Smoke A", "Regression B", "Smoke C".
    $dto = new RunSessionDto(collectionId: fixtureCollectionId(), filter: 'name:smoke');

    $result = $runner->run($session, $dto);

    expect($result->total)->toBe(3); // includes the skip in the total
    expect($result->passed)->toBe(2);
    expect($result->skipped)->toBe(1);
    expect($result->failed)->toBe(0);
    expect($result->status)->toBe('passed');
});

it('streams lifecycle events to the reporter in order', function (): void {
    $runner = collectionRunnerWithMock([
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
    ]);

    $events = [];
    $reporter = new class ($events) implements \HazemHammad\PostmanClone\Services\Reporting\ReporterInterface {
        /** @param array<int, array{type:string,payload:array<string,mixed>}> $events */
        public function __construct(private array &$events) {}
        public function open(RunSession $session): void
        {
            $this->events[] = ['type' => 'open', 'payload' => ['id' => $session->id]];
        }
        public function event(string $type, array $payload): void
        {
            $this->events[] = ['type' => $type, 'payload' => $payload];
        }
        public function close(): string
        {
            $this->events[] = ['type' => 'close', 'payload' => []];
            return '';
        }
    };

    $session = RunSession::create([
        'collection_id' => fixtureCollectionId(),
        'status' => 'pending',
    ]);
    $runner->run($session, new RunSessionDto(collectionId: fixtureCollectionId()), $reporter);

    $types = array_column($events, 'type');
    expect($types[0])->toBe('open');
    expect($types[1])->toBe('session.started');
    expect(end($types))->toBe('close');
    expect(array_filter($types, fn ($t) => $t === 'request.started'))->toHaveCount(3);
    expect(array_filter($types, fn ($t) => $t === 'request.finished'))->toHaveCount(3);
});
