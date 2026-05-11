<?php

namespace HazemHammad\PostmanClone\Services\Storage;

/**
 * Abstraction over the run-history writer. Two drivers ship in v0.4:
 *
 * - `DatabaseStorage` — wraps `Run::create(...)` against the package's
 *   own sqlite/external connection. Default for the SPA.
 * - `MemoryStorage` — array-backed, no DB touch. Used by CI runs that
 *   don't need persisted history (`POSTMAN_CLONE_STORAGE_DRIVER=memory`).
 *
 * Bound in the service provider based on `config('postman-clone.storage.driver')`.
 */
interface StorageInterface
{
    /**
     * Persist a run record and return its id.
     *
     * @param array<string, mixed> $data
     */
    public function writeRun(array $data): int;

    /**
     * Read a run by id, or return null if missing.
     *
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array;

    /**
     * Trim history past the configured retention. No-op for `MemoryStorage`.
     */
    public function prune(int $maxRows, int $maxDays): void;
}
