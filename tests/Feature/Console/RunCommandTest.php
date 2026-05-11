<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use HazemHammad\PostmanClone\Models\RunSession;
use Illuminate\Support\Facades\Artisan;

beforeEach(function (): void {
    config()->set('postman-clone.collections', [
        realpath(__DIR__ . '/../../Fixtures/runner-collection.postman_collection.json'),
    ]);

    // Each test that needs custom responses installs its own MockHandler.
    // Tests that don't care default to a permissive 200 handler.
    $defaultStack = HandlerStack::create(new MockHandler([
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
    ]));
    app()->instance(Client::class, new Client(['handler' => $defaultStack]));
});

function bindMockResponses(array $responses): MockHandler
{
    $handler = new MockHandler($responses);
    $stack = HandlerStack::create($handler);
    app()->instance(Client::class, new Client(['handler' => $stack]));
    return $handler;
}

function fixtureRunnerCollectionId(): string
{
    $path = realpath(__DIR__ . '/../../Fixtures/runner-collection.postman_collection.json');
    return 'cfg:' . sha1((string) $path);
}

it('exits 0 on a full pass and writes a valid JUnit XML report', function (): void {
    // Two-request collection slice via name filter — the fixture has three
    // requests (Smoke A / Regression B / Smoke C); filtering to "smoke"
    // gives us a 2-request happy path that exercises both passes through
    // the runner without depending on every fixture request.
    bindMockResponses([
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
    ]);

    $reportPath = sys_get_temp_dir() . '/postman-clone-run-' . uniqid() . '.xml';

    $exit = Artisan::call('postman-clone:run', [
        'collection' => fixtureRunnerCollectionId(),
        '--filter' => 'name:smoke',
        '--report' => ['junit:' . $reportPath],
    ]);

    expect($exit)->toBe(0);
    expect(is_file($reportPath))->toBeTrue();

    $doc = new DOMDocument();
    $loaded = $doc->loadXML((string) file_get_contents($reportPath));
    expect($loaded)->toBeTrue();
    expect($doc->getElementsByTagName('testsuites')->length)->toBe(1);

    @unlink($reportPath);
});

it('stops on first failure when --bail is passed and exits 1', function (): void {
    $handler = bindMockResponses([
        new Response(500, [], 'boom'),
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
    ]);

    $exit = Artisan::call('postman-clone:run', [
        'collection' => fixtureRunnerCollectionId(),
        '--bail' => true,
    ]);

    expect($exit)->toBe(1);

    // Exactly one request left the executor — MockHandler's queue should
    // still have 2 unused responses (Guzzle pops on consume).
    expect($handler->count())->toBe(2);

    $session = RunSession::orderByDesc('id')->first();
    expect($session)->not->toBeNull();
    expect($session->total)->toBe(1);
    expect($session->failed)->toBe(1);
});

it('writes both JUnit and JSON reports when --report is repeated', function (): void {
    bindMockResponses([
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
    ]);

    $junitPath = sys_get_temp_dir() . '/postman-clone-' . uniqid() . '.xml';
    $jsonPath = sys_get_temp_dir() . '/postman-clone-' . uniqid() . '.json';

    $exit = Artisan::call('postman-clone:run', [
        'collection' => fixtureRunnerCollectionId(),
        '--filter' => 'name:smoke',
        '--report' => ['junit:' . $junitPath, 'json:' . $jsonPath],
    ]);

    expect($exit)->toBe(0);
    expect(is_file($junitPath))->toBeTrue();
    expect(is_file($jsonPath))->toBeTrue();

    // Sanity: JSON parses; JUnit parses.
    $jsonDoc = json_decode((string) file_get_contents($jsonPath), associative: true);
    expect($jsonDoc)->toBeArray();
    expect($jsonDoc['total'])->toBeGreaterThan(0);

    $xml = new DOMDocument();
    expect($xml->loadXML((string) file_get_contents($junitPath)))->toBeTrue();

    @unlink($junitPath);
    @unlink($jsonPath);
});

it('honors --filter=name:<sub> by skipping non-matching requests', function (): void {
    // Fixture has 3 requests: Smoke A, Regression B, Smoke C. With filter
    // `name:smoke` two should run (and consume 2 mocked responses) and
    // one should be marked skipped.
    bindMockResponses([
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
    ]);

    $exit = Artisan::call('postman-clone:run', [
        'collection' => fixtureRunnerCollectionId(),
        '--filter' => 'name:smoke',
    ]);

    expect($exit)->toBe(0);

    $session = RunSession::orderByDesc('id')->first();
    expect($session)->not->toBeNull();
    expect($session->total)->toBe(3);
    expect($session->passed)->toBe(2);
    expect($session->skipped)->toBe(1);
    expect($session->failed)->toBe(0);
});

it('exits 2 when --filter uses the reserved tag: prefix', function (): void {
    bindMockResponses([
        new Response(200, [], '{"ok":true}'),
    ]);

    $exit = Artisan::call('postman-clone:run', [
        'collection' => fixtureRunnerCollectionId(),
        '--filter' => 'tag:smoke',
    ]);

    expect($exit)->toBe(2);
});

it('drives iterations from --data and emits one test per row × matching request', function (): void {
    // Filter to smoke (2 requests) × 2 data rows = 4 invocations expected.
    bindMockResponses([
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
    ]);

    $csvPath = sys_get_temp_dir() . '/postman-clone-data-' . uniqid() . '.csv';
    file_put_contents($csvPath, "username,password\nalice,pw1\nbob,pw2\n");

    $reportPath = sys_get_temp_dir() . '/postman-clone-data-' . uniqid() . '.xml';

    $exit = Artisan::call('postman-clone:run', [
        'collection' => fixtureRunnerCollectionId(),
        '--filter' => 'name:smoke',
        '--data' => $csvPath,
        '--report' => ['junit:' . $reportPath],
    ]);

    expect($exit)->toBe(0);
    expect(is_file($reportPath))->toBeTrue();

    $doc = new DOMDocument();
    expect($doc->loadXML((string) file_get_contents($reportPath)))->toBeTrue();

    // tests = (rows=2) × (matching=2 smoke) + (2 skipped non-matching × 2 iter) = 6
    // We can't easily disambiguate skipped vs run from JUnit without parsing
    // deeper, but the session.total contract is enforced by the runner so
    // we assert it on the session row directly.
    $session = RunSession::orderByDesc('id')->first();
    expect($session)->not->toBeNull();
    // 3 requests in fixture × 2 rows = 6 total session entries
    expect($session->total)->toBe(6);
    // Smoke matches twice per iteration → 2 × 2 = 4 passes
    expect($session->passed)->toBe(4);
    // Regression skipped twice
    expect($session->skipped)->toBe(2);

    @unlink($csvPath);
    @unlink($reportPath);
});

it('exits 2 when --data points at a missing file', function (): void {
    $exit = Artisan::call('postman-clone:run', [
        'collection' => fixtureRunnerCollectionId(),
        '--data' => sys_get_temp_dir() . '/does-not-exist-' . uniqid() . '.csv',
    ]);

    expect($exit)->toBe(2);
});
