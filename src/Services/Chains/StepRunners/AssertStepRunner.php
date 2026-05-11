<?php

namespace HazemHammad\PostmanClone\Services\Chains\StepRunners;

use HazemHammad\PostmanClone\Services\Assertions\AssertionDefinition;
use HazemHammad\PostmanClone\Services\Assertions\AssertionEvaluator;
use HazemHammad\PostmanClone\Services\Chains\ChainStep;

/**
 * `assert` step runner — evaluates a matcher list against the most recent
 * response using the v0.3 `AssertionEvaluator`.
 *
 * Step config shape (already schema-validated upstream):
 *
 *   { type: assert, name: ..., matchers: [ { kind: 'status', operator: 'equals', expected: 200 }, … ] }
 *
 * Bridging: the DSL uses `kind` to name the matcher (more natural in YAML),
 * while v0.3 `AssertionDefinition::fromArray` expects `matcher`. This runner
 * rewrites each row's `kind` to `matcher` before handing it off; every other
 * field (`operator`, `expected`, `target_meta`, `id`) is passed through
 * untouched. Keeping the rewrite local avoids changing the v0.3 contract or
 * the DSL JSON Schema to satisfy each other.
 *
 * Failure modes:
 *   - No `lastResponse` on the context (i.e. no prior `request` step ran) →
 *     the step fails immediately with `no response to assert against`; we do
 *     not run the evaluator against a fabricated empty result.
 *   - One or more matchers fail → the step fails with a count-based reason
 *     ("N assertion(s) failed") and the per-matcher outcomes are surfaced in
 *     `output.outcomes` so the chain run record can show which row failed
 *     without re-running anything.
 */
class AssertStepRunner implements StepRunnerInterface
{
    public function __construct(private AssertionEvaluator $evaluator) {}

    public function run(ChainStep $step, StepContext $context): StepOutcome
    {
        $response = $context->lastResponse;
        if ($response === null) {
            return StepOutcome::failure('no response to assert against');
        }

        $rows = $step->matchers() ?? [];
        $defs = [];
        foreach ($rows as $row) {
            $defs[] = AssertionDefinition::fromArray($this->bridge($row));
        }

        $result = $this->evaluator->evaluate($response, $defs, $response->body ?? '');

        $outcomes = $result->toArray()['outcomes'];

        if ($result->passed()) {
            return StepOutcome::success(['outcomes' => $outcomes]);
        }

        $failed = 0;
        foreach ($outcomes as $outcome) {
            if (! ($outcome['ok'] ?? false)) {
                $failed++;
            }
        }

        return new StepOutcome(
            ok: false,
            reason: $failed.' assertion(s) failed',
            output: ['outcomes' => $outcomes],
        );
    }

    /**
     * Map a DSL matcher row to the shape expected by AssertionDefinition::fromArray.
     *
     * The only rewrite is `kind` → `matcher`; if a row already carries
     * `matcher` we leave it alone (defensive, in case a caller hands us a
     * pre-bridged row). Everything else passes through.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function bridge(array $row): array
    {
        if (! array_key_exists('matcher', $row) && array_key_exists('kind', $row)) {
            $row['matcher'] = $row['kind'];
        }
        unset($row['kind']);

        return $row;
    }
}
