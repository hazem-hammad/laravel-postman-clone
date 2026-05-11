<?php

namespace HazemHammad\PostmanClone\Services\Assertions;

class AssertionDefinition
{
    /**
     * @param array{path?: string, header?: string, schema?: string, as?: string} $targetMeta
     */
    public function __construct(
        public readonly string $id,
        public readonly string $matcher,   // 'status' | 'header' | 'body.json' | 'body.text' | 'body.schema' | 'response_time_ms' | 'extract'
        public readonly string $operator,  // 'equals' | 'not_equals' | 'contains' | … (Task 2)
        public readonly mixed $expected,
        public readonly array $targetMeta = [],
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        /** @var array{path?: string, header?: string, schema?: string, as?: string} $targetMeta */
        $targetMeta = is_array($row['target_meta'] ?? null) ? $row['target_meta'] : [];

        return new self(
            id: isset($row['id']) && is_string($row['id']) && $row['id'] !== ''
                ? $row['id']
                : bin2hex(random_bytes(4)),
            matcher: (string) ($row['matcher'] ?? ''),
            operator: (string) ($row['operator'] ?? 'equals'),
            expected: $row['expected'] ?? null,
            targetMeta: $targetMeta,
        );
    }
}
