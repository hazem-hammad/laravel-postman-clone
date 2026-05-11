<?php

namespace HazemHammad\PostmanClone\Services\Assertions;

use HazemHammad\PostmanClone\Services\Execution\ResultDto;

class AssertionEvaluator
{
    /**
     * @param array<int, AssertionDefinition> $assertions
     */
    public function evaluate(ResultDto $result, array $assertions, string $resolvedBody = ''): EvaluationResult
    {
        $outcomes = [];
        $extracted = [];

        foreach ($assertions as $def) {
            $actual = $this->extractActual($result, $def, $resolvedBody);
            [$ok, $reason] = MatcherLibrary::apply($def->operator, $actual, $def->expected);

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

    private function extractActual(ResultDto $result, AssertionDefinition $def, string $resolvedBody): mixed
    {
        return match ($def->matcher) {
            'status' => $result->status,
            'response_time_ms' => $result->timingMs,
            'header' => $this->headerValue(
                $result->headers,
                isset($def->targetMeta['header']) ? (string) $def->targetMeta['header'] : '',
            ),
            'body.text' => $resolvedBody,
            'body.json' => JsonPathEvaluator::get(
                $resolvedBody === '' ? null : json_decode($resolvedBody, true),
                isset($def->targetMeta['path']) ? (string) $def->targetMeta['path'] : '$',
            ),
            // 'body.schema' lands in Task 4 (v0.3.2).
            // 'extract' lands in Task 6 (v0.3.6).
            default => throw new \LogicException("Matcher '{$def->matcher}' not yet supported"),
        };
    }

    /**
     * Headers are stored as ['Name' => ['v1', 'v2']]. Case-insensitive lookup;
     * multi-valued headers are joined with `, ` for the matcher payload.
     *
     * @param array<string, array<int,string>> $headers
     */
    private function headerValue(array $headers, string $name): ?string
    {
        if ($name === '') {
            return null;
        }
        $lower = strtolower($name);
        foreach ($headers as $key => $values) {
            if (strtolower((string) $key) === $lower) {
                return implode(', ', $values);
            }
        }

        return null;
    }
}
