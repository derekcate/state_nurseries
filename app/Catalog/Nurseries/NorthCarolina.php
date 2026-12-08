<?php

namespace App\Catalog\Nurseries;

use App\Catalog\CatalogRow;
use App\Catalog\Source;
use App\Catalog\Text;
use App\Enums\PriceUnit;
use App\Enums\SourceType;
use App\Enums\StockType;
use Dom\HTMLDocument;

/**
 * N.C. Forest Service nurseries (a Turbify store; buynctrees.com redirects
 * here). Starting from the home page, it visits the category pages, then each
 * item they list. An item page says "Price listed is for 334 seedlings." and
 * gives the Latin name in brackets. Names ending "- Sold Out" or "- Not
 * Available" are recorded as out of stock, with that ending removed.
 */
class NorthCarolina extends Source
{
    private const BASE = 'https://store.turbify.net/nc-forestry/';

    /** Store pages that aren't categories or items. */
    private const SKIP = ['index.html', 'ind.html', 'info.html', 'privacypolicy.html'];

    private const MAX_PAGES = 250;

    public function type(): SourceType
    {
        return SourceType::Html;
    }

    public function rows(): array
    {
        $queue = $this->links($this->page('index.html'));
        $seen = array_fill_keys($queue, true);
        $rows = [];
        $visited = 0;
        while ($queue && $visited++ < self::MAX_PAGES) {
            $href = array_shift($queue);
            $page = $this->page($href);
            // Item pages have an order form for that item, even when it's out of stock.
            if ($page->querySelector('form[action*="wg-order?nc-forestry+"]')) {
                $rows[] = $this->itemRow($page, self::BASE.$href);

                continue;
            }
            foreach ($this->links($page) as $link) {
                if (! isset($seen[$link])) {
                    $seen[$link] = true;
                    $queue[] = $link;
                }
            }
        }

        return $this->distinct(array_values(array_filter($rows)));
    }

    /**
     * The store keeps several items with the same name: exact copies, or the
     * same plant in another pack size (which is its own listing). Keep one of
     * each copy (the one in stock, if any); if two still clash, add the
     * store's item code so every row is distinct.
     *
     * @param  list<CatalogRow>  $rows
     * @return list<CatalogRow>
     */
    private function distinct(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[$row->key()][] = $row;
        }

        $out = [];
        foreach ($groups as $group) {
            usort($group, fn ($a, $b) => ($a->inStock === false) <=> ($b->inStock === false));
            $copies = [];
            foreach ($group as $row) {
                $copies[$row->price] ??= $row;
            }
            foreach ($copies as $row) {
                $out[] = count($copies) === 1 ? $row : $row->withSizeOrAge(trim(($row->sizeOrAge ?? '').' (item '.basename($row->sourceUrl, '.html').')'));
            }
        }

        return $out;
    }

    private function page(string $href): HTMLDocument
    {
        return $this->http->html(self::BASE.$href, charset: 'windows-1252');
    }

    /** @return list<string> links to other pages of this store */
    private function links(HTMLDocument $page): array
    {
        $links = [];
        foreach ($page->querySelectorAll('a[href]') as $a) {
            $href = $a->getAttribute('href');
            if (preg_match('/^[a-z0-9\-]+\.html$/i', $href) && ! in_array($href, self::SKIP, true)) {
                $links[] = $href;
            }
        }

        return array_values(array_unique($links));
    }

    private function itemRow(HTMLDocument $page, string $url): ?CatalogRow
    {
        $text = Text::plain($page->body?->innerHTML);
        $name = Text::plain($page->querySelector('title')?->textContent);
        if ($name === '' || preg_match('/sampler|\bmix\b|gift/i', $name)) {
            return null;
        }

        $unavailable = preg_match('/\s*-+\s*(Sold Out|Not Available)\s*$/i', $name)
            || str_contains($text, 'currently out of stock');
        $name = trim(preg_replace('/\s*-+\s*(Sold Out|Not Available)\s*$/i', '', $name), ' -');

        preg_match('/Item#\s*\S+\s*\$([\d,]+\.\d{2})/', $text, $price);
        preg_match('/Price (?:listed )?is for ([\d,]+) (?:seedlings|plants|plugs|trees)/i', $text, $per)
            || preg_match('/Qty\.? of ([\d,]+)/i', $name, $per);
        preg_match('/\(\s*([A-Z][a-z]+ (?:x )?[a-z][a-z\-]{2,}(?: (?:var|ssp|subsp)\. [a-z]+)?)\s*\)/', $text, $latin);

        return new CatalogRow(
            rawName: $name,
            stockType: match (true) {
                (bool) preg_match('/\bplug/i', $name) => StockType::Plug,
                (bool) preg_match('/container/i', $name.' '.$this->breadcrumb($text)) => StockType::Container,
                default => StockType::Bareroot,
            },
            scientificName: $latin[1] ?? null,
            bundleSize: isset($per[1]) ? (int) str_replace(',', '', $per[1]) : null,
            price: isset($price[1]) ? Text::money(str_replace(',', '', $price[1])) : null,
            priceUnit: isset($per[1]) ? PriceUnit::Bundle : null,
            inStock: $unavailable ? false : null,
            sourceUrl: $url,
        );
    }

    /** "Home > Conifers > Containerized Seedlings > Loblolly ..." */
    private function breadcrumb(string $text): string
    {
        return preg_match('/Home >(.*?)Item#/', $text, $m) ? $m[1] : '';
    }
}
