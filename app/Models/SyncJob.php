<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tracks the status & progress of a background GitHub data sync.
 *
 * Statuses: pending → running → completed | failed
 *
 * @property int         $id
 * @property int         $user_id
 * @property int|null    $repository_id
 * @property string      $status
 * @property int         $progress   0–100
 * @property string|null $error_message
 * @property \Carbon\Carbon|null $started_at
 * @property \Carbon\Carbon|null $completed_at
 */
class SyncJob extends Model
{
    protected $fillable = [
        'user_id',
        'repository_id',
        'status',
        'progress',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at'   => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    /** The user who triggered this sync. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The repository being synced (nullable for full-account syncs). */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    public function isRunning(): bool
    {
        return $this->status === 'running';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }
}
