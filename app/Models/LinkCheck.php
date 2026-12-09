<?php

namespace App\Models;

use App\Enums\LinkOutcome;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The latest links:check result for one of a nursery's links ('store' or 'info'). */
#[Fillable(['nursery_id', 'kind', 'url', 'outcome', 'status', 'final_url', 'detail', 'failures', 'checked_at'])]
class LinkCheck extends Model
{
    /** Broken this many weekly checks in a row before visitors are told. */
    public const FAILURES_TO_FLAG = 2;

    protected function casts(): array
    {
        return [
            'outcome' => LinkOutcome::class,
            'checked_at' => 'datetime',
        ];
    }

    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class);
    }

    public function isFlagged(): bool
    {
        return $this->failures >= self::FAILURES_TO_FLAG;
    }
}
