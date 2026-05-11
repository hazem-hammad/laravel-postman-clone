<?php

use HazemHammad\PostmanClone\Services\Assertions\MatcherLibrary;

it('applies operator and returns expected result', function (string $op, mixed $actual, mixed $expected, bool $ok): void {
    [$result, $reason] = MatcherLibrary::apply($op, $actual, $expected);
    expect($result)->toBe($ok);
    if (! $ok) {
        expect($reason)->not->toBeNull();
    }
})->with([
    'equals match'    => ['equals', 'a', 'a', true],
    'equals mismatch' => ['equals', 'a', 'b', false],
    'not_equals'      => ['not_equals', 'a', 'b', true],
    'contains'        => ['contains', 'hello world', 'world', true],
    'contains miss'   => ['contains', 'hello', 'world', false],
    'not_contains'    => ['not_contains', 'hello', 'world', true],
    'matches regex'   => ['matches', 'abc123', '/^[a-z]+\d+$/', true],
    'exists not_null' => ['exists', 'x', null, true],
    'exists null'     => ['exists', null, null, false],
    'not_exists null' => ['not_exists', null, null, true],
    'is_type string'  => ['is_type', 'a', 'string', true],
    'is_type number'  => ['is_type', 42, 'number', true],
    'is_type bool'    => ['is_type', true, 'bool', true],
    'is_type array'   => ['is_type', [], 'array', true],
    'is_type object'  => ['is_type', ['a' => 1], 'object', true],
    'is_type null'    => ['is_type', null, 'null', true],
    'in_range hit'    => ['in_range', 5, [1, 10], true],
    'in_range miss'   => ['in_range', 11, [1, 10], false],
    'length array'    => ['length', [1, 2, 3], 3, true],
    'length string'   => ['length', 'abc', 3, true],
]);

it('returns reason for unknown operator', function (): void {
    [$ok, $reason] = MatcherLibrary::apply('frobnicate', 1, 1);
    expect($ok)->toBeFalse();
    expect($reason)->toContain('unknown operator');
});
