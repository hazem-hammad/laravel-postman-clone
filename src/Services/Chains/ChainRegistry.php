<?php

namespace HazemHammad\PostmanClone\Services\Chains;

use InvalidArgumentException;
use Throwable;

/**
 * Lightweight chain registry — maps `chain.id` to a file path so the
 * HTTP `POST /api/chains/{id}/run` route can resolve `{id}` to a
 * loadable file. Reads from `postman-clone.chains` config (a flat
 * list of paths, same shape as `postman-clone.collections`).
 *
 * The id used in the URL is the `id` declared inside the chain file
 * itself (kebab-case per the JSON Schema). We deliberately don't add
 * synthetic prefixes (`cfg:`, `up:`) like CollectionRegistry: chain
 * ids are human-typed in the chain file already, and there's no
 * `uploads` analog in v0.6.
 *
 * Construction is cheap (`config()` lookup), but the loader call per
 * entry can read each YAML/JSON off disk — so the cache below maps
 * id → path once per request lifecycle to keep `find()` O(1) on
 * subsequent calls.
 */
class ChainRegistry
{
    /** @var array<string, string>|null id → absolute path */
    private ?array $cache = null;

    /**
     * @return array<int, array{id:string, name:string, path:string}>
     */
    public function all(): array
    {
        $this->prime();
        $out = [];
        foreach ($this->cache ?? [] as $id => $path) {
            $name = $id;
            try {
                $chain = ChainLoader::loadFromFile($path);
                $name = $chain->name;
            } catch (Throwable) {
                // Surface as id; the controller will hit the same
                // error on resolution anyway and can report cleanly.
            }
            $out[] = ['id' => $id, 'name' => $name, 'path' => $path];
        }

        return $out;
    }

    public function findPath(string $id): ?string
    {
        $this->prime();

        return $this->cache[$id] ?? null;
    }

    public function load(string $id): Chain
    {
        $path = $this->findPath($id);
        if ($path === null) {
            throw new InvalidArgumentException("No registered chain with id '{$id}'");
        }

        return ChainLoader::loadFromFile($path);
    }

    private function prime(): void
    {
        if ($this->cache !== null) {
            return;
        }
        $this->cache = [];

        $paths = config('postman-clone.chains', []);
        if (! is_array($paths)) {
            return;
        }

        foreach ($paths as $path) {
            if (! is_string($path) || ! is_file($path)) {
                continue;
            }
            try {
                $chain = ChainLoader::loadFromFile($path);
            } catch (Throwable) {
                continue;
            }
            if ($chain->id === '') {
                continue;
            }
            // First registration wins on id collision — keeps the
            // resolution deterministic (matches CollectionRegistry).
            if (! array_key_exists($chain->id, $this->cache)) {
                $this->cache[$chain->id] = $path;
            }
        }
    }
}
