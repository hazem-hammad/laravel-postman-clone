<?php

namespace HazemHammad\PostmanClone\Services\Running\Filters;

use HazemHammad\PostmanClone\Services\Collections\Dto\Request;

/**
 * Decides whether a request should run in a session given a `--filter`
 * expression. Recognised forms:
 *
 *   - `tag:<name>`   — match against an explicit tags array on the request
 *                      (placeholder for v0.4.7+ — currently always misses
 *                      because no parser writes tags yet).
 *   - `name:<sub>`   — case-insensitive substring of the request name.
 *   - `<sub>`        — bare substring: same as `name:<sub>`.
 *
 * An empty / null filter matches everything.
 */
class RequestFilter
{
    public function __construct(private readonly ?string $expression) {}

    public function matches(Request $request): bool
    {
        if ($this->expression === null || trim($this->expression) === '') {
            return true;
        }

        $expr = trim($this->expression);
        if (str_starts_with($expr, 'tag:')) {
            $needle = strtolower(trim(substr($expr, 4)));
            // Request DTO ships no tags array today. v0.4.7 will plumb it
            // through the parser; until then no request matches a tag.
            return false;
        }
        if (str_starts_with($expr, 'name:')) {
            $needle = strtolower(trim(substr($expr, 5)));
            return $needle === '' || str_contains(strtolower($request->name), $needle);
        }

        return str_contains(strtolower($request->name), strtolower($expr));
    }
}
