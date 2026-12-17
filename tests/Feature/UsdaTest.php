<?php

use App\Models\Species;
use App\Support\CsvFile;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

const USDA_API = 'https://plantsservices.sc.egov.usda.gov/api/';

beforeEach(function () {
    Http::preventStrayRequests();
    Sleep::fake();
    $this->dir = sys_get_temp_dir().'/sn-usda-'.uniqid();
    mkdir($this->dir);
    file_put_contents("$this->dir/species.csv", "scientific_name,common_name,usda_symbol,plant_type\nPinus taeda,loblolly pine,PITA,conifer\nMalus angustifolia,southern crabapple,MAAN,hardwood\nPopulus hybrids,hybrid poplar,,hardwood\n");
    file_put_contents("$this->dir/states.csv", "code,name\nAL,Alabama\nTX,Texas\n");
});

afterEach(function () {
    array_map('unlink', glob("$this->dir/*"));
    rmdir($this->dir);
});

function usdaProfile(int $id, string $name, array $native = [['Region' => 'L48', 'Status' => 'N']]): array
{
    return ['Id' => $id, 'AcceptedId' => $id, 'ScientificName' => $name, 'GrowthHabits' => ['Tree'], 'NativeStatuses' => array_merge($native, [['Region' => 'CAN', 'Status' => 'I']])];
}

it('writes native status, growth habit and states, and warns about a symbol for another plant', function () {
    Http::fake([
        'plantsservices.sc.egov.usda.gov/robots.txt' => Http::response('', 404),
        USDA_API.'PlantProfile?symbol=PITA' => Http::response(usdaProfile(15576, '<i>Pinus taeda</i> L.')),
        USDA_API.'PlantProfile?symbol=MAAN' => Http::response(usdaProfile(99, '<i>Machaerina angustifolia</i> (Gaudich.) T. Koyama', [['Region' => 'HI', 'Status' => 'N']])),
        USDA_API.'PlantProfile/getDownloadDistributionDocumentation' => fn (Request $r) => Http::response(
            "\u{FEFF}Distribution Data\nSymbol,Country,State,State FIP,County,County FIP\n"
            ."X,United States,Texas,48,,\nX,United States,Texas,48,Harris,201\nX,United States,Alabama,01,,\nX,Canada,Ontario,,,\n"),
    ]);

    $this->artisan('usda:fetch', ['--dir' => $this->dir])
        ->expectsOutputToContain('Wrote 2 plants')
        ->expectsOutputToContain('MAAN: species.csv says Malus angustifolia, USDA says Machaerina angustifolia (Gaudich.) T. Koyama.')
        ->assertSuccessful();

    $rows = collect(CsvFile::read("$this->dir/usda_plants.csv"))->keyBy('usda_symbol');
    expect($rows['PITA'])->toMatchArray(['usda_name' => 'Pinus taeda L.', 'native' => 'L48:N', 'growth_habits' => 'Tree', 'states' => 'AL TX'])
        ->and($rows['MAAN']['native'])->toBe('HI:N');
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['MasterId'] === 15576);
});

it('loads USDA data onto plant pages, with a where-it-grows list', function () {
    $this->artisan('import:directory')->assertSuccessful();
    $this->artisan('import:species')->assertSuccessful();
    Species::where('usda_symbol', 'PITA')->update(['usda_native' => 'L48:N HI:I', 'usda_growth' => 'Tree', 'usda_states' => 'AL TX']);

    $this->get('/plants/loblolly-pine')
        ->assertOk()
        ->assertSee('Loblolly pine is a tree, native to the lower 48 states; introduced (not native) in Hawaii.')
        ->assertSee('USDA PLANTS records it growing wild in 2 states:')
        ->assertSeeInOrder(['Alabama', 'Texas'])
        ->assertSee(route('states.show', 'texas'));
});

it('describes growth habits and mixed native status in plain words', function () {
    $plant = new Species(['usda_native' => 'L48:NI', 'usda_growth' => 'Forb/herb; Subshrub']);

    expect($plant->about())->toBe('a wildflower or subshrub, native to parts of the lower 48 states and introduced elsewhere there')
        ->and((new Species)->about())->toBeNull();
});

it('lists every public page in the sitemap', function () {
    $this->artisan('import:directory')->assertSuccessful();
    $this->artisan('import:species')->assertSuccessful();
    $this->artisan('import:offerings', ['--dir' => base_path('tests/fixtures/offerings')])->assertSuccessful();

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml')
        ->assertSee('<loc>'.route('plants.index').'</loc>', false)
        ->assertSee('<loc>'.route('states.show', 'texas').'</loc>', false)
        ->assertSee('<loc>'.route('plants.show', 'loblolly-pine').'</loc>', false)
        ->assertDontSee('/review/', false);
});
