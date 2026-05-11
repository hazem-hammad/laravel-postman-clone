<?php

namespace HazemHammad\PostmanClone\Services\Chains\StepRunners;

use HazemHammad\PostmanClone\Services\Chains\ChainStep;

/**
 * `delay` step runner — sleeps the chain for a bounded number of milliseconds.
 *
 * Useful for spacing requests when a downstream API is rate-limited or needs a
 * beat to commit eventual-consistent state before the next step reads it back.
 * The bound is deliberately tight: 1ms minimum (anything smaller is a no-op
 * wrapped in scheduling jitter) and 60s maximum (longer than that belongs in a
 * scheduler, not a chain step — and we don't want a typo to silently park CI
 * for hours).
 *
 * Out-of-range `ms` returns `ok: false` rather than throwing, so the chain's
 * `on_fail` policy (stop / continue / retry) still applies.
 */
class DelayStepRunner implements StepRunnerInterface
{
    private const MIN_MS = 1;

    private const MAX_MS = 60_000;

    public function run(ChainStep $step, StepContext $context): StepOutcome
    {
        $ms = $step->ms();

        if ($ms === null || $ms < self::MIN_MS || $ms > self::MAX_MS) {
            $shown = $ms ?? 'null';

            return StepOutcome::failure("delay ms must be 1..60000, got {$shown}");
        }

        usleep($ms * 1000);

        return StepOutcome::success(['waited_ms' => $ms]);
    }
}
