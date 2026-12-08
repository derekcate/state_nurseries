<?php

namespace App\Catalog;

use App\Enums\SourceType;

/**
 * Reads one nursery's store. Subclasses usually extend a platform reader
 * (Shopify, WooCommerce) and only decide how a product becomes rows.
 */
abstract class Source
{
    public function __construct(protected PoliteClient $http) {}

    abstract public function type(): SourceType;

    /** @return list<CatalogRow> plants only: leave out supplies, gift cards, mixes, packs */
    abstract public function rows(): array;
}
