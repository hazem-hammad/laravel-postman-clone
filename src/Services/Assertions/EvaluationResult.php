<?php

namespace HazemHammad\PostmanClone\Services\Assertions;

class EvaluationResult
{
    /**
     * @param array<int, AssertionOutcome> $outcomes
     * @param array<string, mixed> $extracted
     */
    public function __construct(
        public readonly array $outcomes,
        public readonly array $extracted,
    ) {
    }

    public function passed(): bool
    {
        foreach ($this->outcomes as $outcome) {
            if (! $outcome->ok) {
                return false;
            }
        }
        return true;
    }

    /**
     * @return array{passed: bool, outcomes: array<int, array<string, mixed>>, extracted: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'passed' => $this->passed(),
            'outcomes' => array_map(fn (AssertionOutcome $o): array => $o->toArray(), $this->outcomes),
            'extracted' => $this->extracted,
        ];
    }

    public static function empty(): self
    {
        return new self([], []);
    }
}
