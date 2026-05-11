<?php

namespace HazemHammad\PostmanClone\Services\Storage;

use Carbon\Carbon;
use HazemHammad\PostmanClone\Models\Run;

/**
 * The original SQLite-backed storage path, lifted out of `HistoryRecorder`
 * so the recorder can depend on the interface instead of the model. All
 * casts and column semantics are owned by the `Run` Eloquent model — this
 * class is a thin write-through.
 */
class DatabaseStorage implements StorageInterface
{
    /**
     * @param array<string, mixed> $data
     */
    public function writeRun(array $data): int
    {
        /** @var Run $run */
        $run = Run::create($data);
        return (int) $run->id;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $run = Run::find($id);
        return $run?->toArray();
    }

    public function prune(int $maxRows, int $maxDays): void
    {
        Run::where('created_at', '<', Carbon::now()->subDays($maxDays))->delete();

        $count = Run::count();
        if ($count > $maxRows) {
            $toDelete = $count - $maxRows;
            $ids = Run::orderBy('created_at', 'asc')
                ->orderBy('id', 'asc')
                ->limit($toDelete)
                ->pluck('id');
            Run::whereIn('id', $ids)->delete();
        }
    }
}
