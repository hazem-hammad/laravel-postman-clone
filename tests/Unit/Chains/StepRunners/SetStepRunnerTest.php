<?php

use HazemHammad\PostmanClone\Services\Chains\ChainStep;
use HazemHammad\PostmanClone\Services\Chains\ChainVariableScope;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\SetStepRunner;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\StepContext;

it('writes a literal value to scope in `value` mode', function (): void {
    $context = new StepContext(scope: new ChainVariableScope([]));

    $step = ChainStep::fromArray([
        'type' => 'set',
        'name' => 'pin page',
        'as' => 'page',
        'value' => 1,
    ]);

    $outcome = (new SetStepRunner)->run($step, $context);

    expect($outcome->ok)->toBeTrue();
    expect($outcome->output)->toBe(['value' => 1]);
    expect($context->scope->get('page'))->toBe('1');
});

it('resolves a $ref to a prior step output and writes it to scope', function (): void {
    $context = new StepContext(
        scope: new ChainVariableScope([]),
        stepOutputs: [
            0 => ['response_id' => 'noop'],
            1 => ['response_id' => 'noop'],
            2 => ['extracted' => 'order-abc-123'],
        ],
    );

    $step = ChainStep::fromArray([
        'type' => 'set',
        'name' => 'reuse extracted id',
        'as' => 'order_id',
        'ref' => '$.steps.2.output.extracted',
    ]);

    $outcome = (new SetStepRunner)->run($step, $context);

    expect($outcome->ok)->toBeTrue();
    expect($outcome->output)->toBe(['value' => 'order-abc-123']);
    expect($context->scope->get('order_id'))->toBe('order-abc-123');
});

it('throws when the $ref path cannot be resolved', function (): void {
    $context = new StepContext(
        scope: new ChainVariableScope([]),
        stepOutputs: [
            0 => ['extracted' => 'present'],
        ],
    );

    $step = ChainStep::fromArray([
        'type' => 'set',
        'name' => 'bad ref',
        'as' => 'whatever',
        'ref' => '$.steps.0.output.missing_key',
    ]);

    (new SetStepRunner)->run($step, $context);
})->throws(RuntimeException::class, "set: ref '\$.steps.0.output.missing_key' did not resolve");

it('updates scope so later snapshot() merges the literal write', function (): void {
    $context = new StepContext(scope: new ChainVariableScope(['host' => 'https://api']));

    $step = ChainStep::fromArray([
        'type' => 'set',
        'name' => 'override host',
        'as' => 'host',
        'value' => 'https://staging.api',
    ]);

    (new SetStepRunner)->run($step, $context);

    expect($context->scope->snapshot())->toBe([
        'host' => 'https://staging.api',
    ]);
});
