<?php

namespace HazemHammad\PostmanClone\Services\Running\Filters;

use HazemHammad\PostmanClone\Services\Collections\Dto\Request;

/**
 * Decides whether a request should run in a session given a `--filter`
 * expression. Recognised forms:
 *
 *   - `id:<request_id>` — exact match against the request id. Used by the
 *                          sidebar's "Run request" context menu to target
 *                          a single request without name-collision risk.
 *   - `tag:<name>`     — reserved for v0.4.7+ once the parser plumbs tags
 *                          through the Request DTO. Throws today so callers
 *                          can't silently get an empty run.
 *   - `name:<sub>`     — case-insensitive substring of the request name.
 *   - `<sub>`          — bare substring: same as `name:<sub>`.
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
        if (str_starts_with($expr, 'id:')) {
            $needle = trim(substr($expr, 3));
            return $needle !== '' && $request->id === $needle;
        }
        if (str_starts_with($expr, 'tag:')) {
            // Silent "no requests matched" was misleading — callers got an
            // empty run with no signal that their filter was unsupported.
            // Throwing here forces the controller to surface a 422 with the
            // canned message below; the artisan command does the same.
            throw new \RuntimeException(
                'tag: filter is not supported until requests carry tags (v0.4.7 / v0.6). Use name:<substring> or a bare substring.'
            );
        }
        if (str_starts_with($expr, 'name:')) {
            $needle = strtolower(trim(substr($expr, 5)));
            return $needle === '' || str_contains(strtolower($request->name), $needle);
        }

        return str_contains(strtolower($request->name), strtolower($expr));
    }
}
