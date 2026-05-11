<?php

namespace HazemHammad\PostmanClone\Services\Chains;

/**
 * A two-layer variable map used while a single chain is executing.
 *
 * Layer 1 — the base map (`$envVars`) is the merged view of config-level
 * environment variables plus any per-run overrides the caller supplied. It is
 * captured by value at construction time, so mutating the array passed into
 * the constructor afterwards does not affect the scope.
 *
 * Layer 2 — the chain-local overlay is a transient store written to by chain
 * steps (via `set()`). Overlay values shadow the base map. The overlay lives
 * and dies with the scope instance — two scopes constructed from the same
 * base never see each other's writes, so a chain cannot leak state into a
 * sibling run.
 *
 * Values are always stored as strings to match the rest of the variable
 * substitution pipeline (which expects string-typed values). The coercion
 * mirrors the rule used for data-row overrides in CollectionRunner:
 *
 *   - scalars     → cast to string ("42", "true", "false", "3.14")
 *   - arrays/obj  → JSON-encode
 *   - null        → delete the overlay key (does NOT touch the base map)
 */
class ChainVariableScope
{
    /** @var array<string, string> */
    private array $envVars;

    /** @var array<string, string> */
    private array $overlay = [];

    /**
     * @param  array<string, string>  $envVars  base layer: config-level env
     *                                          vars merged with per-run
     *                                          overrides. Captured by value.
     */
    public function __construct(array $envVars)
    {
        $this->envVars = $envVars;
    }

    /**
     * Write a value into the chain-local overlay.
     *
     * Passing `null` removes the overlay entry for `$name` — it does NOT
     * clear the underlying base map, so subsequent `get($name)` calls fall
     * through to the env-vars layer.
     */
    public function set(string $name, mixed $value): void
    {
        if ($value === null) {
            unset($this->overlay[$name]);

            return;
        }

        $this->overlay[$name] = self::coerce($value);
    }

    /**
     * Read a variable. Overlay wins over the base map. Returns null if the
     * name exists in neither layer.
     */
    public function get(string $name): ?string
    {
        if (array_key_exists($name, $this->overlay)) {
            return $this->overlay[$name];
        }

        if (array_key_exists($name, $this->envVars)) {
            return $this->envVars[$name];
        }

        return null;
    }

    /**
     * Materialize the merged view (env + overlay) as a flat string map.
     * Overlay entries shadow base entries with the same key.
     *
     * @return array<string, string>
     */
    public function snapshot(): array
    {
        return array_merge($this->envVars, $this->overlay);
    }

    /**
     * Coerce an arbitrary value into the string form the variable
     * substitution pipeline expects. Booleans are written as the literal
     * lowercase strings "true" / "false" (PHP's default cast would give
     * "1" / "" which is hostile to template interpolation), and complex
     * types fall back to JSON.
     */
    private static function coerce(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $encoded = json_encode($value);

        return $encoded === false ? '' : $encoded;
    }
}
