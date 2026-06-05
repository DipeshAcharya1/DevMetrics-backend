<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a GitHub Pull Request stored locally for analytics.
 *
 * @property int         $id
 * @property int         $repository_id
 * @property int         $github_id
 * @property int         $number
 * @property string      $title
 * @property string      $author
 * @property string      $state
 * @property \Carbon\Carbon $github_created_at
 * @property \Carbon\Carbon|null $merged_at
 * @property \Carbon\Carbon|null $closed_at
 * @property int         $additions
 * @property int         $deletions
 * @property int         $changed_files
 */
class PullRequest extends Model
{
    protected $fillable = [
        'repository_id',
        'github_id',
        'number',
        'title',
        'author',
        'state',
        'github_created_at',
        'merged_at',
        'closed_at',
        'additions',
        'deletions',
        'changed_files',
    ];

    protected function casts(): array
    {
        return [
            'github_created_at' => 'datetime',
            'merged_at'         => 'datetime',
            'closed_at'         => 'datetime',
        ];
    }

    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    /** The repository this PR belongs to. */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /** Reviews submitted against this PR. */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Returns cycle time in hours (open → merge).
     * Returns null for unmerged PRs.
     */
    public function cycleTimeHours(): ?float
    {
        if (!$this->merged_at) {
            return null;
        }

        return $this->github_created_at->diffInMinutes($this->merged_at) / 60;
    }

    /**
     * Returns hours until the first review was submitted.
     */
    public function responseTimeHours(): ?float
    {
        $first = $this->reviews()->orderBy('submitted_at')->first();

        if (!$first) {
            return null;
        }

        return $this->github_created_at->diffInMinutes($first->submitted_at) / 60;
    }
}
