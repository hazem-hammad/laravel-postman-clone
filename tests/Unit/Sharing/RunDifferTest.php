<?php

use HazemHammad\PostmanClone\Services\Sharing\RunDiffer;

it('detects added/removed/changed/type_changed at all depths', function (): void {
    $a = ['x' => 1, 'list' => [1, 2]];
    $b = ['x' => 2, 'y' => 'hi', 'list' => [1, 2, 3]];
    $d = (new RunDiffer())->diff($a, $b);

    expect($d)->toContainEqual(['path' => '/x', 'kind' => 'changed', 'left' => 1, 'right' => 2]);
    expect($d)->toContainEqual(['path' => '/y', 'kind' => 'added', 'right' => 'hi']);
    expect($d)->toContainEqual(['path' => '/list/2', 'kind' => 'added', 'right' => 3]);
});

it('returns empty for identical trees', function (): void {
    expect((new RunDiffer())->diff(['x' => 1], ['x' => 1]))->toBe([]);
});

it('detects type changes', function (): void {
    $d = (new RunDiffer())->diff(['x' => 1], ['x' => '1']);
    expect($d[0])->toMatchArray(['path' => '/x', 'kind' => 'type_changed']);
});

it('detects removed keys', function (): void {
    $d = (new RunDiffer())->diff(['x' => 1, 'y' => 2], ['x' => 1]);
    expect($d)->toContainEqual(['path' => '/y', 'kind' => 'removed', 'left' => 2]);
});

it('detects removed array tail elements', function (): void {
    $d = (new RunDiffer())->diff([1, 2, 3], [1, 2]);
    expect($d)->toContainEqual(['path' => '/2', 'kind' => 'removed', 'left' => 3]);
});

it('walks nested objects with JSON Pointer paths', function (): void {
    $a = ['data' => ['email' => 'a@b']];
    $b = ['data' => ['email' => 'a@c']];
    $d = (new RunDiffer())->diff($a, $b);

    expect($d)->toContainEqual(['path' => '/data/email', 'kind' => 'changed', 'left' => 'a@b', 'right' => 'a@c']);
});

it('escapes JSON Pointer special characters in keys', function (): void {
    $a = ['a/b' => 1, 'c~d' => 2];
    $b = ['a/b' => 9, 'c~d' => 8];
    $d = (new RunDiffer())->diff($a, $b);

    // RFC 6901 escapes: ~ → ~0, / → ~1.
    expect($d)->toContainEqual(['path' => '/a~1b', 'kind' => 'changed', 'left' => 1, 'right' => 9]);
    expect($d)->toContainEqual(['path' => '/c~0d', 'kind' => 'changed', 'left' => 2, 'right' => 8]);
});

it('flags array-vs-object as type_changed at the parent', function (): void {
    $d = (new RunDiffer())->diff(['x' => [1, 2]], ['x' => ['0' => 1, '1' => 2, 'extra' => true]]);
    expect($d[0]['path'])->toBe('/x');
    expect($d[0]['kind'])->toBe('type_changed');
});

it('treats null vs scalar as type_changed', function (): void {
    $d = (new RunDiffer())->diff(['x' => null], ['x' => 0]);
    expect($d[0])->toMatchArray(['path' => '/x', 'kind' => 'type_changed', 'left' => null, 'right' => 0]);
});
