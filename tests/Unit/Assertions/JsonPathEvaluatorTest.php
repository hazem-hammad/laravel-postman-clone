<?php

use HazemHammad\PostmanClone\Services\Assertions\JsonPathEvaluator;

it('returns the root for $', function (): void {
    $doc = ['a' => 1];
    expect(JsonPathEvaluator::get($doc, '$'))->toBe($doc);
});

it('returns a dotted value', function (): void {
    $doc = ['data' => ['email' => 'a@b.c']];
    expect(JsonPathEvaluator::get($doc, '$.data.email'))->toBe('a@b.c');
});

it('returns an array index', function (): void {
    $doc = ['items' => ['x', 'y', 'z']];
    expect(JsonPathEvaluator::get($doc, '$.items[1]'))->toBe('y');
});

it('returns a wildcard array projection', function (): void {
    $doc = ['items' => [['n' => 1], ['n' => 2]]];
    expect(JsonPathEvaluator::get($doc, '$.items[*].n'))->toBe([1, 2]);
});

it('returns null for missing paths', function (): void {
    expect(JsonPathEvaluator::get(['a' => 1], '$.b.c'))->toBeNull();
});

it('returns null for out-of-range index', function (): void {
    expect(JsonPathEvaluator::get(['a' => [1, 2]], '$.a[5]'))->toBeNull();
});
