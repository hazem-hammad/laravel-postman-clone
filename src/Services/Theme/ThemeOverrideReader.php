<?php

namespace HazemHammad\PostmanClone\Services\Theme;

use HazemHammad\PostmanClone\Support\Storage;

/**
 * v0.7.7 — reads per-developer `--pc-*` token overrides from
 * `storage/postman-clone/theme.local.json` and merges them on top of the
 * config-level defaults (`config('postman-clone.theme.tokens')`).
 *
 * The reader is intentionally narrow: only the keys present in the config
 * defaults are accepted. Stray keys in the override file are dropped so a
 * stale or hand-edited file can't inject arbitrary CSS variables that the
 * SPA isn't prepared to render.
 */
class ThemeOverrideReader
{
    /**
     * @return array<string,string> Merged token map: config defaults with
     *                              valid override values layered on top.
     */
    public function merged(): array
    {
        $defaults = $this->defaults();
        $overrides = $this->loadOverrides();

        $merged = $defaults;
        foreach ($overrides as $key => $value) {
            // Only honour keys that exist in the config defaults — see
            // class docblock.
            if (! array_key_exists($key, $defaults) || ! is_string($value)) {
                continue;
            }
            $merged[$key] = $value;
        }
        return $merged;
    }

    /**
     * @return array<string,string> Just the override layer — useful for
     *                              the settings drawer's "modified" badges.
     */
    public function overrides(): array
    {
        $defaults = $this->defaults();
        $raw = $this->loadOverrides();

        $out = [];
        foreach ($raw as $key => $value) {
            if (array_key_exists($key, $defaults) && is_string($value)) {
                $out[$key] = $value;
            }
        }
        return $out;
    }

    /**
     * @return array<string,string>
     */
    protected function defaults(): array
    {
        /** @var array<string,string> $tokens */
        $tokens = config('postman-clone.theme.tokens', []) ?: [];
        return $tokens;
    }

    /**
     * @return array<string,mixed>
     */
    protected function loadOverrides(): array
    {
        $path = Storage::themeOverridePath();
        if (! is_file($path)) {
            return [];
        }
        $contents = file_get_contents($path);
        if ($contents === false || $contents === '') {
            return [];
        }
        $data = json_decode($contents, associative: true);
        return is_array($data) ? $data : [];
    }
}
