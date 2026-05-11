<?php

use HazemHammad\PostmanClone\Services\Chains\ChainVariableScope;

it('overlays a set value on top of the base env map', function (): void {
    $scope = new ChainVariableScope([
        'host' => 'https://api.example.com',
        'token' => 'base-token',
    ]);

    $scope->set('host', 'https://staging.example.com');

    expect($scope->get('host'))->toBe('https://staging.example.com');
    expect($scope->get('token'))->toBe('base-token');
});

it('does not leak overlay writes between independent scopes built from the same base', function (): void {
    $base = ['host' => 'https://api.example.com'];

    $a = new ChainVariableScope($base);
    $b = new ChainVariableScope($base);

    $a->set('host', 'https://a.example.com');
    $b->set('host', 'https://b.example.com');
    $a->set('only_a', 'yes');

    expect($a->get('host'))->toBe('https://a.example.com');
    expect($b->get('host'))->toBe('https://b.example.com');
    expect($a->get('only_a'))->toBe('yes');
    expect($b->get('only_a'))->toBeNull();
});

it('returns the merged env + overlay view from snapshot()', function (): void {
    $scope = new ChainVariableScope([
        'host' => 'https://api.example.com',
        'token' => 'base-token',
    ]);

    $scope->set('host', 'https://override.example.com');
    $scope->set('new_key', 'fresh');

    expect($scope->snapshot())->toBe([
        'host' => 'https://override.example.com',
        'token' => 'base-token',
        'new_key' => 'fresh',
    ]);
});

it('setting a value to null removes the overlay entry but leaves the base layer intact', function (): void {
    $scope = new ChainVariableScope([
        'host' => 'https://api.example.com',
    ]);

    $scope->set('host', 'https://override.example.com');
    expect($scope->get('host'))->toBe('https://override.example.com');

    $scope->set('host', null);

    // Base layer must still be visible — null clears only the overlay.
    expect($scope->get('host'))->toBe('https://api.example.com');
    expect($scope->snapshot())->toBe(['host' => 'https://api.example.com']);
});

it('coerces scalars and complex values into the expected string form', function (): void {
    $scope = new ChainVariableScope([]);

    $scope->set('answer', 42);
    $scope->set('truthy', true);
    $scope->set('falsy', false);
    $scope->set('tags', ['a', 'b', 'c']);
    $scope->set('obj', ['name' => 'TicketScape', 'count' => 3]);

    expect($scope->get('answer'))->toBe('42');
    expect($scope->get('truthy'))->toBe('true');
    expect($scope->get('falsy'))->toBe('false');
    expect($scope->get('tags'))->toBe('["a","b","c"]');
    expect($scope->get('obj'))->toBe('{"name":"TicketScape","count":3}');
});
