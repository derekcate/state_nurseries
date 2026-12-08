<?php

use App\Models\SpeciesAlias;
use App\Models\UnmatchedName;
use App\Support\SpeciesName;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->travelTo('2026-12-07 12:00:00');
    $this->artisan('import:directory')->assertSuccessful();
    $this->artisan('import:species')->assertSuccessful();
});

/** Imports one West Texas plant list made of the given CSV rows. */
function importWestTexas(string $rows): void
{
    $dir = sys_get_temp_dir().'/sn-review-'.uniqid();
    mkdir("$dir/2026-27", 0777, true);
    file_put_contents("$dir/2026-27/texas-west-texas-nursery.csv",
        "raw_name,scientific_name,stock_type,size_or_age,bundle_size,price,price_unit,in_stock,source_url,checked_on\n".$rows);
    test()->artisan('import:offerings', ['--dir' => $dir])->assertSuccessful();
}

it('says when there is nothing to review', function () {
    importWestTexas("Live Oak,,container,,,,,,,\n");

    $this->get('/review/unmatched')->assertOk()->assertSee('Every catalog name matches a plant');
});

it('lists held names with the reason and an alias line for each suggestion', function () {
    importWestTexas(
        "Red Cedar 2-0,,bareroot,,,,,,https://westtexasnursery.com/products/red-cedar,\n"
        ."\"Fir, Konkolor (20 cui Conifer)\",Abies concolr,container,,,,,,,\n"
        ."\"Sumac, Smooth (20 cui Shrub)\",Abies fraseri,container,,,,,,,\n"
        ."\"Spruce, Mystery (20 cui Conifer)\",,container,,,,,,,\n");

    $this->get('/review/unmatched')
        ->assertOk()
        ->assertSee('4 names from 1 nursery')
        ->assertSee('West Texas Nursery')
        ->assertSee('href="https://westtexasnursery.com/products/red-cedar"', false)
        // Ambiguous: the full catalog name, for each of the plants it could be.
        ->assertSee('Ambiguous:')
        ->assertSee('Juniperus virginiana,Red Cedar 2-0,catalog')
        ->assertSee('Thuja plicata,Red Cedar 2-0,catalog')
        // No match with a Latin name: the Latin name (a misspelling) as the alias.
        ->assertSee('Abies concolor,Abies concolr,catalog')
        // The store's Latin name disagrees with the common name: explain both fixes.
        ->assertSee('Latin name disagrees:')
        ->assertSee('Rhus glabra,"Sumac, Smooth",catalog')
        // No match, no Latin name: suggest plants sharing a word.
        ->assertSee('Picea pungens,"Spruce, Mystery",catalog');
});

it('drops names from the list once they match', function () {
    importWestTexas("\"Spruce, Mystery (20 cui Conifer)\",,container,,,,,,,\n");
    $first = UnmatchedName::sole()->first_seen;

    // An alias added, but import:offerings not run yet.
    $spruce = SpeciesAlias::where('name_normalized', 'blue spruce')->sole()->species_id;
    SpeciesAlias::create(['species_id' => $spruce, 'name' => 'Spruce, Mystery', 'name_normalized' => SpeciesName::normalize('Spruce, Mystery'), 'kind' => 'catalog']);
    $this->get('/review/unmatched')->assertSee('Matches blue spruce now');

    $this->travel(1)->days();
    importWestTexas("\"Spruce, Mystery (20 cui Conifer)\",,container,,,,,,,\n\"Spruce, Unknown\",,container,,,,,,,\n");
    expect(UnmatchedName::pluck('raw_name')->all())->toBe(['Spruce, Unknown']);

    // A name still held keeps the date it was first seen.
    SpeciesAlias::where('name', 'Spruce, Mystery')->delete();
    importWestTexas("\"Spruce, Mystery (20 cui Conifer)\",,container,,,,,,,\n");
    expect(UnmatchedName::sole()->first_seen->toDateString())->not->toBe($first->toDateString());
});

it('does not exist on the live site', function () {
    $this->get('/review/unmatched')->assertOk();

    // Load the routes again as production would.
    $this->app['env'] = 'production';
    Route::setRoutes($routes = new RouteCollection);
    require base_path('routes/web.php');
    $routes->refreshNameLookups();
    app('url')->setRoutes($routes);

    $this->get('/review/unmatched')->assertNotFound();
    $this->get('/')->assertOk();
});
