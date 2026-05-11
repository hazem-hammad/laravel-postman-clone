<?php

namespace HazemHammad\PostmanClone\Services\Assertions;

class JsonPathEvaluator
{
    /**
     * Minimal JSONPath subset:
     *   $          → root
     *   $.a.b      → dotted access
     *   $.a[0]     → array index
     *   $.a[*].b   → wildcard projection (returns array)
     *
     * Out of scope (v0.3): filter expressions ($..[?(...)]), slices ([0:5]),
     * recursive descent (..).
     */
    public static function get(mixed $doc, string $path): mixed
    {
        if ($path === '$' || $path === '') {
            return $doc;
        }

        $stripped = preg_replace('/^\$\.?/', '', $path);
        if (! is_string($stripped)) {
            return null;
        }

        $segments = self::tokenize($stripped);

        return self::walk($doc, $segments);
    }

    /**
     * @param array<int, string> $segments
     */
    private static function walk(mixed $cursor, array $segments): mixed
    {
        foreach ($segments as $i => $seg) {
            if ($seg === '*') {
                if (! is_array($cursor)) {
                    return null;
                }
                $children = array_values($cursor);
                $rest = array_slice($segments, $i + 1);
                if ($rest === []) {
                    return $children;
                }

                return array_map(
                    static fn (mixed $child): mixed => self::walk($child, $rest),
                    $children,
                );
            }

            // Numeric index (string of digits) acts as integer array access.
            if (is_array($cursor) && ctype_digit($seg)) {
                $idx = (int) $seg;
                if (! array_key_exists($idx, $cursor)) {
                    return null;
                }
                $cursor = $cursor[$idx];
                continue;
            }

            if (is_array($cursor) && array_key_exists($seg, $cursor)) {
                $cursor = $cursor[$seg];
                continue;
            }

            return null;
        }

        return $cursor;
    }

    /** @return array<int, string> */
    private static function tokenize(string $path): array
    {
        $tokens = [];
        foreach (explode('.', $path) as $piece) {
            if ($piece === '') {
                continue;
            }
            if (preg_match('/^([^\[\]]*)((?:\[(?:\d+|\*)\])+)$/', $piece, $m) === 1) {
                $key = $m[1];
                if ($key !== '') {
                    $tokens[] = $key;
                }
                if (preg_match_all('/\[(\d+|\*)\]/', $m[2], $matches) > 0) {
                    foreach ($matches[1] as $idx) {
                        $tokens[] = (string) $idx;
                    }
                }
                continue;
            }
            $tokens[] = $piece;
        }

        return $tokens;
    }
}
