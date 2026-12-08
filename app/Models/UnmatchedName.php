<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A catalog name no alias matched (or that matched more than one species),
 * waiting for review at /review/unmatched. import:offerings rebuilds the list
 * on every run, keeping first_seen for names that were already on it.
 */
#[Fillable(['nursery_id', 'raw_name', 'season', 'scientific_name', 'source_url', 'first_seen', 'resolved_species_id'])]
class UnmatchedName extends Model
{
    protected function casts(): array
    {
        return [
            'first_seen' => 'datetime',
        ];
    }

    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class);
    }
}
