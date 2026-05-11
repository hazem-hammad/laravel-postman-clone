<?php

use HazemHammad\PostmanClone\Services\Assertions\JsonSchemaEvaluator;

it('returns ok=true when body matches an inline schema', function (): void {
    $schema = json_encode([
        'type' => 'object',
        'required' => ['email'],
        'properties' => ['email' => ['type' => 'string', 'format' => 'email']],
    ]);
    $body = json_encode(['email' => 'a@b.com']);

    [$ok, $reason] = JsonSchemaEvaluator::validate($body, $schema);
    expect($ok)->toBeTrue();
    expect($reason)->toBeNull();
});

it('returns ok=false with a path-tagged reason on mismatch', function (): void {
    $schema = json_encode([
        'type' => 'object',
        'required' => ['email'],
        'properties' => ['email' => ['type' => 'string']],
    ]);
    $body = json_encode(['email' => 42]);

    [$ok, $reason] = JsonSchemaEvaluator::validate($body, $schema);
    expect($ok)->toBeFalse();
    expect($reason)->toContain('/email');
});

it('returns ok=false with a clear reason on malformed JSON', function (): void {
    [$ok, $reason] = JsonSchemaEvaluator::validate('{not-json', '{"type":"object"}');
    expect($ok)->toBeFalse();
    expect($reason)->toContain('response body is not valid JSON');
});
