<?php

use HazemHammad\PostmanClone\Services\Chains\ChainSchemaValidator;

it('rejects a chain missing the top-level required steps key', function (): void {
    [$ok, $error] = ChainSchemaValidator::validate([
        'id' => 'no-steps',
        'name' => 'No steps chain',
    ]);

    expect($ok)->toBeFalse();
    expect($error)->toBeString();
});

it('rejects an unknown step type', function (): void {
    [$ok, $error] = ChainSchemaValidator::validate([
        'id' => 'unknown-step',
        'name' => 'Unknown step type',
        'steps' => [
            ['type' => 'teleport', 'name' => 'Beam over'],
        ],
    ]);

    expect($ok)->toBeFalse();
    expect($error)->toBeString();
});

it('rejects a step field with the wrong type', function (): void {
    [$ok, $error] = ChainSchemaValidator::validate([
        'id' => 'bad-types',
        'name' => 'Wrong types',
        'steps' => [
            [
                'type' => 'delay',
                'name' => 'Wait',
                'ms' => 'five-hundred',
            ],
        ],
    ]);

    expect($ok)->toBeFalse();
    expect($error)->toBeString();
});

it('accepts a fully valid chain', function (): void {
    [$ok, $error] = ChainSchemaValidator::validate([
        'id' => 'happy-path',
        'name' => 'Happy path',
        'default_environment' => 'staging',
        'steps' => [
            [
                'type' => 'request',
                'name' => 'Authenticate',
                'request_id' => 'auth-login',
                'capture_response_as' => 'login',
            ],
            [
                'type' => 'extract',
                'name' => 'Token',
                'source' => 'last_response.body',
                'jsonpath' => '$.data.token',
                'as' => 'access_token',
            ],
            [
                'type' => 'set',
                'name' => 'Bearer mirror',
                'as' => 'bearer',
                'ref' => '$.scope.access_token',
            ],
            [
                'type' => 'assert',
                'name' => 'Login ok',
                'matchers' => [
                    ['kind' => 'status_equals', 'expected' => 200],
                ],
            ],
            [
                'type' => 'delay',
                'name' => 'Pause',
                'ms' => 100,
            ],
        ],
    ]);

    expect($ok)->toBeTrue();
    expect($error)->toBeNull();
});

it('rejects an empty steps array', function (): void {
    [$ok, $error] = ChainSchemaValidator::validate([
        'id' => 'empty',
        'name' => 'Empty steps',
        'steps' => [],
    ]);

    expect($ok)->toBeFalse();
    expect($error)->toBeString();
});

it('rejects a set step that has neither value nor ref', function (): void {
    [$ok, $error] = ChainSchemaValidator::validate([
        'id' => 'set-no-payload',
        'name' => 'Set with no value or ref',
        'steps' => [
            ['type' => 'set', 'name' => 'Set nothing', 'as' => 'x'],
        ],
    ]);

    expect($ok)->toBeFalse();
    expect($error)->toBeString();
});

it('rejects a set step that has both value and ref', function (): void {
    [$ok, $error] = ChainSchemaValidator::validate([
        'id' => 'set-both',
        'name' => 'Set with both value and ref',
        'steps' => [
            [
                'type' => 'set',
                'name' => 'Set both',
                'as' => 'x',
                'value' => 1,
                'ref' => '$.scope.y',
            ],
        ],
    ]);

    expect($ok)->toBeFalse();
    expect($error)->toBeString();
});
