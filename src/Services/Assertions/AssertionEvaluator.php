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
            // Variable extraction: pull a JSONPath value out of the response body
            // and stash it in `$extracted`. The substitution layer on the SPA
            // merges these as transient, session-local overrides. The row's
            // outcome is always-ok unless `operator === 'required'`, in which
            // case a missed path marks the row as failed.
            if ($def->matcher === 'extract') {
                $path = isset($def->targetMeta['path']) ? (string) $def->targetMeta['path'] : '$';
                $as = isset($def->targetMeta['as']) && $def->targetMeta['as'] !== ''
                    ? (string) $def->targetMeta['as']
                    : $def->id;
                $decoded = $resolvedBody === '' ? null : json_decode($resolvedBody, true);
                $value = JsonPathEvaluator::get($decoded, $path);

                $present = $value !== null;
                if ($present) {
                    $extracted[$as] = $value;
                }

                $ok = $def->operator === 'required' ? $present : true;
                $reason = $ok ? null : "extract missed: {$path}";

                $outcomes[] = new AssertionOutcome(
                    id: $def->id,
                    matcher: 'extract',
                    operator: $def->operator,
                    expected: ['path' => $path, 'as' => $as],
                    actual: $value,
                    ok: $ok,
                    reason: $reason,
                );

                continue;
            }

            // JSON Schema validation is its own thing — the matcher's "expected"
            // value is the schema itself, not something to compare against, so we
            // skip the operator path entirely.
            if ($def->matcher === 'body.schema') {
                [$ok, $reason] = JsonSchemaEvaluator::validate($resolvedBody, (string) $def->expected);
                // Surface the failing data path (everything before the ": ") in
                // `actual` so the UI can highlight it; `null` on success.
                $actualPath = null;
                if (! $ok && $reason !== null) {
                    $colon = strpos($reason, ': ');
                    $actualPath = $colon === false ? null : substr($reason, 0, $colon);
                }
                $outcomes[] = new AssertionOutcome(
                    id: $def->id,
                    matcher: $def->matcher,
                    operator: $def->operator,
                    expected: $def->expected,
                    actual: $actualPath,
                    ok: $ok,
                    reason: $reason,
                );

                continue;
            }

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
            // 'body.schema' is handled before extractActual is called.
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
