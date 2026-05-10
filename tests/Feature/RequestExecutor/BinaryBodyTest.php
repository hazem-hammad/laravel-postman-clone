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
function buildBinaryExecutorWithCapture(MockHandler $mock): array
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

function tempBinaryFile(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'pc-bin-');
    if ($path === false) {
        throw new RuntimeException('failed to create tmp file');
    }
    file_put_contents($path, $contents);
    return $path;
}

it('streams the binary file as the request body and sets octet-stream', function (): void {
    [$executor, $getCaptured] = buildBinaryExecutorWithCapture(new MockHandler([new Response(200)]));

    $payload = "binary\x00bytes\x01with\x02nulls";
    $path = tempBinaryFile($payload);

    try {
        $executor->execute([
            'method' => 'PUT',
            'url' => 'https://api.example.com/upload',
            'headers' => [],
            'params' => [],
            'body_mode' => 'binary',
            'body' => $path,
        ]);
    } finally {
        @unlink($path);
    }

    $captured = $getCaptured();
    expect($captured?->getHeaderLine('Content-Type'))->toBe('application/octet-stream');
    expect((string) $captured?->getBody())->toBe($payload);
});

it('binary respects user-set Content-Type', function (): void {
    [$executor, $getCaptured] = buildBinaryExecutorWithCapture(new MockHandler([new Response(200)]));

    $path = tempBinaryFile('IMG-DATA');

    try {
        $executor->execute([
            'method' => 'PUT',
            'url' => 'https://api.example.com/upload',
            'headers' => [
                ['key' => 'Content-Type', 'value' => 'image/png'],
            ],
            'params' => [],
            'body_mode' => 'binary',
            'body' => $path,
        ]);
    } finally {
        @unlink($path);
    }

    $captured = $getCaptured();
    expect($captured?->getHeaderLine('Content-Type'))->toBe('image/png');
    expect((string) $captured?->getBody())->toBe('IMG-DATA');
});

it('binary mode with a missing file falls back to empty body without crashing', function (): void {
    [$executor, $getCaptured] = buildBinaryExecutorWithCapture(new MockHandler([new Response(200)]));

    $missing = sys_get_temp_dir() . '/pc-test-missing-' . uniqid('', true);

    $executor->execute([
        'method' => 'PUT',
        'url' => 'https://api.example.com/upload',
        'headers' => [],
        'params' => [],
        'body_mode' => 'binary',
        'body' => $missing,
    ]);

    $captured = $getCaptured();
    expect($captured?->getHeaderLine('Content-Type'))->toBe('application/octet-stream');
    expect((string) $captured?->getBody())->toBe('');
});
