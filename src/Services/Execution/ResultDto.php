<?php

namespace HazemHammad\PostmanClone\Services\Execution;

use HazemHammad\PostmanClone\Services\Assertions\EvaluationResult;

class ResultDto
{
    /**
     * @param array<string, array<int,string>> $headers
     */
    public function __construct(
        public readonly ?int $status,
        public readonly array $headers,
        public readonly ?string $body,
        public readonly bool $bodyTruncated,
        public readonly ?int $sizeBytes,
        public readonly int $timingMs,
        public readonly ?string $errorKind,
        public readonly ?string $errorMessage,
        public readonly ?EvaluationResult $evaluation = null,
    ) {
    }

    public static function networkError(string $kind, string $message, int $timingMs): self
    {
        return new self(
            status: null,
            headers: [],
            body: null,
            bodyTruncated: false,
            sizeBytes: null,
            timingMs: $timingMs,
            errorKind: $kind,
            errorMessage: $message,
        );
    }

    /**
     * Return a clone of this DTO with `evaluation` set. The executor calls
     * this after building the result and running the evaluator — keeping
     * `ResultDto`'s constructor unchanged for the network-error path and
     * for every existing call site.
     */
    public function withEvaluation(?EvaluationResult $evaluation): self
    {
        return new self(
            status: $this->status,
            headers: $this->headers,
            body: $this->body,
            bodyTruncated: $this->bodyTruncated,
            sizeBytes: $this->sizeBytes,
            timingMs: $this->timingMs,
            errorKind: $this->errorKind,
            errorMessage: $this->errorMessage,
            evaluation: $evaluation,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'headers' => $this->headers,
            'body' => $this->body,
            'body_truncated' => $this->bodyTruncated,
            'size_bytes' => $this->sizeBytes,
            'timing_ms' => $this->timingMs,
            'error_kind' => $this->errorKind,
            'error_message' => $this->errorMessage,
            'evaluation' => $this->evaluation?->toArray(),
        ];
    }
}
