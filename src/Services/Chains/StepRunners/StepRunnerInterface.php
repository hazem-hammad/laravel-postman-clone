<?php

namespace HazemHammad\PostmanClone\Services\Chains\StepRunners;

use HazemHammad\PostmanClone\Services\Chains\ChainStep;

/**
 * Contract every chain-step runner implements.
 *
 * One implementation per step type (`extract`, `set`, `assert`, `delay`,
 * `request`). The ChainRunner picks the right runner from `ChainStep::type`
 * and calls `run()` with the per-chain `StepContext` (scope + prior outputs +
 * last request response).
 *
 * Implementations MUST be pure with respect to their inputs: any side effect
 * that needs to be visible to later steps goes through `StepContext` (writes
 * to `scope`, or returns data in `StepOutcome::output` which the runner
 * appends to `stepOutputs`).
 */
interface StepRunnerInterface
{
    public function run(ChainStep $step, StepContext $context): StepOutcome;
}
