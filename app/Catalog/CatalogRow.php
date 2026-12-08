<?php

namespace App\Catalog;

use App\Enums\PriceUnit;
use App\Enums\StockType;

/** One row of data/offerings/<season>/<nursery>.csv, as a reader found it. */
final readonly class CatalogRow
{
    public const COLUMNS = ['raw_name', 'scientific_name', 'stock_type', 'size_or_age', 'bundle_size', 'price', 'price_unit', 'in_stock', 'source_url', 'checked_on'];

    public function __construct(
        public string $rawName,
        public StockType $stockType,
        public ?string $scientificName = null,
        public ?string $sizeOrAge = null,
        public ?int $bundleSize = null,
        public ?string $price = null,          // "41.00"
        public ?PriceUnit $priceUnit = null,
        public ?bool $inStock = null,
        public ?string $sourceUrl = null,
    ) {}

    public function withInStock(?bool $inStock): self
    {
        return new self($this->rawName, $this->stockType, $this->scientificName, $this->sizeOrAge,
            $this->bundleSize, $this->price, $this->priceUnit, $inStock, $this->sourceUrl);
    }

    public function withSizeOrAge(?string $sizeOrAge): self
    {
        return new self($this->rawName, $this->stockType, $this->scientificName, $sizeOrAge,
            $this->bundleSize, $this->price, $this->priceUnit, $this->inStock, $this->sourceUrl);
    }

    /** The columns import:offerings treats as one listing. */
    public function key(): string
    {
        return implode('|', [$this->rawName, $this->stockType->value, $this->sizeOrAge ?? '', $this->bundleSize ?? '']);
    }

    /** @return list<string> */
    public function toCsv(string $checkedOn): array
    {
        return [
            $this->rawName,
            $this->scientificName ?? '',
            $this->stockType->value,
            $this->sizeOrAge ?? '',
            $this->bundleSize === null ? '' : (string) $this->bundleSize,
            $this->price ?? '',
            $this->priceUnit?->value ?? '',
            $this->inStock === null ? '' : ($this->inStock ? '1' : '0'),
            $this->sourceUrl ?? '',
            $checkedOn,
        ];
    }
}
