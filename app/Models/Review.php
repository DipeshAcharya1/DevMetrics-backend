<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents a single PR review event fetched from GitHub.
 *
 * @property int    $id
 * @property int    $pull_request_id
 * @property int    $github_id
 * @property string $reviewer
 * @property \Carbon\Carbon $submitted_at
 * @property string $state  APPROVED | CHANGES_REQUESTED | COMMENTED | DISMISSED
 */
class Review extends Model
{
    protected $fillable = [
        'pull_request_id',
        'github_id',
        'reviewer',
        'submitted_at',
        'state',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
        ];
    }

    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    /** The pull request this review belongs to. */
    public function pullRequest(): BelongsTo
    {
        return $this->belongsTo(PullRequest::class);
    }
}
