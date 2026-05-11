<?php

namespace HazemHammad\PostmanClone\Services\Assertions;

class AssertionOutcome
{
    public function __construct(
        public readonly string $id,
        public readonly string $matcher,
        public readonly string $operator,
        public readonly mixed $expected,
        public readonly mixed $actual,
        public readonly bool $ok,
        public readonly ?string $reason = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'matcher' => $this->matcher,
            'operator' => $this->operator,
            'expected' => $this->expected,
            'actual' => $this->actual,
            'ok' => $this->ok,
            'reason' => $this->reason,
        ];
    }
}
