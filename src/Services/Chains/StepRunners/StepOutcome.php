<?php

namespace HazemHammad\PostmanClone\Services\Chains\StepRunners;

/**
 * Result returned by a `StepRunnerInterface::run()` call.
 *
 * `ok` drives the chain's `on_fail` policy: `false` triggers
 * `stop | continue | retry`. `reason` is a short human-readable failure label
 * (only meaningful when `ok` is false). `output` is the step-specific payload
 * that the ChainRunner appends to `StepContext::stepOutputs` so later steps
 * can reference it via `$.steps.N.output.<key>`.
 */
class StepOutcome
{
    /**
     * @param array<string, mixed> $output
     */
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $reason = null,
        public readonly array $output = [],
    ) {}

    /**
     * @param array<string, mixed> $output
     */
    public static function success(array $output = []): self
    {
        return new self(ok: true, reason: null, output: $output);
    }

    public static function failure(string $reason): self
    {
        return new self(ok: false, reason: $reason, output: []);
    }
}
