<?php

use HazemHammad\PostmanClone\Services\Collections\Dto\Request;
use HazemHammad\PostmanClone\Services\Collections\PostmanV21Parser;

/**
 * v0.3.8 — Postman v2.1-compatible storage of assertions.
 *
 * The parser must read assertions from either:
 *   1. The native slot `postman_clone.assertions[]` (preferred, written by
 *      this package on export); or
 *   2. The v2.1 shim — a JSON payload embedded inside a commented-out
 *      `event[].script.exec` line beginning with `// {`. This is how a
 *      collection round-trips through Postman.app without losing assertions,
 *      because Postman.app drops unknown top-level keys but preserves the
 *      `event` block verbatim.
 *
 * Native wins when both are present.
 */
function buildAssertionsCollection(array $itemOverrides): string
{
    return json_encode([
        'info' => [
            '_postman_id' => 'assertions-test',
            'name' => 'Assertions',
            'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
        ],
        'item' => [array_merge([
            '_postman_id' => 'r-1',
            'name' => 'Get',
            'request' => ['method' => 'GET', 'url' => 'https://x'],
        ], $itemOverrides)],
    ]);
}

it('reads postman_clone.assertions when present (native shape)', function (): void {
    $collection = buildAssertionsCollection([
        'postman_clone' => [
            'assertions' => [
                ['id' => 'a1', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 200],
            ],
        ],
    ]);

    $parsed = (new PostmanV21Parser())->parse($collection);
    $request = $parsed->items[0];

    expect($request)->toBeInstanceOf(Request::class);
    expect($request->assertions)->toHaveCount(1);
    expect($request->assertions[0]['matcher'])->toBe('status');
    expect($request->assertions[0]['expected'])->toBe(200);
});

it('falls back to event[].script[].exec when native shape is absent', function (): void {
    $collection = buildAssertionsCollection([
        'event' => [[
            'listen' => 'test',
            'script' => [
                'type' => 'text/javascript',
                'exec' => [
                    '// postman-clone:v2.1-shim',
                    '// {"assertions":[{"id":"a1","matcher":"status","operator":"equals","expected":201}]}',
                ],
            ],
        ]],
    ]);

    $parsed = (new PostmanV21Parser())->parse($collection);
    $request = $parsed->items[0];

    expect($request->assertions)->toHaveCount(1);
    expect($request->assertions[0]['expected'])->toBe(201);
    expect($request->assertions[0]['matcher'])->toBe('status');
});

it('prefers native shape over event-script shim when both are present', function (): void {
    $collection = buildAssertionsCollection([
        'postman_clone' => [
            'assertions' => [
                ['id' => 'native', 'matcher' => 'status', 'operator' => 'equals', 'expected' => 200],
            ],
        ],
        'event' => [[
            'listen' => 'test',
            'script' => [
                'type' => 'text/javascript',
                'exec' => [
                    '// {"assertions":[{"id":"shim","matcher":"status","operator":"equals","expected":500}]}',
                ],
            ],
        ]],
    ]);

    $parsed = (new PostmanV21Parser())->parse($collection);
    $request = $parsed->items[0];

    expect($request->assertions)->toHaveCount(1);
    expect($request->assertions[0]['id'])->toBe('native');
    expect($request->assertions[0]['expected'])->toBe(200);
});

it('returns an empty assertions array when neither shape is present', function (): void {
    $collection = buildAssertionsCollection([]);

    $parsed = (new PostmanV21Parser())->parse($collection);
    $request = $parsed->items[0];

    expect($request->assertions)->toBe([]);
});
