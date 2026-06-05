<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a GitHub repository connected by a user.
 *
 * @property int         $id
 * @property int         $user_id
 * @property int         $github_id
 * @property string      $name
 * @property string      $full_name
 * @property bool        $is_private
 * @property string      $default_branch
 * @property string|null $language
 * @property \Carbon\Carbon|null $last_synced_at
 */
class Repository extends Model
{
    protected $fillable = [
        'user_id',
        'github_id',
        'name',
        'full_name',
        'is_private',
        'default_branch',
        'language',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'is_private'     => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    /** The user who connected this repository. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Pull requests belonging to this repository. */
    public function pullRequests(): HasMany
    {
        return $this->hasMany(PullRequest::class);
    }

    /** Sync jobs for this repository. */
    public function syncJobs(): HasMany
    {
        return $this->hasMany(SyncJob::class);
    }
}
