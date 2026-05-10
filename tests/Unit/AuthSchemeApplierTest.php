<?php

use HazemHammad\PostmanClone\Services\Auth\AuthSchemeApplier;

// AuthSchemeApplier::apply returns ['headers' => [...], 'params' => [...]]
// — both arrays of {key, value} rows. This lets api_key with in='query'
// land in params without overloading the headers list.

it('synthesizes a Bearer header', function (): void {
    $applier = new AuthSchemeApplier();
    $result = $applier->apply(
        existingHeaders: [],
        existingParams: [],
        scheme: ['type' => 'bearer', 'token' => 'sk-abc'],
    );
    expect($result['headers'])->toContain(['key' => 'Authorization', 'value' => 'Bearer sk-abc']);
    expect($result['params'])->toBe([]);
});

it('synthesizes a Basic header', function (): void {
    $applier = new AuthSchemeApplier();
    $result = $applier->apply(
        existingHeaders: [],
        existingParams: [],
        scheme: ['type' => 'basic', 'username' => 'alice', 'password' => 'pw'],
    );
    expect($result['headers'])->toContain([
        'key' => 'Authorization',
        'value' => 'Basic ' . base64_encode('alice:pw'),
    ]);
});

it('synthesizes API Key as header when in=header', function (): void {
    $applier = new AuthSchemeApplier();
    $result = $applier->apply(
        existingHeaders: [],
        existingParams: [],
        scheme: ['type' => 'api_key', 'in' => 'header', 'key' => 'X-Api-Key', 'value' => 'k1'],
    );
    expect($result['headers'])->toContain(['key' => 'X-Api-Key', 'value' => 'k1']);
    expect($result['params'])->toBe([]);
});

it('synthesizes API Key as query param when in=query', function (): void {
    $applier = new AuthSchemeApplier();
    $result = $applier->apply(
        existingHeaders: [],
        existingParams: [],
        scheme: ['type' => 'api_key', 'in' => 'query', 'key' => 'api_key', 'value' => 'k1'],
    );
    expect($result['headers'])->toBe([]);
    expect($result['params'])->toContain(['key' => 'api_key', 'value' => 'k1']);
});

it('does not overwrite a user-set Authorization header', function (): void {
    $applier = new AuthSchemeApplier();
    $result = $applier->apply(
        existingHeaders: [['key' => 'Authorization', 'value' => 'Custom keep-me']],
        existingParams: [],
        scheme: ['type' => 'bearer', 'token' => 'sk-abc'],
    );
    expect($result['headers'])->toContain(['key' => 'Authorization', 'value' => 'Custom keep-me']);
    expect($result['headers'])->not->toContain(['key' => 'Authorization', 'value' => 'Bearer sk-abc']);
});

it('matches existing Authorization header case-insensitively', function (): void {
    $applier = new AuthSchemeApplier();
    $result = $applier->apply(
        existingHeaders: [['key' => 'authorization', 'value' => 'Custom keep-me']],
        existingParams: [],
        scheme: ['type' => 'bearer', 'token' => 'sk-abc'],
    );
    // existing user header survives unchanged; bearer is skipped
    expect($result['headers'])->toContain(['key' => 'authorization', 'value' => 'Custom keep-me']);
    expect(count($result['headers']))->toBe(1);
});

it('does not overwrite a user-set query API key', function (): void {
    $applier = new AuthSchemeApplier();
    $result = $applier->apply(
        existingHeaders: [],
        existingParams: [['key' => 'api_key', 'value' => 'user-set']],
        scheme: ['type' => 'api_key', 'in' => 'query', 'key' => 'api_key', 'value' => 'k1'],
    );
    expect($result['params'])->toContain(['key' => 'api_key', 'value' => 'user-set']);
    expect(count($result['params']))->toBe(1);
});

it('returns inputs unchanged when scheme type is unknown', function (): void {
    $applier = new AuthSchemeApplier();
    $result = $applier->apply(
        existingHeaders: [['key' => 'X-Foo', 'value' => 'bar']],
        existingParams: [],
        scheme: ['type' => 'totally-made-up'],
    );
    expect($result['headers'])->toBe([['key' => 'X-Foo', 'value' => 'bar']]);
    expect($result['params'])->toBe([]);
});
