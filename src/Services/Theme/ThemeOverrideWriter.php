<?php

namespace HazemHammad\PostmanClone\Services\Theme;

use HazemHammad\PostmanClone\Support\Storage;
use RuntimeException;

/**
 * v0.7.7 — atomic writer for the theme override file. Like the env writer
 * we use a write-temp-then-rename pattern so a crash mid-write can't leave
 * a half-formed JSON file on disk. Only keys present in the config-level
 * `theme.tokens` defaults are accepted (mirrors the reader's whitelist).
 */
class ThemeOverrideWriter
{
    /**
     * Replace the entire override map. Empty values (after trimming) clear
     * that token — equivalent to "reset just this token".
     *
     * @param array<string,string> $tokens
     */
    public function replace(array $tokens): void
    {
        /** @var array<string,string> $defaults */
        $defaults = config('postman-clone.theme.tokens', []) ?: [];

        $clean = [];
        foreach ($tokens as $key => $value) {
            if (! array_key_exists($key, $defaults)) {
                continue;
            }
            if (! is_string($value)) {
                continue;
            }
            $trimmed = trim($value);
            if ($trimmed === '') {
                continue;
            }
            $clean[$key] = $trimmed;
        }

        $this->persist($clean);
    }

    /**
     * Delete the override file entirely — reset to config defaults.
     */
    public function reset(): void
    {
        $path = Storage::themeOverridePath();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @param array<string,string> $tokens
     */
    protected function persist(array $tokens): void
    {
        Storage::ensureDir();
        $path = Storage::themeOverridePath();

        // Atomic write: serialise to a sibling tmp file, then rename. On
        // POSIX rename() is atomic for files on the same filesystem.
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        $encoded = json_encode(
            $tokens,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        if (file_put_contents($tmp, $encoded) === false) {
            throw new RuntimeException("Could not write theme override tmp file at {$tmp}");
        }
        if (! @rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException("Could not rename {$tmp} to {$path}");
        }
    }
}
