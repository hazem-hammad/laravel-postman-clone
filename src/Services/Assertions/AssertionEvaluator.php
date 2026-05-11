<?php

namespace HazemHammad\PostmanClone\Services\Assertions;

use HazemHammad\PostmanClone\Services\Execution\ResultDto;

class AssertionEvaluator
{
    /**
     * @param array<int, AssertionDefinition> $assertions
     */
    public function evaluate(ResultDto $result, array $assertions): EvaluationResult
    {
        $outcomes = [];
        $extracted = [];

        foreach ($assertions as $def) {
            $actual = $this->extractActual($result, $def);
            [$ok, $reason] = $this->applyOperator($def->operator, $actual, $def->expected);

            $outcomes[] = new AssertionOutcome(
                id: $def->id,
                matcher: $def->matcher,
                operator: $def->operator,
                expected: $def->expected,
                actual: $actual,
                ok: $ok,
                reason: $reason,
            );
        }

        return new EvaluationResult($outcomes, $extracted);
    }

    private function extractActual(ResultDto $result, AssertionDefinition $def): mixed
    {
        return match ($def->matcher) {
            'status' => $result->status,
            // Task 2 expands: header, body.json, body.text, body.schema, response_time_ms.
            default => throw new \LogicException("Matcher '{$def->matcher}' not yet supported"),
        };
    }

    /**
     * @return array{0: bool, 1: ?string}
     */
    private function applyOperator(string $op, mixed $actual, mixed $expected): array
    {
        // Task 2 expands: not_equals, contains, regex, exists, type, range, length.
        if ($op === 'equals') {
            $ok = $actual == $expected;
            if ($ok) {
                return [true, null];
            }
            $expectedStr = is_scalar($expected) ? (string) $expected : (string) json_encode($expected);
            $actualStr = is_scalar($actual) ? (string) $actual : (string) json_encode($actual);

            return [false, "expected {$expectedStr}, got {$actualStr}"];
        }
        throw new \LogicException("Operator '{$op}' not yet supported");
    }
}
