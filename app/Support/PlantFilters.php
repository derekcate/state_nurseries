<?php

namespace App\Support;

use App\Enums\StockType;
use App\Models\Offering;
use App\Models\State;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * The filters on plant pages and search results, read from the query string:
 * ?plant_in=texas (state slug), ?stock=bareroot, ?ships=1.
 */
class PlantFilters
{
    public function __construct(
        public readonly ?State $plantIn = null,
        public readonly ?StockType $stock = null,
        public readonly bool $ships = false,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $slug = (string) $request->query('plant_in', '');

        return new self(
            $slug !== '' ? State::where('slug', $slug)->first() : null,
            StockType::tryFrom((string) $request->query('stock', '')),
            $request->boolean('ships'),
        );
    }

    public function active(): bool
    {
        return $this->plantIn || $this->stock || $this->ships;
    }

    /** For links that should keep the visitor's choices. */
    public function query(): array
    {
        return array_filter([
            'plant_in' => $this->plantIn?->slug,
            'stock' => $this->stock?->value,
            'ships' => $this->ships ? 1 : null,
        ]);
    }

    /**
     * Drops offerings the visitor can't use. A nursery that doesn't say whether
     * it sells outside its state stays in; the page tells the visitor to ask.
     *
     * @param  Collection<int, Offering>  $offerings  with nursery.alsoServes loaded
     * @return Collection<int, Offering>
     */
    public function apply(Collection $offerings): Collection
    {
        return $offerings->filter(fn (Offering $o) => (! $this->stock || $o->stock_type === $this->stock)
            && (! $this->plantIn || $o->nursery->sellsFor($this->plantIn->code) !== false)
            && (! $this->ships || $o->nursery->ships === true)
        )->values();
    }
}
