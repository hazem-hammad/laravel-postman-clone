<?php

namespace HazemHammad\PostmanClone\Services\Assertions;

/**
 * Synthesises a JSON Schema + a default matcher pair from a single response
 * sample. Powers v0.3.5 — "save current response as expected sample":
 * after a successful run the user picks a strictness level and the builder
 * produces the assertion rows that get appended to the active tab.
 *
 * Strictness levels:
 *   - strict        : every top-level key is required; types are the inferred
 *                     scalar (string|integer|number|boolean|null|array|object).
 *                     Use when the response shape is stable and you want
 *                     regressions surfaced loudly.
 *   - loose         : no required keys; primitive types widen to `[type, 'null']`.
 *                     Use when you only want a shape sanity-check.
 *   - required-only : every top-level key is required, but values are still
 *                     widened to `[type, 'null']`. Use when you want to
 *                     guarantee the presence of fields without locking the
 *                     specific values.
 *
 * Default matchers emitted alongside the schema:
 *   - status equals <responseStatus>
 *   - response_time_ms in_range [0, max(500, timingMs * 5)]
 *     (the 5x amplification gives headroom for cold-start latency without
 *      becoming useless; the 500ms floor stops sub-100ms responses from
 *      generating impossibly tight bounds.)
 */
class ExpectedSampleBuilder
{
    /**
     * @return array{schema: array<string, mixed>, matchers: array<int, array<string, mixed>>}
     */
    public function buildFromSample(string $sampleBody, int $responseStatus, int $timingMs, string $strictness): array
    {
        $decoded = json_decode($sampleBody, true);

        return [
            'schema' => $this->schemaFor($decoded, $strictness),
            'matchers' => [
                [
                    'matcher' => 'status',
                    'operator' => 'equals',
                    'expected' => $responseStatus,
                ],
                [
                    'matcher' => 'response_time_ms',
                    'operator' => 'in_range',
                    'expected' => [0, max(500, $timingMs * 5)],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function schemaFor(mixed $v, string $strictness): array
    {
        if (is_array($v) && array_is_list($v)) {
            return [
                'type' => 'array',
                'items' => count($v) > 0 ? $this->schemaFor($v[0], $strictness) : [],
            ];
        }

        if (is_array($v)) {
            // strict + required-only force every observed key to be required;
            // loose explicitly does not.
            $required = $strictness === 'loose' ? [] : array_keys($v);
            $props = [];
            foreach ($v as $k => $vv) {
                $props[(string) $k] = $this->schemaFor($vv, $strictness);
            }

            return [
                'type' => 'object',
                'required' => $required,
                'properties' => $props,
            ];
        }

        $type = match (true) {
            is_string($v) => 'string',
            is_bool($v) => 'boolean',
            is_int($v) => 'integer',
            is_float($v) => 'number',
            $v === null => 'null',
            default => 'string',
        };

        // strict keeps the bare type; loose + required-only both widen to a
        // union with null so value-checks never fail. (required-only is "the
        // key must be present" — not "the value must be the exact type".)
        return [
            'type' => $strictness === 'strict' ? $type : [$type, 'null'],
        ];
    }
}
