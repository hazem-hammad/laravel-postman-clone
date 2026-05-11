<?php

namespace HazemHammad\PostmanClone\Support;

class Storage
{
    public static function dir(): string
    {
        return storage_path('postman-clone');
    }

    public static function ensureDir(): void
    {
        $dir = self::dir();
        if (! is_dir($dir)) {
            mkdir($dir, 0775, recursive: true);
        }
    }

    public static function path(string $relative): string
    {
        return self::dir() . '/' . ltrim($relative, '/');
    }

    public static function uploadsDir(): string
    {
        return self::path('uploads');
    }

    /**
     * v0.5.5 — physical home for collections materialised by the bundle
     * importer. Lives parallel to `uploads/` so the registry can scan it
     * with the same shape (one `<id>.postman_collection.json` per entry,
     * a sibling `imported.json` index).
     */
    public static function importedDir(): string
    {
        return self::path('imported');
    }

    public static function environmentsOverridePath(): string
    {
        return self::path('environments.local.json');
    }

    /**
     * v0.7.7 — per-developer overrides for `--pc-*` design tokens edited
     * from the settings drawer. Gitignored, same shape as the env
     * overrides file: a flat `{ "<token>": "<value>" }` map.
     */
    public static function themeOverridePath(): string
    {
        return self::path('theme.local.json');
    }
}
