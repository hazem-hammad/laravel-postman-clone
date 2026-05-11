<?php

namespace HazemHammad\PostmanClone\Services\Chains\StepRunners;

use HazemHammad\PostmanClone\Services\Assertions\JsonPathEvaluator;
use HazemHammad\PostmanClone\Services\Chains\ChainStep;

/**
 * `extract` step runner — pulls a JSONPath value out of the most recent
 * response body and writes it to the chain-local scope.
 *
 * Step config shape (already schema-validated upstream):
 *
 *   { type: extract, name: ..., jsonpath: '$.data.id', as: 'order_id', required?: bool }
 *
 * If the last response is missing, or its body isn't JSON, or the path
 * doesn't resolve, the behavior depends on `required`: when true, the step
 * fails with a descriptive reason; when false (the default), the step
 * succeeds, the scope key is left untouched, and `output.extracted` is null.
 *
 * Array projections via `[*]` are supported transparently — whatever
 * JsonPathEvaluator returns lands in the scope (coerced to string by
 * ChainVariableScope::set on the way in).
 */
class ExtractStepRunner implements StepRunnerInterface
{
    public function run(ChainStep $step, StepContext $context): StepOutcome
    {
        $path = $step->jsonpath();
        $as = $step->as();

        if ($path === null || $as === null) {
            return StepOutcome::failure('extract: missing jsonpath or as');
        }

        $required = $this->required($step);
        $response = $context->lastResponse;

        if ($response === null || $response->body === null) {
            return $required
                ? StepOutcome::failure('extract miss: '.$path)
                : $this->writeAndSucceed($context, $as, null);
        }

        $decoded = json_decode($response->body, true);
        if (! is_array($decoded)) {
            return $required
                ? StepOutcome::failure('extract miss: '.$path)
                : $this->writeAndSucceed($context, $as, null);
        }

        $value = JsonPathEvaluator::get($decoded, $path);

        if ($value === null && $required) {
            return StepOutcome::failure('extract miss: '.$path);
        }

        return $this->writeAndSucceed($context, $as, $value);
    }

    private function writeAndSucceed(StepContext $context, string $as, mixed $value): StepOutcome
    {
        $context->scope->set($as, $value);

        return StepOutcome::success(['extracted' => $value]);
    }

    private function required(ChainStep $step): bool
    {
        $value = $step->config['required'] ?? false;

        return is_bool($value) ? $value : false;
    }
}
