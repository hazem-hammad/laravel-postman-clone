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
function buildExecutorWithCapture(MockHandler $mock): array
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

it('encodes urlencoded body fields and sets Content-Type', function (): void {
    [$executor, $getCaptured] = buildExecutorWithCapture(new MockHandler([new Response(200)]));

    $executor->execute([
        'method' => 'POST',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => 'urlencoded',
        'body' => [
            ['key' => 'name', 'value' => 'alice'],
            ['key' => 'role', 'value' => 'admin'],
        ],
    ]);

    $captured = $getCaptured();
    expect($captured?->getHeaderLine('Content-Type'))
        ->toBe('application/x-www-form-urlencoded');
    expect((string) $captured?->getBody())->toBe('name=alice&role=admin');
});

it('urlencoded body uses http_build_query so spaces and symbols are encoded', function (): void {
    [$executor, $getCaptured] = buildExecutorWithCapture(new MockHandler([new Response(200)]));

    $executor->execute([
        'method' => 'POST',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => 'urlencoded',
        'body' => [
            ['key' => 'q', 'value' => 'hello world'],
            ['key' => 'tag', 'value' => 'a&b=c'],
        ],
    ]);

    $captured = $getCaptured();
    // urlencode (RFC 1738) renders space as '+'; Postman matches this.
    expect((string) $captured?->getBody())->toBe('q=hello+world&tag=a%26b%3Dc');
});

it('urlencoded body skips disabled rows', function (): void {
    [$executor, $getCaptured] = buildExecutorWithCapture(new MockHandler([new Response(200)]));

    $executor->execute([
        'method' => 'POST',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => 'urlencoded',
        'body' => [
            ['key' => 'a', 'value' => '1'],
            ['key' => 'b', 'value' => '2', 'disabled' => true],
            ['key' => 'c', 'value' => '3'],
        ],
    ]);

    expect((string) $getCaptured()?->getBody())->toBe('a=1&c=3');
});

it('urlencoded respects user-set Content-Type', function (): void {
    [$executor, $getCaptured] = buildExecutorWithCapture(new MockHandler([new Response(200)]));

    $executor->execute([
        'method' => 'POST',
        'url' => 'https://api.example.com/x',
        'headers' => [
            ['key' => 'Content-Type', 'value' => 'application/x-foo'],
        ],
        'params' => [],
        'body_mode' => 'urlencoded',
        'body' => [
            ['key' => 'name', 'value' => 'alice'],
        ],
    ]);

    $captured = $getCaptured();
    expect($captured?->getHeaderLine('Content-Type'))->toBe('application/x-foo');
    expect((string) $captured?->getBody())->toBe('name=alice');
});
