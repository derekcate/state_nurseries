<?php

namespace App\Models;

use App\Enums\SourceType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['nursery_id', 'source_type', 'started_at', 'finished_at', 'rows_seen', 'rows_matched', 'notes'])]
class ImportRun extends Model
{
    protected function casts(): array
    {
        return [
            'source_type' => SourceType::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class);
    }
}
