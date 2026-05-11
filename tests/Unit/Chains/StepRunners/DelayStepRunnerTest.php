<?php

use HazemHammad\PostmanClone\Services\Chains\ChainStep;
use HazemHammad\PostmanClone\Services\Chains\ChainVariableScope;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\DelayStepRunner;
use HazemHammad\PostmanClone\Services\Chains\StepRunners\StepContext;

it('waits approximately the configured number of milliseconds', function (): void {
    $context = new StepContext(scope: new ChainVariableScope([]));

    $step = ChainStep::fromArray([
        'type' => 'delay',
        'name' => 'short pause',
        'ms' => 50,
    ]);

    $start = hrtime(true);
    $outcome = (new DelayStepRunner)->run($step, $context);
    $elapsedMs = (hrtime(true) - $start) / 1_000_000;

    expect($outcome->ok)->toBeTrue();
    expect($outcome->output)->toBe(['waited_ms' => 50]);
    // Wide tolerance: usleep is a lower bound; CI runners can stall well past
    // the request. We only care that we slept *something* close to 50ms.
    expect($elapsedMs)->toBeGreaterThanOrEqual(40.0);
    expect($elapsedMs)->toBeLessThanOrEqual(200.0);
});

it('rejects ms=0 with the bounds reason', function (): void {
    $context = new StepContext(scope: new ChainVariableScope([]));

    $step = ChainStep::fromArray([
        'type' => 'delay',
        'name' => 'too short',
        'ms' => 0,
    ]);

    $outcome = (new DelayStepRunner)->run($step, $context);

    expect($outcome->ok)->toBeFalse();
    expect($outcome->reason)->toBe('delay ms must be 1..60000, got 0');
});

it('rejects ms=60001 with the bounds reason', function (): void {
    $context = new StepContext(scope: new ChainVariableScope([]));

    $step = ChainStep::fromArray([
        'type' => 'delay',
        'name' => 'too long',
        'ms' => 60_001,
    ]);

    $outcome = (new DelayStepRunner)->run($step, $context);

    expect($outcome->ok)->toBeFalse();
    expect($outcome->reason)->toBe('delay ms must be 1..60000, got 60001');
});
