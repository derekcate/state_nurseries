<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\Source;
use App\Catalog\Text;
use App\Enums\SourceType;
use App\Enums\StockType;

/**
 * Illinois DNR Mason State Tree Nursery. The online store sells native grass
 * and wildflower seed by the pound ("Price/Pound: $12.00"); grass comes in
 * 1/2-pound packets. The pollinator packet is a mix and is left out. Tree
 * seedlings aren't in the online store (the "Items For Sale" page answered
 * 404 in 2026-12).
 */
class Illinois extends Source
{
    private const LIST = 'https://dnr2.illinois.gov/masonstatenursery/InventoryItem/List';

    private const CATEGORIES = [
        'Native Wildflower Seed Packets (Single Species)',
        'Native Grass Seed Packets',
    ];

    public function type(): SourceType
    {
        return SourceType::Html;
    }

    public function rows(): array
    {
        $rows = [];
        foreach (self::CATEGORIES as $category) {
            $page = $this->http->html(self::LIST, ['category' => $category]);
            foreach ($page->querySelectorAll('div.thumbnail') as $card) {
                $link = $card->querySelector('h4 a');
                if (! $link) {
                    continue;
                }
                // "1/2 Pound Little Blue Stem Packet**" => "Little Blue Stem", size "1/2 pound packet"
                $label = trim(str_replace('*', '', Text::plain($link->textContent)));
                preg_match('#^([\d/]+ Pound)\s+#i', $label, $size);
                $name = trim(preg_replace(['#^[\d/]+ Pound\s+#i', '#\s+Packet$#i'], '', $label));
                $text = Text::plain($card->innerHTML);
                preg_match('/Price\/Pound:\s*\$([\d.]+)/', $text, $price);

                $rows[] = new CatalogRow(
                    rawName: $name,
                    stockType: StockType::Seed,
                    sizeOrAge: (isset($size[1]) ? strtolower($size[1]).' packet, ' : '').'price per pound',
                    price: isset($price[1]) ? Text::money($price[1]) : null,
                    inStock: ! str_contains($text, 'NO INVENTORY AVAILABLE'),
                    sourceUrl: 'https://dnr2.illinois.gov'.$link->getAttribute('href'),
                );
            }
        }

        return $rows;
    }
}
