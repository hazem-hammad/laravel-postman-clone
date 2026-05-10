<?php

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use HazemHammad\PostmanClone\Services\Auth\OAuth2TokenCache;
use HazemHammad\PostmanClone\Services\Execution\RequestExecutor;
use Psr\Http\Message\RequestInterface;

/**
 * @return array{0: RequestExecutor, 1: \Closure(): array<int, RequestInterface>, 2: OAuth2TokenCache}
 */
function buildExecutorWithAuth(MockHandler $mock): array
{
    /** @var array<int, RequestInterface> $captured */
    $captured = [];
    $handler = HandlerStack::create($mock);
    $handler->push(function (callable $next) use (&$captured) {
        return function (RequestInterface $request, array $options) use (&$captured, $next) {
            $captured[] = $request;
            return $next($request, $options);
        };
    });

    $client = new Client(['handler' => $handler]);
    $cache = new OAuth2TokenCache(sys_get_temp_dir() . '/oauth-feat-' . uniqid());
    $executor = new RequestExecutor($client, [
        'timeout_seconds' => 10,
        'response_body_cap_mb' => 5,
        'follow_redirects' => false,
        'max_redirects' => 0,
        'verify_tls' => false,
    ], $cache);

    return [$executor, function () use (&$captured) {
        return $captured;
    }, $cache];
}

it('attaches a Bearer header end-to-end', function (): void {
    [$executor, $getCaptured] = buildExecutorWithAuth(new MockHandler([new Response(200)]));

    $executor->execute([
        'method' => 'GET',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'auth' => ['type' => 'bearer', 'token' => 'sk-abc'],
    ]);

    $sent = $getCaptured()[0];
    expect($sent->getHeaderLine('Authorization'))->toBe('Bearer sk-abc');
});

it('attaches a Basic header end-to-end', function (): void {
    [$executor, $getCaptured] = buildExecutorWithAuth(new MockHandler([new Response(200)]));

    $executor->execute([
        'method' => 'GET',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'auth' => ['type' => 'basic', 'username' => 'u', 'password' => 'p'],
    ]);

    $sent = $getCaptured()[0];
    expect($sent->getHeaderLine('Authorization'))
        ->toBe('Basic ' . base64_encode('u:p'));
});

it('attaches an API key as query parameter', function (): void {
    [$executor, $getCaptured] = buildExecutorWithAuth(new MockHandler([new Response(200)]));

    $executor->execute([
        'method' => 'GET',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'auth' => ['type' => 'api_key', 'in' => 'query', 'key' => 'apiKey', 'value' => 'k-1'],
    ]);

    $sent = $getCaptured()[0];
    expect((string) $sent->getUri())->toBe('https://api.example.com/x?apiKey=k-1');
});

it('attaches an API key as header', function (): void {
    [$executor, $getCaptured] = buildExecutorWithAuth(new MockHandler([new Response(200)]));

    $executor->execute([
        'method' => 'GET',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'auth' => ['type' => 'api_key', 'in' => 'header', 'key' => 'X-Api-Key', 'value' => 'k-1'],
    ]);

    $sent = $getCaptured()[0];
    expect($sent->getHeaderLine('X-Api-Key'))->toBe('k-1');
});

it('fetches an OAuth2 client-credentials token then attaches it as Bearer; cached across calls', function (): void {
    $tokenResponse = new Response(200, [], json_encode([
        'access_token' => 'at-1',
        'expires_in' => 600,
    ]));
    $apiResponse1 = new Response(200);
    $apiResponse2 = new Response(200);

    [$executor, $getCaptured] = buildExecutorWithAuth(new MockHandler([
        $tokenResponse,
        $apiResponse1,
        // Note: no second token response — the second call must read the cache.
        $apiResponse2,
    ]));

    $auth = [
        'type' => 'oauth2_client_credentials',
        'token_url' => 'https://auth.example.com/token',
        'client_id' => 'cid',
        'client_secret' => 'csec',
        'scope' => 'read',
    ];

    $executor->execute([
        'method' => 'GET',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'auth' => $auth,
    ]);
    $executor->execute([
        'method' => 'GET',
        'url' => 'https://api.example.com/y',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'auth' => $auth,
    ]);

    $captured = $getCaptured();
    // First request was the token POST; second + third were the actual API calls.
    expect((string) $captured[0]->getUri())->toBe('https://auth.example.com/token');
    expect($captured[0]->getMethod())->toBe('POST');
    expect($captured[1]->getHeaderLine('Authorization'))->toBe('Bearer at-1');
    expect($captured[2]->getHeaderLine('Authorization'))->toBe('Bearer at-1');
    expect(count($captured))->toBe(3); // proves cache hit (no second token fetch)
});

it('refreshes the OAuth2 token and retries once on a 401 response', function (): void {
    [$executor, $getCaptured] = buildExecutorWithAuth(new MockHandler([
        // First token fetch
        new Response(200, [], json_encode(['access_token' => 'at-1', 'expires_in' => 3600])),
        // First API call → 401 (stale token)
        new Response(401, [], 'unauthorized'),
        // Force-expire → second token fetch
        new Response(200, [], json_encode(['access_token' => 'at-2', 'expires_in' => 3600])),
        // Retried API call → 200
        new Response(200, [], 'ok'),
    ]));

    $result = $executor->execute([
        'method' => 'GET',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'auth' => [
            'type' => 'oauth2_client_credentials',
            'token_url' => 'https://auth.example.com/token',
            'client_id' => 'cid',
            'client_secret' => 'csec',
            'scope' => null,
        ],
    ]);

    $captured = $getCaptured();
    expect($result->status)->toBe(200);
    expect($result->body)->toBe('ok');
    expect($captured[1]->getHeaderLine('Authorization'))->toBe('Bearer at-1');
    expect($captured[3]->getHeaderLine('Authorization'))->toBe('Bearer at-2');
    expect(count($captured))->toBe(4);
});

it('returns the second 401 unchanged when the refresh-and-retry also fails', function (): void {
    [$executor] = buildExecutorWithAuth(new MockHandler([
        new Response(200, [], json_encode(['access_token' => 'at-1', 'expires_in' => 3600])),
        new Response(401, [], 'first'),
        new Response(200, [], json_encode(['access_token' => 'at-2', 'expires_in' => 3600])),
        new Response(401, [], 'still-no'),
    ]));

    $result = $executor->execute([
        'method' => 'GET',
        'url' => 'https://api.example.com/x',
        'headers' => [],
        'params' => [],
        'body_mode' => null,
        'body' => null,
        'auth' => [
            'type' => 'oauth2_client_credentials',
            'token_url' => 'https://auth.example.com/token',
            'client_id' => 'cid',
            'client_secret' => 'csec',
            'scope' => null,
        ],
    ]);

    expect($result->status)->toBe(401);
    expect($result->body)->toBe('still-no');
});
