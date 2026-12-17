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
    'sells_out_of_state', 'sells_to', 'ships', 'conservation_only', 'min_order',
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

    public function linkChecks(): HasMany
    {
        return $this->hasMany(LinkCheck::class);
    }

    /**
     * The link checker's warning for this nursery's 'store' or 'info' link, if
     * it has been broken several checks in a row (and nurseries.csv hasn't
     * changed the address since). Load linkChecks first on lists.
     */
    public function brokenLink(string $kind): ?LinkCheck
    {
        $url = $kind === 'store' ? $this->store_url : $this->info_url;
        $check = $this->linkChecks->firstWhere('kind', $kind);

        return $check && $check->url === $url && $check->isFlagged() ? $check : null;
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
    /**
     * Can someone planting in this state buy here? true, false, or null when
     * the nursery doesn't say (the visitor should ask).
     */
    public function sellsFor(string $stateCode): ?bool
    {
        if ($stateCode === $this->state_code || $this->alsoServes->contains('code', $stateCode)) {
            return true;
        }
        if ($this->sells_out_of_state === false) {
            return false;
        }
        if ($this->sells_to) {
            return in_array($stateCode, explode(' ', $this->sells_to), true);
        }

        return $this->sells_out_of_state;
    }

    public function badges(): array
    {
        $badges = [];
        if ($this->sells_out_of_state === false) {
            $badges[] = 'In-state buyers only';
        }
        if ($this->sells_out_of_state === true) {
            $badges[] = $this->sells_to ? 'Sells to '.str_replace(' ', ', ', $this->sells_to) : 'Sells out of state';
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
