<?php

namespace App\Models;

use App\Enums\OperatorType;
use App\Enums\SalesMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'state_code', 'slug', 'name', 'operator', 'operator_type', 'sales_mode',
    'store_url', 'info_url', 'phone', 'email', 'eligibility',
    'sells_out_of_state', 'ships', 'conservation_only', 'min_order',
    'ordering_season', 'notes', 'last_verified',
])]
class Nursery extends Model
{
    protected function casts(): array
    {
        return [
            'operator_type' => OperatorType::class,
            'sales_mode' => SalesMode::class,
            'sells_out_of_state' => 'boolean',
            'ships' => 'boolean',
            'conservation_only' => 'boolean',
            'last_verified' => 'date',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class, 'state_code', 'code');
    }

    /** Other states this nursery also serves. */
    public function alsoServes(): BelongsToMany
    {
        return $this->belongsToMany(State::class, 'nursery_state', 'nursery_id', 'state_code', 'id', 'code');
    }

    public function offerings(): HasMany
    {
        return $this->hasMany(Offering::class);
    }

    /**
     * Short badges for limits a buyer should know about before clicking through.
     *
     * @return list<string>
     */
    public function badges(): array
    {
        $badges = [];
        if ($this->sells_out_of_state === false) {
            $badges[] = 'In-state buyers only';
        }
        if ($this->sells_out_of_state === true) {
            $badges[] = 'Sells out of state';
        }
        if ($this->conservation_only) {
            $badges[] = 'Conservation use only';
        }
        if ($this->min_order) {
            $badges[] = 'Minimum order: '.$this->min_order;
        }
        if ($this->ships) {
            $badges[] = 'Ships';
        }

        return $badges;
    }
}
