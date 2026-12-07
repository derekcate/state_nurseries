<?php

namespace App\Models;

use App\Enums\AliasKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['species_id', 'name', 'name_normalized', 'kind'])]
class SpeciesAlias extends Model
{
    protected function casts(): array
    {
        return [
            'kind' => AliasKind::class,
        ];
    }

    public function species(): BelongsTo
    {
        return $this->belongsTo(Species::class);
    }
}
