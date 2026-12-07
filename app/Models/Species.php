<?php

namespace App\Models;

use App\Enums\PlantType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['scientific_name', 'common_name', 'slug', 'usda_symbol', 'plant_type'])]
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

    public function usdaUrl(): ?string
    {
        return $this->usda_symbol ? 'https://plants.usda.gov/plant-profile/'.$this->usda_symbol : null;
    }
}
