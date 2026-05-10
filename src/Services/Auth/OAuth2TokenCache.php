<?php

namespace HazemHammad\PostmanClone\Services\Auth;

/**
 * File-based OAuth2 access-token cache. Stores tokens in a single JSON
 * file keyed by an opaque cache key (hash of token_url + client_id +
 * scope). Honors a 30-second safety window so a token that's almost
 * expired by the time we read it doesn't leak into a request that takes
 * longer than the remaining TTL.
 *
 * The whole class is intentionally tiny and synchronous — Postman-clone
 * is a single-user developer tool, not a multi-tenant gateway, so the
 * normal concerns (file locking, distributed caches, race-free TTL)
 * don't apply. A fresh fetch on a stale read is the worst-case cost.
 */
class OAuth2TokenCache
{
    private const SAFETY_SECONDS = 30;

    public function __construct(
        private readonly string $storagePath,
    ) {
    }

    /**
     * Return a cached access token, or call $fetcher and cache its result.
     * The fetcher must return `['access_token' => string, 'expires_in' => int]`.
     *
     * @param callable(): array<string, mixed> $fetcher
     */
    public function getOrFetch(string $cacheKey, callable $fetcher): string
    {
        $store = $this->load();
        $now = time();

        if (isset($store[$cacheKey])) {
            $entry = $store[$cacheKey];
            if (
                isset($entry['access_token'], $entry['expires_at'])
                && is_string($entry['access_token'])
                && is_int($entry['expires_at'])
                && $entry['expires_at'] > $now + self::SAFETY_SECONDS
            ) {
                return $entry['access_token'];
            }
        }

        /** @var array<string, mixed> $fresh */
        $fresh = $fetcher();
        $token = is_string($fresh['access_token'] ?? null) ? (string) $fresh['access_token'] : '';
        $expiresIn = isset($fresh['expires_in']) ? (int) $fresh['expires_in'] : 0;

        $store[$cacheKey] = [
            'access_token' => $token,
            'expires_at' => $now + $expiresIn,
        ];
        $this->save($store);

        return $token;
    }

    /**
     * Test-only helper to mark a cached token as expired. Used by the
     * executor's 401-refresh-retry path so the next `getOrFetch` re-runs
     * the fetcher even if `expires_in` says we're still good.
     */
    public function forceExpire(string $cacheKey): void
    {
        $store = $this->load();
        if (isset($store[$cacheKey])) {
            $store[$cacheKey]['expires_at'] = 0;
            $this->save($store);
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function load(): array
    {
        if (! is_file($this->storagePath)) {
            return [];
        }
        $raw = @file_get_contents($this->storagePath);
        if (! is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, associative: true);
        if (! is_array($decoded)) {
            return [];
        }
        /** @var array<string, array<string, mixed>> $decoded */
        return $decoded;
    }

    /**
     * @param array<string, array<string, mixed>> $store
     */
    private function save(array $store): void
    {
        $dir = dirname($this->storagePath);
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, recursive: true);
        }
        @file_put_contents(
            $this->storagePath,
            json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );
    }
}
