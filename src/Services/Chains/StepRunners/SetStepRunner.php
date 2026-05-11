<?php

namespace HazemHammad\PostmanClone\Services\Chains\StepRunners;

use HazemHammad\PostmanClone\Services\Assertions\JsonPathEvaluator;
use HazemHammad\PostmanClone\Services\Chains\ChainStep;
use RuntimeException;

/**
 * `set` step runner — writes a value into the chain-local scope.
 *
 * Two modes, mutually exclusive (the chain schema enforces it):
 *
 *   1. Literal:  { type: set, name: ..., as: 'page', value: 1 }
 *      → `value` is written as-is. Any JSON-encodable type is allowed; the
 *      scope coerces it to a string on the way in.
 *
 *   2. Reference: { type: set, name: ..., as: 'order_id', ref: '$.steps.2.output.extracted' }
 *      → resolves the `$ref` against the chain context. Supported roots:
 *          - `$.steps.<index>.output.<key>`  → reads `StepContext::stepOutputs`
 *          - `$.scope.<key>`                 → reads `StepContext::scope`
 *      A path that doesn't resolve is a hard failure (RuntimeException),
 *      because a chain that references missing state is almost always a
 *      copy-paste bug rather than a recoverable runtime condition.
 */
class SetStepRunner implements StepRunnerInterface
{
    public function run(ChainStep $step, StepContext $context): StepOutcome
    {
        $as = $step->as();
        if ($as === null) {
            return StepOutcome::failure('set: missing as');
        }

        $ref = $step->ref();

        if ($ref !== null) {
            $value = $this->resolveRef($ref, $context);
            $context->scope->set($as, $value);

            return StepOutcome::success(['value' => $value]);
        }

        if (! $step->hasValue()) {
            return StepOutcome::failure('set: missing value or ref');
        }

        $value = $step->value();
        $context->scope->set($as, $value);

        return StepOutcome::success(['value' => $value]);
    }

    /**
     * Resolve a `$ref` path against the chain context.
     *
     * Throws `RuntimeException` when the path is malformed or points at
     * something that doesn't exist — the caller (ChainRunner) decides how to
     * surface the failure (default `on_fail: stop` will halt the chain).
     */
    private function resolveRef(string $ref, StepContext $context): mixed
    {
        if (! str_starts_with($ref, '$.')) {
            throw new RuntimeException("set: invalid ref '{$ref}', must start with '\$.'");
        }

        if (str_starts_with($ref, '$.steps.')) {
            return $this->resolveStepsRef($ref, $context);
        }

        if (str_starts_with($ref, '$.scope.')) {
            return $this->resolveScopeRef($ref, $context);
        }

        throw new RuntimeException("set: unsupported ref root in '{$ref}', expected \$.steps.* or \$.scope.*");
    }

    private function resolveStepsRef(string $ref, StepContext $context): mixed
    {
        // Strip the `$.steps.` prefix, then peel off the step index.
        $tail = substr($ref, strlen('$.steps.'));
        $dot = strpos($tail, '.');
        if ($dot === false) {
            throw new RuntimeException("set: malformed ref '{$ref}', expected \$.steps.<index>.<key>");
        }

        $indexPart = substr($tail, 0, $dot);
        $rest = substr($tail, $dot + 1);

        if (! ctype_digit($indexPart)) {
            throw new RuntimeException("set: step index in '{$ref}' must be a non-negative integer");
        }

        $index = (int) $indexPart;
        if (! array_key_exists($index, $context->stepOutputs)) {
            throw new RuntimeException("set: ref '{$ref}' points at step {$index}, which has not run yet");
        }

        $stepRecord = ['output' => $context->stepOutputs[$index]];
        $value = JsonPathEvaluator::get($stepRecord, '$.'.$rest);

        if ($value === null) {
            throw new RuntimeException("set: ref '{$ref}' did not resolve");
        }

        return $value;
    }

    private function resolveScopeRef(string $ref, StepContext $context): mixed
    {
        $key = substr($ref, strlen('$.scope.'));
        if ($key === '') {
            throw new RuntimeException("set: malformed ref '{$ref}', expected \$.scope.<key>");
        }

        $value = $context->scope->get($key);
        if ($value === null) {
            throw new RuntimeException("set: ref '{$ref}' did not resolve");
        }

        return $value;
    }
}
