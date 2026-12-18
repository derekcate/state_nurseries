<?php

namespace App\Models;

use App\Enums\StateStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'slug', 'status', 'status_note', 'status_url', 'district_sales_url', 'district_sales_note'])]
class State extends Model
{
    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'status' => StateStatus::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Nurseries located in this state. */
    public function nurseries(): HasMany
    {
        return $this->hasMany(Nursery::class, 'state_code', 'code');
    }

    /** links:check results for the district sales link. */
    public function linkChecks(): HasMany
    {
        return $this->hasMany(LinkCheck::class, 'state_code', 'code');
    }

    /** The district sales link's check, if it has failed enough times to warn visitors. */
    public function brokenLink(string $kind = 'district'): ?LinkCheck
    {
        $check = $this->linkChecks->firstWhere('kind', $kind);

        return $check && $check->url === $this->district_sales_url && $check->isFlagged() ? $check : null;
    }

    /** Nurseries in other states that also serve this one (Maryland's serves Delaware). */
    public function servedBy(): BelongsToMany
    {
        return $this->belongsToMany(Nursery::class, 'nursery_state', 'state_code', 'nursery_id', 'code', 'id');
    }
}
