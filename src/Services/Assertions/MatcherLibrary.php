<?php

namespace HazemHammad\PostmanClone\Services\Assertions;

class MatcherLibrary
{
    /**
     * Apply an operator. Returns [ok, reasonIfFail].
     *
     * Operators:
     *   equals / not_equals       — loose comparison (==), scalar-friendly.
     *   contains / not_contains   — substring on strings.
     *   matches                   — PHP preg_match; $expected is a regex *with* delimiters.
     *   exists / not_exists       — null check on $actual.
     *   is_type                   — one of: string, number, bool, array, object, null.
     *   in_range                  — $expected = [min, max] inclusive, $actual numeric.
     *   length                    — count() for arrays, mb_strlen() for strings.
     *
     * @return array{0: bool, 1: ?string}
     */
    public static function apply(string $op, mixed $actual, mixed $expected): array
    {
        return match ($op) {
            'equals' => self::cmp(
                $actual == $expected,
                'expected '.self::label($expected),
                $actual,
            ),
            'not_equals' => self::cmp(
                $actual != $expected,
                'expected not '.self::label($expected),
                $actual,
            ),
            'contains' => self::cmp(
                is_string($actual) && is_string($expected) && str_contains($actual, $expected),
                'expected to contain '.self::label($expected),
                $actual,
            ),
            'not_contains' => self::cmp(
                is_string($actual) && is_string($expected) && ! str_contains($actual, $expected),
                'expected NOT to contain '.self::label($expected),
                $actual,
            ),
            'matches' => self::cmp(
                is_string($actual) && is_string($expected) && @preg_match($expected, $actual) === 1,
                'expected to match regex '.self::label($expected),
                $actual,
            ),
            'exists' => self::cmp(
                $actual !== null,
                'expected to be non-null',
                $actual,
            ),
            'not_exists' => self::cmp(
                $actual === null,
                'expected to be null',
                $actual,
            ),
            'is_type' => self::cmp(
                self::isType($actual, is_string($expected) ? $expected : ''),
                'expected type '.self::label($expected),
                self::typeOf($actual),
            ),
            'in_range' => self::cmp(
                is_numeric($actual)
                    && is_array($expected)
                    && count($expected) === 2
                    && isset($expected[0], $expected[1])
                    && is_numeric($expected[0])
                    && is_numeric($expected[1])
                    && $actual >= $expected[0]
                    && $actual <= $expected[1],
                'expected in range '.self::label($expected),
                $actual,
            ),
            'length' => self::cmp(
                self::lengthOf($actual) === (is_numeric($expected) ? (int) $expected : -1),
                'expected length '.self::label($expected),
                self::lengthOf($actual),
            ),
            default => [false, "unknown operator: {$op}"],
        };
    }

    /**
     * @return array{0: bool, 1: ?string}
     */
    private static function cmp(bool $ok, string $expectedLabel, mixed $actualValue): array
    {
        if ($ok) {
            return [true, null];
        }

        return [false, "{$expectedLabel}, got ".self::label($actualValue)];
    }

    private static function isType(mixed $v, string $type): bool
    {
        return match ($type) {
            'string' => is_string($v),
            'number' => is_int($v) || is_float($v),
            'bool'   => is_bool($v),
            'array'  => is_array($v) && array_is_list($v),
            'object' => (is_array($v) && ! array_is_list($v)) || is_object($v),
            'null'   => $v === null,
            default  => false,
        };
    }

    private static function typeOf(mixed $v): string
    {
        if (is_string($v)) {
            return 'string';
        }
        if (is_int($v) || is_float($v)) {
            return 'number';
        }
        if (is_bool($v)) {
            return 'bool';
        }
        if ($v === null) {
            return 'null';
        }
        if (is_array($v)) {
            return array_is_list($v) ? 'array' : 'object';
        }

        return gettype($v);
    }

    private static function lengthOf(mixed $v): int
    {
        if (is_string($v)) {
            return mb_strlen($v);
        }
        if (is_array($v)) {
            return count($v);
        }

        return -1;
    }

    private static function label(mixed $v): string
    {
        if (is_scalar($v)) {
            return (string) $v;
        }
        $encoded = json_encode($v);

        return $encoded === false ? '<unencodable>' : $encoded;
    }
}
