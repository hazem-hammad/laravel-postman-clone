<?php

namespace HazemHammad\PostmanClone\Services\Chains;

use InvalidArgumentException;

/**
 * Value object describing a step's `on_fail` policy.
 *
 * Three kinds:
 *  - 'stop'     — default. Abort the chain on the first failure.
 *  - 'continue' — log the failure and proceed to the next step.
 *  - 'retry'    — re-run the step up to {@see $maxAttempts} times with
 *                 exponential backoff seeded by {@see $backoffMs}. After
 *                 retries are exhausted, the chain aborts (unless paired
 *                 with continue semantics at a higher level — not modeled here).
 *
 * The ChainRunner (Task 7) consumes this object as follows:
 *
 *   1. Run step.
 *   2. On success → next step.
 *   3. On failure AND shouldRetry($attempt) → sleep nextBackoffMs(), retry.
 *   4. On failure AND no more retries AND shouldContinueOnFinalFailure()
 *      → log and proceed.
 *   5. Otherwise → abort the chain.
 */
class FailurePolicy
{
    public const STOP = 'stop';

    public const CONTINUE = 'continue';

    public const RETRY = 'retry';

    private const MIN_MAX_ATTEMPTS = 2;

    private const MAX_MAX_ATTEMPTS = 10;

    private const MIN_BACKOFF_MS = 0;

    private const MAX_BACKOFF_MS = 30000;

    /**
     * @param  string  $kind  One of {@see STOP}, {@see CONTINUE}, {@see RETRY}.
     * @param  int  $maxAttempts  Total attempts including the first run. Always 1 for stop/continue.
     * @param  int  $backoffMs  Base backoff in milliseconds; doubled each subsequent retry.
     */
    public function __construct(
        public readonly string $kind,
        public readonly int $maxAttempts = 1,
        public readonly int $backoffMs = 0,
    ) {
        if (! in_array($kind, [self::STOP, self::CONTINUE, self::RETRY], true)) {
            throw new InvalidArgumentException("Unknown failure policy kind: {$kind}");
        }
    }

    /**
     * Parse a raw `on_fail` value from a chain step config.
     *
     * Accepted shapes:
     *  - null                                                          → stop
     *  - 'stop' | 'continue'                                           → that kind
     *  - ['stop'] | ['continue']                                       → that kind
     *  - ['kind' => 'stop'|'continue']                                 → that kind
     *  - ['retry' => ['max' => N, 'backoff_ms' => N]]                  → retry
     *  - ['kind' => 'retry', 'max' => N, 'backoff_ms' => N]            → retry
     *
     * Defaults for retry: max=2, backoff_ms=0.
     * max is clamped to [2, 10]; backoff_ms is clamped to [0, 30000].
     *
     * @param  array<mixed>|string|null  $raw
     *
     * @throws InvalidArgumentException when the kind is unknown.
     */
    public static function fromArray(array|string|null $raw): self
    {
        if ($raw === null) {
            return new self(self::STOP);
        }

        if (is_string($raw)) {
            return self::fromKind($raw);
        }

        if (array_is_list($raw) && count($raw) === 1 && is_string($raw[0])) {
            return self::fromKind($raw[0]);
        }

        if (isset($raw['retry']) && is_array($raw['retry'])) {
            return self::buildRetry($raw['retry']);
        }

        $kind = $raw['kind'] ?? null;
        if (! is_string($kind)) {
            throw new InvalidArgumentException('Failure policy is missing a kind.');
        }

        if ($kind === self::RETRY) {
            return self::buildRetry($raw);
        }

        return self::fromKind($kind);
    }

    /**
     * True while another retry attempt is allowed.
     *
     * @param  int  $attempt  1-indexed attempt number that just ran and failed.
     */
    public function shouldRetry(int $attempt): bool
    {
        if ($this->kind !== self::RETRY) {
            return false;
        }

        return $attempt < $this->maxAttempts;
    }

    /**
     * Exponential backoff: base * 2^(attempt - 1).
     *
     * @param  int  $attempt  1-indexed attempt number that just ran and failed.
     */
    public function nextBackoffMs(int $attempt): int
    {
        if ($this->kind !== self::RETRY || $attempt < 1) {
            return 0;
        }

        return $this->backoffMs * (2 ** ($attempt - 1));
    }

    public function shouldContinueOnFinalFailure(): bool
    {
        return $this->kind === self::CONTINUE;
    }

    private static function fromKind(string $kind): self
    {
        if ($kind === self::RETRY) {
            // Bare 'retry' with no bounds — use the clamped minimum.
            return new self(self::RETRY, self::MIN_MAX_ATTEMPTS, self::MIN_BACKOFF_MS);
        }

        return new self($kind);
    }

    /**
     * @param  array<mixed>  $raw
     */
    private static function buildRetry(array $raw): self
    {
        $maxRaw = $raw['max'] ?? self::MIN_MAX_ATTEMPTS;
        $backoffRaw = $raw['backoff_ms'] ?? self::MIN_BACKOFF_MS;

        $max = is_int($maxRaw) ? $maxRaw : (int) $maxRaw;
        $backoff = is_int($backoffRaw) ? $backoffRaw : (int) $backoffRaw;

        $max = max(self::MIN_MAX_ATTEMPTS, min(self::MAX_MAX_ATTEMPTS, $max));
        $backoff = max(self::MIN_BACKOFF_MS, min(self::MAX_BACKOFF_MS, $backoff));

        return new self(self::RETRY, $max, $backoff);
    }
}
