<?php

use App\Catalog\FetchException;
use App\Catalog\Nurseries\Idaho;
use App\Catalog\Nurseries\Maryland;
use App\Catalog\Nurseries\Missouri;
use App\Catalog\Nurseries\Montana;
use App\Catalog\Nurseries\NorthCarolina;
use App\Catalog\Nurseries\WestTexas;
use App\Catalog\PoliteClient;
use App\Catalog\Text;
use App\Enums\PriceUnit;
use App\Models\Offering;
use App\Models\Species;
use App\Support\CsvFile;
use App\Support\SpeciesMatcher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->travelTo('2026-12-07 12:00:00');
    $this->artisan('import:species')->assertSuccessful();
    $this->dir = sys_get_temp_dir().'/sn-fetch-'.uniqid();
    Http::preventStrayRequests();
    Sleep::fake();
});

const KS = 'https://kansas-forest-service-3749.myshopify.com';

function shopifyProduct(string $title, string $body, bool $available = true, string $type = 'Tree'): array
{
    return [
        'title' => $title, 'handle' => str($title)->slug()->value(), 'product_type' => $type, 'body_html' => $body,
        'variants' => [['title' => 'Default Title', 'price' => '41.00', 'available' => $available]],
    ];
}

function fetchKansas(array $products, array $options = []): object
{
    Http::fake([
        KS.'/robots.txt' => Http::response("User-agent: *\nDisallow: /cart\n"),
        KS.'/products.json*' => Http::response(['products' => $products]),
    ]);

    return test()->artisan('catalog:fetch', ['nursery' => ['kansas-forest-service-tree-store'], '--dir' => test()->dir] + $options);
}

function kansasCsv(): array
{
    return CsvFile::read(test()->dir.'/2026-27/kansas-forest-service-tree-store.csv');
}

it('reads a store and writes its plant list', function () {
    fetchKansas([
        shopifyProduct('Bur Oak', '<p>25 plants per unit Bur oak, Quercus macrocarpa, or mossycup oak</p>'),
        shopifyProduct('Plum Thicket Bundle', '<p>A bundle</p>'),
        shopifyProduct('Mystery Shrub', '<p>25 plants per unit</p>', available: false),
    ])->expectsOutputToContain('Wrote 2 rows')
        ->expectsOutputToContain('Mystery Shrub (no match)')
        ->assertSuccessful();

    $rows = kansasCsv();
    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray([
            'raw_name' => 'Bur Oak', 'scientific_name' => 'Quercus macrocarpa', 'stock_type' => 'bareroot',
            'bundle_size' => '25', 'price' => '41.00', 'price_unit' => 'bundle', 'in_stock' => '1',
            'source_url' => KS.'/products/bur-oak', 'checked_on' => '2026-12-07',
        ])
        ->and($rows[1]['in_stock'])->toBe('0');

    Http::assertSent(fn (Request $r) => $r->hasHeader('User-Agent', config('catalog.user_agent')));
    Sleep::assertSleptTimes(1); // robots.txt, then a pause, then products.json
});

it('records availability as unknown when the whole store is unavailable', function () {
    fetchKansas([shopifyProduct('Bur Oak', '<p>Quercus macrocarpa, or</p>', available: false)])
        ->expectsOutputToContain('sale is probably not open yet')
        ->assertSuccessful();

    expect(kansasCsv()[0]['in_stock'])->toBeNull();
});

it('stays out when robots.txt disallows the store', function () {
    Http::fake([KS.'/robots.txt' => Http::response("User-agent: *\nDisallow: /\n")]);

    $this->artisan('catalog:fetch', ['nursery' => ['kansas-forest-service-tree-store'], '--dir' => $this->dir])
        ->expectsOutputToContain("robots.txt doesn't allow reading /products.json")
        ->assertFailed();

    Http::assertSentCount(1);
    expect(is_file($this->dir.'/2026-27/kansas-forest-service-tree-store.csv'))->toBeFalse();
});

it('stays out when robots.txt can\'t be read', function () {
    Http::fake([KS.'/robots.txt' => Http::response('down', 503)]);

    $this->artisan('catalog:fetch', ['nursery' => ['kansas-forest-service-tree-store'], '--dir' => $this->dir])->assertFailed();

    Http::assertSentCount(1);
});

it('skips a nursery checked in the last 30 days unless forced', function () {
    fetchKansas([shopifyProduct('Bur Oak', '<p>Quercus macrocarpa, or</p>')])->assertSuccessful();
    $this->travelTo('2027-01-05 12:00:00');

    $this->artisan('catalog:fetch', ['nursery' => ['kansas-forest-service-tree-store'], '--dir' => $this->dir])
        ->expectsOutputToContain('Checked on 2026-12-07; next check from 2027-01-06. Skipped')
        ->assertSuccessful();
    Http::assertSentCount(2);

    $this->artisan('catalog:fetch', ['nursery' => ['kansas-forest-service-tree-store'], '--dir' => $this->dir, '--force' => true])
        ->assertSuccessful();
    expect(kansasCsv()[0]['checked_on'])->toBe('2027-01-05');
});

it('keeps the old file when the store lists nothing', function () {
    Http::fake([
        KS.'/robots.txt' => Http::response(''),
        KS.'/products.json*' => Http::sequence()
            ->push(['products' => [shopifyProduct('Bur Oak', '<p>Quercus macrocarpa, or</p>')]])
            ->push(['products' => []]),
    ]);
    $args = ['nursery' => ['kansas-forest-service-tree-store'], '--dir' => $this->dir, '--force' => true];

    $this->artisan('catalog:fetch', $args)->assertSuccessful();
    $this->artisan('catalog:fetch', $args)->expectsOutputToContain('lists no plants right now')->assertSuccessful();

    expect(kansasCsv())->toHaveCount(1);
});

it('reads Montana options as sizes, bundles and seed sources', function () {
    Http::fake(['*' => Http::response(['products' => [[
        'title' => 'Bebb Willow', 'handle' => 'bebb-willow', 'product_type' => 'Shrub',
        'body_html' => '<style>a { color: red }</style><p>*ORDERING QUANTITIES* ----------- Salix bebbiana</p>',
        'variants' => [
            ['title' => '10ci, QTY 24, Montana', 'price' => '51.60', 'available' => true],
            ['title' => '175ci, QTY 9, Montana', 'price' => '139.50', 'available' => false],
        ],
    ]]])]);

    $rows = (new Montana(new PoliteClient))->rows();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->scientificName)->toBe('Salix bebbiana')
        ->and($rows[0]->sizeOrAge)->toBe('10 cu in, source: Montana')
        ->and($rows[0]->bundleSize)->toBe(24)
        ->and($rows[1]->bundleSize)->toBe(9);
});

it('reads West Texas quantities from the product pages', function () {
    $base = 'https://westtexasnursery.com';
    Http::fake([
        $base.'/robots.txt' => Http::response(''),
        $base.'/products.json*' => Http::response(['products' => [
            shopifyProduct('Catalpa - Container', '<p>Catalpa speciosa, or</p>'),
            shopifyProduct('Live Oak - D40', '<p>Quercus virginiana, or</p>'),
        ]]),
        $base.'/products/catalpa-container' => Http::response('<p class="product__text">(for 25 seedlings)</p>'),
        $base.'/products/live-oak-d40' => Http::response('<p>No quantity here</p>'),
    ]);

    $rows = collect((new WestTexas(new PoliteClient))->rows())->keyBy('rawName');

    expect($rows['Catalpa - Container']->bundleSize)->toBe(25)
        ->and($rows['Catalpa - Container']->priceUnit)->toBe(PriceUnit::Bundle)
        ->and($rows['Live Oak - D40']->bundleSize)->toBeNull()
        ->and($rows['Live Oak - D40']->priceUnit)->toBeNull()
        ->and($rows['Live Oak - D40']->sizeOrAge)->toBe('D40');
});

it('reads Idaho sizes, multiples, Latin names and sold-out items', function () {
    $base = 'https://marketplace.uidaho.edu';
    $item = fn (string $id, string $name, string $latin, int $multiple, string $price, bool $soldOut = false) => "<li class=\"media product-list\">
        <div class=\"col-md-4 product-detail-description\"><a href=\"/C20272_ustores/web/product_detail.jsp?PRODUCTID=$id\" class=\"categoryDetailedLayoutProductLink\">$name</a>
        ".($soldOut ? '<p>Sorry, this product is currently sold out.</p>' : '')."<p>Common name<br>$latin<br><span style=\"font-weight:700\">MUST BE ORDERED IN MULTIPLES OF $multiple </span></p></div>
        <p class=\"form-control-static\">\$$price</p></li>";
    Http::fake([
        $base.'/robots.txt' => Http::response("User-agent: *\nDisallow: /cgi-bin/\n"),
        $base.'/C20272_ustores/web/store_cat.jsp*' => Http::response('<ul>'
            .$item('1', 'Fir, Grand (8 cui Conifer)', '<i>Abies grandis</i>', 10, '3.05')
            .$item('2', 'Alder, Thinleaf (20 cui Shrub)', '<span style="font-style:italic">Alnus incana var. tenuifolia</span>', 5, '3.89', soldOut: true)
            .$item('3', 'Sumac, Smooth (20 cui Shrub)', '<i>Abies concolor</i>', 10, '3.89')
            .'</ul>'),
    ]);

    $rows = collect((new Idaho(new PoliteClient))->rows())->keyBy('rawName');

    $fir = $rows['Fir, Grand (8 cui Conifer)'];
    expect([$fir->sizeOrAge, $fir->bundleSize, $fir->price, $fir->scientificName, $fir->inStock])->toBe(['8 cu in', 10, '3.05', 'Abies grandis', true])
        ->and($fir->sourceUrl)->toBe($base.'/C20272_ustores/web/product_detail.jsp?PRODUCTID=1')
        ->and($rows['Alder, Thinleaf (20 cui Shrub)']->scientificName)->toBe('Alnus incana var. tenuifolia')
        ->and($rows['Alder, Thinleaf (20 cui Shrub)']->inStock)->toBeFalse()
        ->and($rows['Sumac, Smooth (20 cui Shrub)']->scientificName)->toBe('Rhus glabra');
});

/**
 * A Maryland category page, made up from Derek's notes on the layout (not
 * copied from the site): a table with a plant in every other column, the
 * name and price in one row and the description two rows down.
 *
 * @param  list<array{string, string, string, string, string}>  $plants  name, price, Latin, size, bundle sentence
 */
function marylandPage(array $plants, bool $withRule = true): string
{
    $top = $bottom = [];
    foreach ($plants as $i => [$name, $price, $latin, $size, $bundle]) {
        $top[] = "<td><span itemprop='name'>\n$name\n</span><div class=\"product_productprice\"><b><font>Our Price:</font> \$$price </b></div></td>";
        $rule = $withRule || $i > 0 ? '<hr id="horizontalrule" />' : '';
        $bottom[] = "<td><font>$rule<p><em>$latin</em> | $size</p><p>About the plant. <em>Maryland native</em></p><p><em><span>$bundle</span></em></p></font></td>";
    }
    $row = fn (array $cells) => '<tr>'.implode('<td></td>', $cells).'</tr>';

    return '<table>'.$row(array_fill(0, count($plants), '<td><img></td>')).$row($top).'<tr><td></td></tr>'.$row($bottom).'</table>';
}

function fakeMaryland(array $pages): void
{
    $base = 'https://nursery.dnr.maryland.gov';
    Http::fake([
        $base.'/robots.txt' => Http::response("User-agent: *\nDisallow: /checkout/\nCrawl-delay: 2\n"),
        $base.'/category-s/1817.htm' => Http::response($pages[0]),
        $base.'/category-s/1819.htm' => Http::response($pages[1]),
        $base.'/category-s/1829.htm' => Http::response($pages[2]),
    ]);
}

it('reads Maryland plants spread over table rows, keeping a plant on two pages once', function () {
    $conifers = 'Conifer seedlings are sold in bundles of 50 per species so please place your order accordingly.';
    $hardwoods = 'Seedlings are sold in bundles of 25 per species.';
    $plum = ['Chickasaw Plum', '1.10', 'Prunus angustifolia', '1-year seedlings, 12–18"', $hardwoods];
    fakeMaryland([
        // The first description has no line before it, as on two of the real ones.
        marylandPage([
            ['Loblolly Pine (1st Generation)', '1.25', 'Pinus taeda', '1-year seedlings, 6–8"', $conifers],
            ['White Pine', '0.90', 'Pinus strobus', '2-year seedlings', $conifers],
        ], withRule: false),
        marylandPage([$plum, ['White Oak', '1.50', 'Quercus alba', '1-year seedlings', $hardwoods]]),
        marylandPage([['Beach Plum', '1.10', 'Prunus maritima', '1-year seedlings', $hardwoods], $plum]),
    ]);

    $rows = collect((new Maryland(new PoliteClient))->rows())->keyBy('rawName');

    expect($rows->keys()->all())->toBe(['Loblolly Pine (1st Generation)', 'White Pine', 'Chickasaw Plum', 'White Oak', 'Beach Plum']);
    $pine = $rows['Loblolly Pine (1st Generation)'];
    expect([$pine->scientificName, $pine->sizeOrAge, $pine->bundleSize, $pine->price, $pine->priceUnit])
        ->toBe(['Pinus taeda', '1-year seedlings, 6–8"', 50, '1.25', PriceUnit::Each])
        ->and($rows['White Pine']->price)->toBe('0.90')
        ->and($rows['White Oak']->bundleSize)->toBe(25)
        ->and($rows['Chickasaw Plum']->sourceUrl)->toBe('https://nursery.dnr.maryland.gov/category-s/1819.htm');
});

it('stops reading Maryland when a page\'s names, prices and descriptions don\'t line up', function () {
    $page = marylandPage([['White Oak', '1.50', 'Quercus alba', '1-year seedlings', 'Sold in bundles of 25.']]);
    fakeMaryland([str_replace('<em>Quercus alba</em> |', '<em>Quercus alba</em>', $page), $page, $page]);

    (new Maryland(new PoliteClient))->rows();
})->throws(FetchException::class, 'found 1 names, 1 prices and 0 descriptions');

it('stops reading Maryland when a plant on two pages has two prices', function () {
    $oak = fn (string $price) => marylandPage([['White Oak', $price, 'Quercus alba', '1-year seedlings', 'Sold in bundles of 25.']]);
    fakeMaryland([$oak('1.50'), $oak('1.75'), $oak('1.50')]);

    (new Maryland(new PoliteClient))->rows();
})->throws(FetchException::class, 'White Oak is listed twice with different prices');

/**
 * Missouri's store, made up from Derek's model of the layout (not copied from
 * the site): list pages of div.thumbnail products, each with an "Order here"
 * form whose page has the price table (10, 25-75, 100+).
 *
 * @param  array<string, string>  $pages  list page query ('' or '?page=2') => products HTML
 * @param  array<string, list<array{string, string}>>  $tiers  order path => [qty, price] rows
 */
function fakeMissouri(array $pages, array $tiers): void
{
    Http::fake(function (Request $request) use ($pages, $tiers) {
        $url = $request->url();
        if ($url === 'https://mdc12.mdc.mo.gov/robots.txt') {
            return Http::response('Not found', 404);   // no robots.txt: everything allowed
        }
        foreach ($pages as $query => $products) {
            if ($url === 'https://mdc12.mdc.mo.gov/Applications/TreeSeedling/'.$query) {
                return Http::response("<html><div>$products</div></html>");
            }
        }
        foreach ($tiers as $path => $rows) {
            if ($url === 'https://mdc12.mdc.mo.gov'.$path) {
                $trs = implode('', array_map(fn ($r) => "<tr><td>$r[0]</td><td>\$$r[1]</td></tr>", $rows));

                return Http::response("<table class=\"pricingTable text-center\"><tbody><tr><th>qty</th><th>Price</th></tr>$trs</tbody></table>");
            }
        }

        return Http::response('Not found', 404);
    });
}

function missouriProduct(string $name, string $latin, string $orderPath, bool $soldOut = false): string
{
    $caption = $soldOut ? '<figcaption class="wp-caption-text">SOLD OUT – PLACE ORDER FOR POSSIBLE REALLOCATION.</figcaption>' : '';

    return "<div class=\"thumbnail\"><figure class=\"wp-caption\"><a href=\"#PlantPopOut\"><img src=\"p.jpg\"></a>$caption</figure>
        <div class=\"caption\"><h4>$name</h4><h5><i>$latin</i></h5><div class=\"ellipsis\">About the plant...</div>
        <form action=\"$orderPath\"><input type=\"submit\" value=\"Order here\"></form></div></div>";
}

it('reads Missouri plants from the list pages and price tiers from each order page', function () {
    $tiers = [['10', '2.50'], ['25-75', '1.50'], ['100+', '1.25']];
    fakeMissouri([
        '' => missouriProduct('White Oak', 'Quercus alba', '/Order/1').missouriProduct('Witchhazel', 'Hamamelis vernalis', '/Order/2', soldOut: true),
        '?page=2' => missouriProduct('Mixed Hickory (2-0)', 'Carya spp', '/Order/3'),
        '?page=3' => '', '?page=4' => '', '?page=5' => '',
    ], ['/Order/1' => $tiers, '/Order/2' => $tiers, '/Order/3' => $tiers]);

    $rows = collect((new Missouri(new PoliteClient))->rows());

    expect($rows)->toHaveCount(6);
    $oak = $rows->where('rawName', 'White Oak')->keyBy('sizeOrAge');
    expect($oak->pluck('sizeOrAge')->values()->all())->toBe(['10', '25 to 75', '100 or more'])
        ->and($oak->map(fn ($r) => [$r->bundleSize, $r->price])->all())->toBe(['10' => [10, '2.50'], '25 to 75' => [25, '1.50'], '100 or more' => [25, '1.25']])
        ->and($oak['10']->scientificName)->toBe('Quercus alba')
        ->and($oak['10']->priceUnit)->toBe(PriceUnit::Each)
        ->and($oak['10']->inStock)->toBeTrue()
        ->and($oak['10']->sourceUrl)->toBe('https://mdc12.mdc.mo.gov/Order/1')
        ->and($rows->where('rawName', 'Witchhazel')->pluck('inStock')->unique()->all())->toBe([false]);
    // Mixes are skipped before their order page is fetched.
    Http::assertNotSent(fn (Request $r) => $r->url() === 'https://mdc12.mdc.mo.gov/Order/3');
});

it('stops reading Missouri when the list pages show no plants', function () {
    fakeMissouri(['' => '<p>Ordering opens in the fall.</p>', '?page=2' => '', '?page=3' => '', '?page=4' => '', '?page=5' => ''], []);

    (new Missouri(new PoliteClient))->rows();
})->throws(FetchException::class, 'Found no products');

it('walks the North Carolina store from category pages to items', function () {
    $base = 'https://store.turbify.net/nc-forestry/';
    $item = fn (string $code, string $name, string $price, string $body) => "<html><head><title>$name</title></head><body>Home &gt; Hardwoods &gt; $name
        <form action=\"https://order.store.turbify.net/nc-forestry/cgi-bin/wg-order?nc-forestry+$code\">Item# 1 \$$price $body</form></body></html>";
    Http::fake([
        'https://store.turbify.net/robots.txt' => Http::response("User-agent: *\nDisallow: /cgi-bin/\n"),
        $base.'index.html' => Http::response('<a href="hardwoods.html">Hardwoods</a><a href="info.html">Info</a>'),
        $base.'hardwoods.html' => Http::response('<a href="whoak.html">White Oak</a><a href="whoak2.html">White Oak</a><a href="pioak.html">Pin Oak</a>'),
        $base.'whoak.html' => Http::response($item('whoak', 'White Oak, Coastal', '25.00', 'Price is for 10 seedlings. White oak ( Quercus alba )')),
        $base.'whoak2.html' => Http::response($item('whoak2', 'White Oak, Coastal', '60.00', 'Price listed is for 100 seedlings. ( Quercus alba )')),
        $base.'pioak.html' => Http::response($item('pioak', 'Pin Oak - Sold Out', '25.00', 'This item is currently out of stock!')),
    ]);

    $rows = collect((new NorthCarolina(new PoliteClient))->rows())->keyBy(fn ($r) => $r->rawName.'|'.$r->bundleSize);

    expect($rows->keys()->sort()->values()->all())->toBe(['Pin Oak|', 'White Oak, Coastal|10', 'White Oak, Coastal|100'])
        ->and($rows['Pin Oak|']->inStock)->toBeFalse()
        ->and($rows['White Oak, Coastal|100']->price)->toBe('60.00')
        ->and($rows['White Oak, Coastal|10']->scientificName)->toBe('Quercus alba')
        ->and($rows['White Oak, Coastal|10']->sizeOrAge)->toBeNull();
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'info.html'));
});

it('holds a row whose Latin name disagrees with its common name', function () {
    $matcher = new SpeciesMatcher;

    expect($matcher->match('Bur Oak', 'Quercus fictitia')['reason'])->toBe('Latin name disagrees')
        // A known Latin name for a different species than the name says (Oklahoma's error).
        ->and($matcher->match('Oak, Chinkapin hardwood containers', 'Quercus lyrata')['reason'])->toBe('Latin name disagrees')
        ->and($matcher->match('Oak, Overcup', 'Quercus lyrata')['species_id'])->not->toBeNull()
        ->and($matcher->match('Elderberry', 'Sambucus nigra')['species_id'])->not->toBeNull()
        ->and($matcher->match('Fraser Fir Premium Family Plug + 2 Year - Qty of 10')['species_id'])->not->toBeNull();
});

it('labels prices per seedling sold in lots', function () {
    $offering = new Offering(['price' => '2.10', 'price_unit' => 'each', 'bundle_size' => 25]);

    expect($offering->priceLabel())->toBe('$2.10 each, in lots of 25');
});

it('keeps a third decimal in bulk prices', function () {
    expect(Text::money('0.078'))->toBe('0.078')
        ->and(Text::money('41'))->toBe('41.00')
        ->and(Text::money(2650, 2))->toBe('26.50')
        ->and((new Offering(['price' => '0.078', 'price_unit' => 'each']))->priceLabel())->toBe('$0.078 each')
        ->and((new Offering(['price' => '41.00', 'price_unit' => 'each']))->priceLabel())->toBe('$41.00 each');
});

it('lets a genus-level entry agree with any species of its genus', function () {
    $matcher = new SpeciesMatcher;
    $baccata = Species::where('scientific_name', 'Malus baccata')->value('id');

    // "Apple, Crab" alone means the generic crabapple; the Latin name narrows it.
    expect($matcher->match('Apple, Crab 1-0 (Malus baccata)', 'Malus baccata')['species_id'])->toBe($baccata)
        ->and($matcher->match('Crabapple Containerized')['species_id'])->not->toBe($baccata);
});
