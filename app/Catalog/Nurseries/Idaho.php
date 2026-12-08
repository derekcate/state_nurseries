<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\FetchException;
use App\Catalog\Source;
use App\Catalog\Text;
use App\Enums\PriceUnit;
use App\Enums\SourceType;
use App\Enums\StockType;

/**
 * University of Idaho Pitkin Forest Nursery (TouchNet marketplace). The
 * "All Seedlings" category lists every product on one page: "Apple, Common
 * Wild (20 cui Deciduous)", the Latin name in italics, "MUST BE ORDERED IN
 * MULTIPLES OF 5", price per seedling, and "sold out" when it is. All are
 * container seedlings ("20 cui" = 20 cubic inches).
 */
class Idaho extends Source
{
    /** Where the store's Latin name is wrong, keyed by product name before the "(". */
    private const LATIN = [
        'Sumac, Smooth' => 'Rhus glabra', // listed as Abies concolor
    ];

    /** The Latin name is in <i> on most products, an italic <span> on some. */
    private const ITALIC = '.product-detail-description :is(i, em, span[style*="italic"])';

    private const ALL_SEEDLINGS = 'https://marketplace.uidaho.edu/C20272_ustores/web/store_cat.jsp?STOREID=57&CATID=295';

    public function type(): SourceType
    {
        return SourceType::Html;
    }

    public function rows(): array
    {
        $page = $this->http->html(self::ALL_SEEDLINGS);
        $rows = [];
        foreach ($page->querySelectorAll('li.product-list') as $item) {
            $link = $item->querySelector('a.categoryDetailedLayoutProductLink');
            if (! $link) {
                continue;
            }
            $name = Text::plain($link->textContent);
            $text = Text::plain($item->innerHTML);
            preg_match('/\((\d+)\s*cui\b/i', $name, $size);
            preg_match('/MULTIPLES OF (\d+)/i', $text, $multiple);
            preg_match('/\$([\d,]+\.\d{2})/', Text::plain($item->querySelector('.form-control-static')?->textContent), $price);
            $latin = self::LATIN[trim(strtok($name, '('))]
                ?? Text::plain($item->querySelector(self::ITALIC)?->textContent);
            $soldOut = str_contains(strtolower($text), 'sold out')
                || $item->querySelector('button[data-product-abstract-id][disabled]') !== null;

            $rows[] = new CatalogRow(
                rawName: $name,
                stockType: StockType::Container,
                scientificName: $latin !== '' ? $latin : null,
                sizeOrAge: isset($size[1]) ? "$size[1] cu in" : null,
                bundleSize: isset($multiple[1]) ? (int) $multiple[1] : null,
                price: isset($price[1]) ? Text::money(str_replace(',', '', $price[1])) : null,
                priceUnit: PriceUnit::Each,
                inStock: ! $soldOut,
                sourceUrl: 'https://marketplace.uidaho.edu'.$link->getAttribute('href'),
            );
        }
        if (! $rows) {
            throw new FetchException('Found no products on the All Seedlings page. The store layout may have changed.');
        }

        return $rows;
    }
}
