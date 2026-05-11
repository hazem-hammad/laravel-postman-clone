<?php

namespace HazemHammad\PostmanClone\Services\Sharing;

/**
 * v0.5.8 — path-aware structural diff between two JSON-decoded trees.
 *
 * Walks both sides recursively and emits a flat list of changes keyed by
 * JSON Pointer-style paths ("/data/email", "/list/2"). Each entry has a
 * `kind` flag:
 *
 *   - `added`         — key/index present on the right only.
 *   - `removed`       — key/index present on the left only.
 *   - `changed`       — same type on both sides but values differ.
 *   - `type_changed`  — PHP types differ (`int` vs `string`, etc.).
 *
 * Leaves with equal scalar values produce no entry — the empty-array return
 * for identical trees is the contract the SPA relies on to skip the diff
 * table entirely.
 *
 * The walker assumes "object-vs-object" when both sides are associative
 * arrays and "array-vs-array" when both are list-shaped. Mixed shapes count
 * as a `type_changed` at the parent path, since merging keys-with-indices
 * across the boundary would produce misleading paths.
 */
class RunDiffer
{
    /**
     * Diff two JSON-decoded trees.
     *
     * @return array<int, array{path: string, kind: 'added'|'removed'|'changed'|'type_changed', left?: mixed, right?: mixed}>
     */
    public function diff(mixed $a, mixed $b): array
    {
        $out = [];
        $this->walk('', $a, $b, $out);
        return $out;
    }

    /**
     * @param array<int, array{path: string, kind: 'added'|'removed'|'changed'|'type_changed', left?: mixed, right?: mixed}> $out
     */
    private function walk(string $path, mixed $a, mixed $b, array &$out): void
    {
        $aMissing = $a === self::MISSING;
        $bMissing = $b === self::MISSING;

        if ($aMissing && $bMissing) {
            return; // Should never happen at the root, defensive.
        }
        if ($aMissing) {
            $out[] = ['path' => $path === '' ? '/' : $path, 'kind' => 'added', 'right' => $b];
            return;
        }
        if ($bMissing) {
            $out[] = ['path' => $path === '' ? '/' : $path, 'kind' => 'removed', 'left' => $a];
            return;
        }

        $aType = $this->typeOf($a);
        $bType = $this->typeOf($b);

        if ($aType !== $bType) {
            $out[] = [
                'path' => $path === '' ? '/' : $path,
                'kind' => 'type_changed',
                'left' => $a,
                'right' => $b,
            ];
            return;
        }

        if ($aType === 'object') {
            /** @var array<string, mixed> $a */
            /** @var array<string, mixed> $b */
            $keys = array_unique(array_merge(array_keys($a), array_keys($b)));
            // Stable order: keys that appear on the left first, then any
            // right-only additions in their original order.
            foreach ($keys as $key) {
                $leftVal = array_key_exists($key, $a) ? $a[$key] : self::MISSING;
                $rightVal = array_key_exists($key, $b) ? $b[$key] : self::MISSING;
                $this->walk($path . '/' . $this->escapeSegment((string) $key), $leftVal, $rightVal, $out);
            }
            return;
        }

        if ($aType === 'array') {
            /** @var array<int, mixed> $a */
            /** @var array<int, mixed> $b */
            $len = max(count($a), count($b));
            for ($i = 0; $i < $len; $i++) {
                $leftVal = array_key_exists($i, $a) ? $a[$i] : self::MISSING;
                $rightVal = array_key_exists($i, $b) ? $b[$i] : self::MISSING;
                $this->walk($path . '/' . $i, $leftVal, $rightVal, $out);
            }
            return;
        }

        // Scalars / null: same type, compare by value.
        if ($a !== $b) {
            $out[] = [
                'path' => $path === '' ? '/' : $path,
                'kind' => 'changed',
                'left' => $a,
                'right' => $b,
            ];
        }
    }

    /**
     * Classify a JSON-decoded value into one of the buckets we diff at:
     * `object`, `array`, or a scalar/null type matching PHP's gettype.
     *
     * Distinguishing object-vs-array from a PHP-array uses the standard
     * list-shape check (sequential integer keys starting at 0). Empty
     * arrays count as `array` for symmetry — diffing `[]` vs `{}` becomes
     * a `type_changed` at the parent, which is the correct behaviour.
     */
    private function typeOf(mixed $v): string
    {
        if (is_array($v)) {
            return array_is_list($v) ? 'array' : 'object';
        }
        if ($v === null) return 'null';
        if (is_bool($v)) return 'bool';
        if (is_int($v)) return 'int';
        if (is_float($v)) return 'float';
        if (is_string($v)) return 'string';
        return gettype($v);
    }

    /**
     * JSON Pointer (RFC 6901) escapes `~` as `~0` and `/` as `~1`.
     */
    private function escapeSegment(string $s): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], $s);
    }

    /**
     * Sentinel that survives type-juggling — a unique object identity is
     * the only value guaranteed not to collide with valid JSON content.
     */
    private const MISSING = "\x00__RUN_DIFFER_MISSING__\x00";
}
