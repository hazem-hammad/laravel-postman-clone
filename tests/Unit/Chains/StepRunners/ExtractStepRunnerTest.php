<?php

use HazemHammad\PostmanClone\Services\Chains\ChainStep;
use HazemHammad\PostmanClone\Services\Chains\ChainVariableScope;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\ExtractStepRunner;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\StepContext;
use HazemHammad\PostmanClone\Services\Execution\ResultDto;

function makeJsonResponse(string $json): ResultDto
{
    return new ResultDto(
        status: 200,
        headers: ['content-type' => ['application/json']],
        body: $json,
        bodyTruncated: false,
        sizeBytes: strlen($json),
        timingMs: 5,
        errorKind: null,
        errorMessage: null,
    );
}

it('extracts a JSONPath value from the last response and writes it to scope', function (): void {
    $context = new StepContext(
        scope: new ChainVariableScope([]),
        lastResponse: makeJsonResponse('{"data":{"id":42,"name":"x"}}'),
    );

    $step = ChainStep::fromArray([
        'type' => 'extract',
        'name' => 'capture id',
        'jsonpath' => '$.data.id',
        'as' => 'order_id',
    ]);

    $outcome = (new ExtractStepRunner)->run($step, $context);

    expect($outcome->ok)->toBeTrue();
    expect($outcome->output)->toBe(['extracted' => 42]);
    expect($context->scope->get('order_id'))->toBe('42');
});

it('returns success with null extraction when the path misses and required is false', function (): void {
    $context = new StepContext(
        scope: new ChainVariableScope([]),
        lastResponse: makeJsonResponse('{"data":{"id":42}}'),
    );

    $step = ChainStep::fromArray([
        'type' => 'extract',
        'name' => 'capture missing',
        'jsonpath' => '$.data.nope',
        'as' => 'maybe',
    ]);

    $outcome = (new ExtractStepRunner)->run($step, $context);

    expect($outcome->ok)->toBeTrue();
    expect($outcome->output)->toBe(['extracted' => null]);
    expect($context->scope->get('maybe'))->toBeNull();
});

it('fails with extract-miss reason when the path misses and required is true', function (): void {
    $context = new StepContext(
        scope: new ChainVariableScope([]),
        lastResponse: makeJsonResponse('{"data":{}}'),
    );

    $step = ChainStep::fromArray([
        'type' => 'extract',
        'name' => 'capture required',
        'jsonpath' => '$.data.id',
        'as' => 'order_id',
        'required' => true,
    ]);

    $outcome = (new ExtractStepRunner)->run($step, $context);

    expect($outcome->ok)->toBeFalse();
    expect($outcome->reason)->toBe('extract miss: $.data.id');
    expect($context->scope->get('order_id'))->toBeNull();
});

it('supports array projection via [*] and stores the JSON-encoded list in scope', function (): void {
    $body = '{"data":{"items":[{"id":1},{"id":2},{"id":3}]}}';

    $context = new StepContext(
        scope: new ChainVariableScope([]),
        lastResponse: makeJsonResponse($body),
    );

    $step = ChainStep::fromArray([
        'type' => 'extract',
        'name' => 'capture ids',
        'jsonpath' => '$.data.items[*].id',
        'as' => 'ids',
    ]);

    $outcome = (new ExtractStepRunner)->run($step, $context);

    expect($outcome->ok)->toBeTrue();
    expect($outcome->output['extracted'])->toBe([1, 2, 3]);
    // Scope coerces arrays to JSON, so the snapshot is the literal string.
    expect($context->scope->get('ids'))->toBe('[1,2,3]');
});
