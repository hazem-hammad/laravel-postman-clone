<?php

namespace HazemHammad\PostmanClone\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * v0.4.1 — aggregate row for a CollectionRunner invocation. Each child
 * `Run` belongs to one session via `run_session_id`. Lives on the same
 * `postman_clone_storage` connection as the underlying `runs` table.
 *
 * @property int $id
 * @property string $collection_id
 * @property ?string $folder_id
 * @property ?string $environment_id
 * @property string $status
 * @property int $total
 * @property int $passed
 * @property int $failed
 * @property int $skipped
 * @property ?\Illuminate\Support\Carbon $started_at
 * @property ?\Illuminate\Support\Carbon $ended_at
 * @property ?array<string, mixed> $summary_json
 * @property ?\Illuminate\Support\Carbon $created_at
 * @property ?\Illuminate\Support\Carbon $updated_at
 */
class RunSession extends Model
{
    protected $connection = 'postman_clone_storage';

    protected $table = 'run_sessions';

    protected $guarded = [];

    protected $attributes = [
        'status' => 'pending',
        'total' => 0,
        'passed' => 0,
        'failed' => 0,
        'skipped' => 0,
    ];

    protected $casts = [
        'total' => 'int',
        'passed' => 'int',
        'failed' => 'int',
        'skipped' => 'int',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'summary_json' => 'array',
    ];

    /**
     * @return HasMany<Run, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(Run::class, 'run_session_id');
    }
}
