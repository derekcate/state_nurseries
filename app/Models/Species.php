<?php

namespace App\Models;

use App\Enums\PlantType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['scientific_name', 'common_name', 'slug', 'usda_symbol', 'usda_native', 'usda_growth', 'usda_states', 'plant_type'])]
class Species extends Model
{
    protected $table = 'species';

    protected function casts(): array
    {
        return [
            'plant_type' => PlantType::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(SpeciesAlias::class);
    }

    public function offerings(): HasMany
    {
        return $this->hasMany(Offering::class);
    }

    /** USDA's state codes where the plant grows wild, e.g. ['AL', 'AR']. */
    public function usdaStateCodes(): array
    {
        return $this->usda_states ? explode(' ', $this->usda_states) : [];
    }

    /**
     * USDA's native status as a phrase: "native to the lower 48 states",
     * "introduced in the lower 48 states", "native to Hawaii", or null when
     * USDA has nothing for the regions we show.
     */
    public function nativeSummary(): ?string
    {
        if (! $this->usda_native) {
            return null;
        }
        $regions = ['L48' => 'the lower 48 states', 'AK' => 'Alaska', 'HI' => 'Hawaii'];
        $native = [];
        $introduced = [];
        $mixed = [];
        foreach (explode(' ', $this->usda_native) as $pair) {
            [$region, $status] = array_pad(explode(':', $pair, 2), 2, '');
            if (! isset($regions[$region])) {
                continue;
            }
            // USDA codes: N native, I introduced, NI both (native in part of the region).
            match (rtrim($status, '?')) {
                'N' => $native[] = $regions[$region],
                'I', 'W' => $introduced[] = $regions[$region],
                'NI', 'IN' => $mixed[] = $regions[$region],
                default => null,
            };
        }
        $and = fn (array $list) => collect($list)->join(', ', ' and ');
        $parts = array_filter([
            $native ? 'native to '.$and($native) : null,
            $mixed ? 'native to parts of '.$and($mixed).' and introduced elsewhere there' : null,
            $introduced ? 'introduced (not native) in '.$and($introduced) : null,
        ]);

        return $parts ? implode('; ', $parts) : null;
    }

    /** USDA's growth habits, lower case, e.g. "shrub or tree". */
    public function growthSummary(): ?string
    {
        if (! $this->usda_growth) {
            return null;
        }
        $habits = array_map(fn ($h) => match ($h) {
            'Forb/herb' => 'wildflower',
            'Graminoid' => 'grass or grasslike plant',
            default => strtolower($h),
        }, explode('; ', $this->usda_growth));

        return collect($habits)->join(', ', ' or ');
    }

    /** From USDA's data, e.g. "a tree, native to the lower 48 states"; null without it. */
    public function about(): ?string
    {
        $growth = $this->growthSummary();
        $parts = array_filter([
            $growth ? (preg_match('/^[aeiou]/', $growth) ? 'an ' : 'a ').$growth : null,
            $this->nativeSummary(),
        ]);

        return $parts ? implode(', ', $parts) : null;
    }

    public function usdaUrl(): ?string
    {
        return $this->usda_symbol ? 'https://plants.usda.gov/plant-profile/'.$this->usda_symbol : null;
    }
}
