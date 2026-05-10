<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use HazemHammad\PostmanClone\Services\Execution\RequestExecutor;
use Psr\Http\Message\RequestInterface;

/**
 * @return array{0: RequestExecutor, 1: \Closure(): ?RequestInterface}
 */
function buildFormDataExecutorWithCapture(MockHandler $mock): array
{
    $captured = null;
    $handler = HandlerStack::create($mock);
    $handler->push(function (callable $next) use (&$captured) {
        return function (RequestInterface $request, array $options) use (&$captured, $next) {
            $captured = $request;
            return $next($request, $options);
        };
    });

    $client = new Client(['handler' => $handler]);
    $executor = new RequestExecutor($client, [
        'timeout_seconds' => 10,
        'response_body_cap_mb' => 5,
        'follow_redirects' => false,
        'max_redirects' => 0,
        'verify_tls' => false,
    ]);

    return [$executor, function () use (&$captured) {
        return $captured;
    }];
}

function tempFileWith(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'pc-test-');
    if ($path === false) {
        throw new RuntimeException('failed to create tmp file');
    }
    file_put_contents($path, $contents);
    return $path;
}

it('builds a multipart body with text and file rows', function (): void {
    [$executor, $getCaptured] = buildFormDataExecutorWithCapture(new MockHandler([new Response(200)]));

    $filePath = tempFileWith('FAKEPNGBYTES');

    try {
        $executor->execute([
            'method' => 'POST',
            'url' => 'https://api.example.com/x',
            'headers' => [],
            'params' => [],
            'body_mode' => 'form-data',
            'body' => [
                ['key' => 'name', 'value' => 'alice', 'type' => 'text'],
                ['key' => 'avatar', 'value' => $filePath, 'type' => 'file', 'filename' => 'avatar.png'],
            ],
        ]);
    } finally {
        @unlink($filePath);
    }

    $captured = $getCaptured();
    expect($captured)->not->toBeNull();
    expect($captured?->getHeaderLine('Content-Type'))
        ->toStartWith('multipart/form-data; boundary=');

    $body = (string) $captured?->getBody();
    expect($body)->toContain('name="name"');
    expect($body)->toContain('alice');
    expect($body)->toContain('name="avatar"');
    expect($body)->toContain('FAKEPNGBYTES');
});

it('form-data respects user-set Content-Type', function (): void {
    [$executor, $getCaptured] = buildFormDataExecutorWithCapture(new MockHandler([new Response(200)]));

    $executor->execute([
        'method' => 'POST',
        'url' => 'https://api.example.com/x',
        'headers' => [
            ['key' => 'Content-Type', 'value' => 'multipart/form-data; boundary=customboundary'],
        ],
        'params' => [],
        'body_mode' => 'form-data',
        'body' => [
            ['key' => 'name', 'value' => 'alice', 'type' => 'text'],
        ],
    ]);

    expect($getCaptured()?->getHeaderLine('Content-Type'))
        ->toBe('multipart/form-data; boundary=customboundary');
});

it('form-data skips disabled rows', function (): void {
    [$executor, $getCaptured] = buildFormDataExecutorWithCapture(new MockHandler([new Response(200)]));

    $executor->execute([
        'method' => 'POST',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => 'form-data',
        'body' => [
            ['key' => 'a', 'value' => '1', 'type' => 'text'],
            ['key' => 'b', 'value' => '2', 'type' => 'text', 'disabled' => true],
        ],
    ]);

    $body = (string) $getCaptured()?->getBody();
    expect($body)->toContain('name="a"');
    expect($body)->not->toContain('name="b"');
});

it('form-data text rows default type to text when missing', function (): void {
    [$executor, $getCaptured] = buildFormDataExecutorWithCapture(new MockHandler([new Response(200)]));

    $executor->execute([
        'method' => 'POST',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => 'form-data',
        'body' => [
            ['key' => 'plain', 'value' => 'value-only'],
        ],
    ]);

    $body = (string) $getCaptured()?->getBody();
    expect($body)->toContain('name="plain"');
    expect($body)->toContain('value-only');
});
