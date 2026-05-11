<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use HazemHammad\PostmanClone\Models\Run;

function bindStreamingClient(MockHandler $mock): void
{
    app()->instance(Client::class, new Client(['handler' => HandlerStack::create($mock)]));
}

/**
 * Force the executor to spill bodies past 1 KB so the test fixtures stay
 * tiny — the real default of 5 MB would need a 10 MB string allocation
 * in the test which is wasteful and slow. The 1 MB streamed cap is well
 * above anything any of these fixtures touch.
 */
function configureLowSpillThreshold(): void
{
    config()->set('postman-clone.execution.response_body_cap_mb', 1 / 1024);
    config()->set('postman-clone.execution.max_streamed_body_mb', 1);
}

afterEach(function (): void {
    $dir = storage_path('postman-clone/response-bodies');
    if (is_dir($dir)) {
        foreach (glob($dir . '/body_*.bin') ?: [] as $f) {
            @unlink($f);
        }
    }
});

it('spills oversize response bodies to disk and nulls Run.response_body', function () {
    configureLowSpillThreshold();
    $payload = str_repeat('a', 10240); // 10 KB — well over the 1 KB cap
    bindStreamingClient(new MockHandler([new Response(200, ['Content-Type' => 'application/octet-stream'], $payload)]));

    $res = $this->postJson('/postman/api/runs', [
        'method' => 'GET',
        'url' => 'https://api.example.com/blob',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'environment_id' => null,
        'collection_id' => null,
        'request_id' => null,
        'request_name' => null,
    ]);

    $res->assertStatus(200);
    expect($res->json('result.body'))->toBeNull();
    expect($res->json('result.body_streamed'))->toBeTrue();
    expect($res->json('result.size_bytes'))->toBe(strlen($payload));

    $run = Run::find($res->json('run_id'));
    expect($run)->not->toBeNull();
    expect($run->response_body)->toBeNull();
    expect($run->response_body_path)->not->toBeNull();
    expect(is_file($run->response_body_path))->toBeTrue();
    expect((int) filesize($run->response_body_path))->toBe(strlen($payload));
});

it('serves the first chunk of a streamed body via GET /api/runs/{id}/body', function () {
    configureLowSpillThreshold();
    $payload = str_repeat('Z', 4096); // 4 KB — predictable for slicing
    bindStreamingClient(new MockHandler([new Response(200, [], $payload)]));

    $run = $this->postJson('/postman/api/runs', [
        'method' => 'GET',
        'url' => 'https://api.example.com/blob',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'environment_id' => null,
        'collection_id' => null,
        'request_id' => null,
        'request_name' => null,
    ])->json('run_id');

    $res = $this->getJson("/postman/api/runs/{$run}/body?offset=0&length=1024");
    $res->assertStatus(200);
    expect($res->json('content'))->toBe(str_repeat('Z', 1024));
    expect($res->json('offset'))->toBe(0);
    expect($res->json('length'))->toBe(1024);
    expect($res->json('total_bytes'))->toBe(strlen($payload));
    expect($res->json('eof'))->toBeFalse();

    // The tail chunk should report eof:true.
    $tail = $this->getJson("/postman/api/runs/{$run}/body?offset=3072&length=2048");
    $tail->assertStatus(200);
    expect($tail->json('length'))->toBe(1024);
    expect($tail->json('eof'))->toBeTrue();
});

it('returns eof:true with an empty content for offsets past EOF', function () {
    configureLowSpillThreshold();
    $payload = str_repeat('x', 4096);
    bindStreamingClient(new MockHandler([new Response(200, [], $payload)]));

    $run = $this->postJson('/postman/api/runs', [
        'method' => 'GET',
        'url' => 'https://api.example.com/blob',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'environment_id' => null,
        'collection_id' => null,
        'request_id' => null,
        'request_name' => null,
    ])->json('run_id');

    // The spec says "out-of-range offset returns 416 or empty eof:true";
    // the streamer takes the empty-eof branch so the SPA paginator stops
    // cleanly without a special-case 4xx handler.
    $res = $this->getJson("/postman/api/runs/{$run}/body?offset=999999&length=1024");
    $res->assertStatus(200);
    expect($res->json('content'))->toBe('');
    expect($res->json('length'))->toBe(0);
    expect($res->json('eof'))->toBeTrue();
    expect($res->json('total_bytes'))->toBe(strlen($payload));
});
