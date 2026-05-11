<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Artisan;

beforeEach(function (): void {
    config()->set('postman-clone.collections', [
        realpath(__DIR__ . '/../../Fixtures/chains/chain-runner-collection.postman_collection.json'),
    ]);

    $defaultStack = HandlerStack::create(new MockHandler([
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
        new Response(200, [], '{"ok":true}'),
    ]));
    app()->instance(Client::class, new Client(['handler' => $defaultStack]));
});

function bindChainMockResponses(array $responses): MockHandler
{
    $handler = new MockHandler($responses);
    $stack = HandlerStack::create($handler);
    app()->instance(Client::class, new Client(['handler' => $stack]));
    return $handler;
}

function chainFixturePathFor(string $file): string
{
    return realpath(__DIR__ . '/../../Fixtures/chains/' . $file);
}

it('runs a chain end-to-end, exits 0, and writes a JUnit report', function (): void {
    bindChainMockResponses([
        new Response(200, [], '{"order_id":"abc-123"}'),
        new Response(200, [], '{"ok":true}'),
    ]);

    $reportPath = sys_get_temp_dir() . '/chain-run-' . uniqid() . '.xml';

    $exit = Artisan::call('postman-clone:run-chain', [
        'chain' => chainFixturePathFor('runner-login-then-detail.chain.yml'),
        '--report' => ['junit:' . $reportPath],
    ]);

    expect($exit)->toBe(0);
    expect(is_file($reportPath))->toBeTrue();

    $doc = new DOMDocument();
    expect($doc->loadXML((string) file_get_contents($reportPath)))->toBeTrue();

    @unlink($reportPath);
});

it('exits 1 when a chain step fails terminally', function (): void {
    bindChainMockResponses([
        new Response(500, [], 'boom'),
        new Response(200, [], '{"ok":true}'),
    ]);

    $exit = Artisan::call('postman-clone:run-chain', [
        'chain' => chainFixturePathFor('runner-bail-stop.chain.yml'),
    ]);

    expect($exit)->toBe(1);
});

it('exits 2 when the chain file does not exist', function (): void {
    $exit = Artisan::call('postman-clone:run-chain', [
        'chain' => '/tmp/this-file-does-not-exist-' . uniqid() . '.chain.yml',
    ]);

    expect($exit)->toBe(2);
});
