<?php

namespace HazemHammad\PostmanClone\Services\Storage;

/**
 * Array-backed storage for CI runs. The `postman-clone:run` artisan command
 * binds this driver so a pipeline doesn't write to the host's history file —
 * keeps CI ephemeral and avoids contention if multiple jobs share a runner.
 *
 * Ids start at 1 and auto-increment. The process is the lifetime; state
 * doesn't survive a fresh container.
 */
class MemoryStorage implements StorageInterface
{
    /** @var array<int, array<string, mixed>> */
    private array $rows = [];

    private int $nextId = 1;

    /**
     * @param array<string, mixed> $data
     */
    public function writeRun(array $data): int
    {
        $id = $this->nextId++;
        $row = $data;
        $row['id'] = $id;
        if (! array_key_exists('created_at', $row)) {
            $row['created_at'] = now();
        }
        $this->rows[$id] = $row;
        return $id;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->rows[$id] ?? null;
    }

    public function prune(int $maxRows, int $maxDays): void
    {
        // No-op. CI runs are ephemeral; retention isn't meaningful here.
    }
}
