<?php

namespace App\Models;

use App\Enums\PriceUnit;
use App\Enums\StockType;
use App\Support\Season;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'nursery_id', 'species_id', 'season', 'stock_type', 'size_or_age', 'bundle_size',
    'price', 'price_unit', 'in_stock', 'raw_name', 'source_url', 'checked_on', 'imported_at', 'import_run_id',
])]
class Offering extends Model
{
    protected function casts(): array
    {
        return [
            'stock_type' => StockType::class,
            'price_unit' => PriceUnit::class,
            'price' => 'decimal:3',
            'in_stock' => 'boolean',
            'checked_on' => 'date',
            'imported_at' => 'datetime',
        ];
    }

    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class);
    }

    public function species(): BelongsTo
    {
        return $this->belongsTo(Species::class);
    }

    /** "$3.00 each", "$41.00 for 25", "$41.00 per bundle", "$60.00" */
    public function priceLabel(): ?string
    {
        if ($this->price === null) {
            return null;
        }
        // Two decimals, or three when there is a third ("$0.078 each").
        $value = (float) $this->price;
        $price = '$'.number_format($value, round($value * 100, 6) == floor(round($value * 100, 6)) ? 2 : 3);

        return match (true) {
            $this->price_unit === PriceUnit::Each && $this->bundle_size > 1 => "$price each, in lots of {$this->bundle_size}",
            $this->price_unit === PriceUnit::Each => "$price each",
            $this->price_unit === PriceUnit::Bundle && $this->bundle_size !== null => "$price for {$this->bundle_size}",
            $this->price_unit === PriceUnit::Bundle => "$price per bundle",
            default => $price,
        };
    }

    public function isCurrentSeason(): bool
    {
        return $this->season === Season::current();
    }
}
