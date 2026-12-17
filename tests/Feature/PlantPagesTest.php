<?php

use App\Models\Nursery;
use App\Models\Offering;

beforeEach(function () {
    $this->travelTo('2026-12-07 12:00:00');
    // The frozen Phase 2 plant lists, so pages don't change with each catalog:fetch.
    $this->artisan('import:directory')->assertSuccessful();
    $this->artisan('import:species')->assertSuccessful();
    $this->artisan('import:offerings', ['--dir' => base_path('tests/fixtures/offerings')])->assertSuccessful();
});

it('finds loblolly pine by common name', function () {
    $this->get('/search?q=loblolly+pine')
        ->assertOk()
        ->assertSee('1 plant matches')
        ->assertSee('Pinus taeda')
        ->assertSee('West Texas Nursery')
        ->assertSee('Virginia Department of Forestry Nurseries')
        ->assertSee('Pine, Loblolly Elite Open Pollinated (OP) 1-0 (Pinus taeda)')
        ->assertSee('$3.00 each')
        ->assertDontSee('Kansas Forest Service Tree Store');
});

it('finds loblolly pine by scientific name and by partial words', function (string $q) {
    $this->get('/search?q='.urlencode($q))->assertOk()->assertSee('Loblolly pine');
})->with(['Pinus taeda', 'pinus t', 'LOBLOLLY', 'old-field pine']);

it('shows both species for an ambiguous name, listed ones first', function () {
    $this->get('/search?q=red+cedar')
        ->assertOk()
        ->assertSeeInOrder(['Eastern redcedar', 'Kansas Forest Service Tree Store', 'Western redcedar', 'None of the plant lists we have include it yet']);
});

it('says how much of the directory has plant lists', function () {
    $this->get('/search?q=oak')
        ->assertOk()
        ->assertSee('Plant lists are in for 3 of 30 state nurseries so far')
        ->assertSee('(Kansas, Texas and Virginia)');
});

it('handles empty, short and unknown searches', function () {
    $this->get('/search')->assertOk()->assertDontSee('match');
    $this->get('/search?q=x')->assertOk()->assertSee('Type at least two letters');
    $this->get('/search?q=zzzz')->assertOk()->assertSee('No plants match');
});

it('escapes the search term', function () {
    $this->get('/search?q='.urlencode('<script>alert(1)</script>'))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('shows a plant page', function () {
    $this->get('/plants/bur-oak')
        ->assertOk()
        ->assertSee('Where to buy bur oak seedlings', false)
        ->assertSee('Quercus macrocarpa')
        ->assertSee('https://plants.usda.gov/plant-profile/QUMA2')
        ->assertSee('$21.00 for 100')
        ->assertSee('checked December 7, 2026')
        ->assertDontSee('marcrocarpa</', false); // catalog misspellings aren't listed as "also called"
});

it('lists a nursery plants on its page', function () {
    $this->get('/nurseries/kansas-forest-service-tree-store')
        ->assertOk()
        ->assertSee('Plants in the 2026-27 catalog')
        ->assertSee(route('plants.show', 'bur-oak'));
});

it('labels offerings from an older season', function () {
    Offering::query()->update(['season' => '2025-26']);

    $this->get('/plants/bur-oak')->assertOk()->assertSee('2025-26 catalog');
});

it('returns 404 for an unknown plant', function () {
    $this->get('/plants/nope')->assertNotFound();
});

it('lists every plant on a plant list A to Z, linked to its page', function () {
    $this->get('/plants')
        ->assertOk()
        ->assertSee('Plant lists are in for 3 of 30 state nurseries so far')
        ->assertSee(route('plants.show', 'bur-oak'))
        ->assertSee('Quercus macrocarpa')
        ->assertSeeInOrder(['id="letter-B"', 'Bur oak', 'id="letter-E"', 'Eastern redcedar'], false)
        ->assertDontSee('Western redcedar'); // on no plant list
});

it('counts the nurseries that sell each plant', function () {
    $this->get('/plants?type=conifer')
        ->assertOk()
        ->assertSee('All plants: Conifers')
        ->assertSeeInOrder(['aria-current="page"', 'Conifers (16)'], false)
        ->assertSeeInOrder(['Loblolly pine', 'Pinus taeda', '2 nurseries'])
        ->assertDontSee('Bur oak');
});

it('ignores an unknown plant type', function () {
    $this->get('/plants?type=nope')->assertOk()->assertSee('Bur oak');
});

it('links every page to the plant list and the tree icon', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee(route('plants.index'))
        ->assertSee('href="/favicon.svg"', false);
    expect(file_exists(public_path('favicon.svg')) && filesize(public_path('favicon.ico')) > 0)->toBeTrue();
});

it('hides nurseries that do not sell for the state you plant in', function () {
    $this->get('/plants/eastern-redcedar?plant_in=virginia')
        ->assertOk()
        ->assertDontSee('Kansas Forest Service Tree Store') // ships to 12 states, not Virginia
        ->assertSee('hidden by these filters')
        ->assertSee('<option value="virginia" selected', false);

    $this->get('/plants/eastern-redcedar?plant_in=nebraska')->assertOk()->assertSee('Kansas Forest Service Tree Store');
});

it('keeps a nursery that does not say, and tells the visitor to ask', function () {
    Nursery::where('slug', 'texas-west-texas-nursery')->update(['sells_out_of_state' => null]);

    $this->get('/plants/loblolly-pine?plant_in=ohio')
        ->assertOk()
        ->assertSee('West Texas Nursery')
        ->assertSee("doesn't say whether it sells for planting in Ohio", false);
});

it('filters by stock type and shipping, on search results too', function () {
    $this->get('/plants/loblolly-pine?stock=seed')
        ->assertOk()
        ->assertSee('No nursery on our lists matches these filters');

    Nursery::where('slug', 'texas-west-texas-nursery')->update(['ships' => false]);
    $this->get('/search?q=loblolly+pine&ships=1')
        ->assertOk()
        ->assertDontSee('West Texas Nursery')
        ->assertSee('Virginia Department of Forestry Nurseries')
        ->assertSee(route('plants.show', ['loblolly-pine', 'ships' => 1]), false);
});

it('ignores unknown filter values', function () {
    $this->get('/plants/loblolly-pine?plant_in=atlantis&stock=tree')->assertOk()->assertSee('West Texas Nursery');
});
