<?php

use HazemHammad\PostmanClone\Services\Auth\OAuth2TokenCache;

it('caches a fetched token until expiry then refreshes', function (): void {
    $fetcher = function () {
        static $n = 0;
        $n++;

        return ['access_token' => 'tok-' . $n, 'expires_in' => 60];
    };

    $cache = new OAuth2TokenCache(sys_get_temp_dir() . '/oauth-test-' . uniqid());

    $a = $cache->getOrFetch('client-1', $fetcher);
    $b = $cache->getOrFetch('client-1', $fetcher);
    expect($a)->toBe('tok-1')->and($b)->toBe('tok-1');

    $cache->forceExpire('client-1');
    $c = $cache->getOrFetch('client-1', $fetcher);
    expect($c)->toBe('tok-2');
});

it('honors the 30-second safety window before expiry', function (): void {
    // expires_in: 25 means token is treated as already expired (less than the
    // 30s safety window). Each call refetches.
    $count = 0;
    $fetcher = function () use (&$count) {
        $count++;

        return ['access_token' => 'tok-' . $count, 'expires_in' => 25];
    };

    $cache = new OAuth2TokenCache(sys_get_temp_dir() . '/oauth-safety-' . uniqid());
    $cache->getOrFetch('c', $fetcher);
    $cache->getOrFetch('c', $fetcher);
    expect($count)->toBe(2);
});

it('isolates tokens per cache key', function (): void {
    $fetcher = function () {
        static $n = 0;
        $n++;

        return ['access_token' => 'tok-' . $n, 'expires_in' => 600];
    };

    $cache = new OAuth2TokenCache(sys_get_temp_dir() . '/oauth-isolate-' . uniqid());
    $a = $cache->getOrFetch('client-A', $fetcher);
    $b = $cache->getOrFetch('client-B', $fetcher);
    $a2 = $cache->getOrFetch('client-A', $fetcher);

    // A keeps its first token; B got a different one; A re-read returns the cached A.
    expect($a)->toBe('tok-1');
    expect($b)->toBe('tok-2');
    expect($a2)->toBe('tok-1');
});

it('persists tokens across cache instances pointing at the same path', function (): void {
    $path = sys_get_temp_dir() . '/oauth-persist-' . uniqid();
    $fetcher = function () {
        static $n = 0;
        $n++;

        return ['access_token' => 'tok-' . $n, 'expires_in' => 600];
    };

    $first = new OAuth2TokenCache($path);
    $a = $first->getOrFetch('client', $fetcher);

    // A second cache instance reads the on-disk JSON and reuses the token.
    $second = new OAuth2TokenCache($path);
    $b = $second->getOrFetch('client', $fetcher);

    expect($a)->toBe($b)->toBe('tok-1');
});
