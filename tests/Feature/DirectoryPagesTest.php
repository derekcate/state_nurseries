<?php

beforeEach(function () {
    $this->artisan('import:directory')->assertSuccessful();
});

it('lists all 50 states on the home page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('30 states run a nursery')
        ->assertSee('Wyoming')
        ->assertSee(route('states.show', 'north-carolina'));
});

it('shows a map with a tile for every state, colored by status', function () {
    $html = $this->get('/')->assertOk()->assertSee('aria-label="Map of states"', false)->getContent();

    preg_match('/<nav aria-label="Map of states".*?<\/nav>/s', $html, $map);
    expect(substr_count($map[0], 'aria-label="') - 1)->toBe(50)
        ->and($map[0])->toContain('aria-label="Minnesota: State nursery"')
        ->and($map[0])->toContain('aria-label="Delaware: State-linked option"')
        ->and($map[0])->toContain('aria-label="Alabama: No state nursery"')
        ->and($map[0])->toContain('aria-label="Vermont: Conservation district sales"')
        ->and($map[0])->toContain('aria-label="Nebraska: State-linked option"');
    $this->get('/')->assertSee('In 11 of those 14, local conservation districts hold tree sales.')->assertSee('District tree sales');
});

it('shows conservation district sales on a state page', function () {
    $this->get('/states/nebraska')
        ->assertOk()
        ->assertSee('Conservation district sales')
        ->assertSee('bundles of 25')
        ->assertSee('https://www.nrdnet.org/tree-program')
        ->assertSee("their plants aren't in our plant search", false);

    $this->get('/states/alabama')->assertOk()->assertDontSee('Conservation district sales');
});

it('shows the nursery on a state page', function () {
    $this->get('/states/minnesota')
        ->assertOk()
        ->assertSee('State Forest Nursery (Badoura)')
        ->assertSee('In-state buyers only')
        ->assertSee('Minimum order: 300 seedlings')
        ->assertSee('https://webapps.dnr.state.mn.us/nursery');
});

it('shows the note and the serving nursery for a state-linked state', function () {
    $this->get('/states/delaware')
        ->assertOk()
        ->assertSee('Delaware has no nursery of its own')
        ->assertSee('Nurseries in other states that serve Delaware')
        ->assertSee('John S. Ayton State Tree Nursery');
});

it('shows the note for a state with no nursery', function () {
    $this->get('/states/connecticut')
        ->assertOk()
        ->assertSee('No state nursery')
        ->assertSee('closed in 2005')
        ->assertDontSee('Nurseries in');
});

it('shows nursery details', function () {
    $this->get('/nurseries/new-york-saratoga-tree-nursery')
        ->assertOk()
        ->assertSee('Order by form or phone')
        ->assertSee('How to order')
        ->assertSee('tel:5185871120', false)
        ->assertSee('Last verified December 17, 2026')
        ->assertSee('Sells to CT, MA, NJ, NY, PA, VT');
});

it('lists the other states a nursery serves', function () {
    $this->get('/nurseries/maryland-ayton-state-tree-nursery')
        ->assertOk()
        ->assertSee('Also serves')
        ->assertSee(route('states.show', 'delaware'));
});

it('returns 404 for unknown pages', function () {
    $this->get('/states/atlantis')->assertNotFound();
    $this->get('/nurseries/nope')->assertNotFound();
});
