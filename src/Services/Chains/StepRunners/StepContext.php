<?php

namespace HazemHammad\PostmanClone\Services\Chains\StepRunners;

use HazemHammad\PostmanClone\Services\Chains\ChainVariableScope;
use HazemHammad\PostmanClone\Services\Execution\ResultDto;

/**
 * Per-chain mutable context handed to every step runner.
 *
 * `scope` is the chain-local variable scope (writes from `set` and `extract`
 * land here). `lastResponse` is the most recent `request` step's result —
 * null until the first request runs. `stepOutputs` is the ordered list of
 * each step's `StepOutcome::output`, indexed by step position, used to
 * resolve `$.steps.N.output.foo` `$ref` paths.
 */
class StepContext
{
    /**
     * @param array<int, array<string, mixed>> $stepOutputs ordered by step index;
     *                                                       newly-completed steps
     *                                                       are appended by the
     *                                                       ChainRunner.
     */
    public function __construct(
        public ChainVariableScope $scope,
        public ?ResultDto $lastResponse = null,
        public array $stepOutputs = [],
    ) {}
}
