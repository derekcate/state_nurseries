<?php

use App\Models\ImportRun;
use App\Models\Offering;
use App\Models\Species;
use App\Models\SpeciesAlias;
use App\Models\UnmatchedName;
use App\Support\CsvFile;

/** Frozen Phase 2 plant lists (see tests/fixtures/offerings/README.md). */
function fixtureOfferingsDir(): string
{
    return base_path('tests/fixtures/offerings');
}

/** A temp copy of the fixture plant lists that a test can change. */
function tempOfferingsDir(): string
{
    $dir = sys_get_temp_dir().'/sn-offerings-'.uniqid();
    mkdir("$dir/2026-27", 0777, true);
    foreach (glob(fixtureOfferingsDir().'/2026-27/*.csv') as $file) {
        copy($file, "$dir/2026-27/".basename($file));
    }

    return $dir;
}

const OFFERINGS_HEADER = "raw_name,scientific_name,stock_type,size_or_age,bundle_size,price,price_unit,in_stock,source_url,checked_on\n";

beforeEach(function () {
    $this->artisan('import:directory')->assertSuccessful();
    $this->artisan('import:species')->assertSuccessful();
});

function speciesInCsv(): int
{
    return count(CsvFile::read(base_path('data/species.csv')));
}

it('imports species with their own names as aliases', function () {
    $pine = Species::where('scientific_name', 'Pinus taeda')->first();

    expect(Species::count())->toBe(speciesInCsv())
        ->and($pine->slug)->toBe('loblolly-pine')
        ->and($pine->usda_symbol)->toBe('PITA')
        ->and($pine->aliases->pluck('name_normalized')->all())->toContain('loblolly pine', 'pinus taeda', 'old field pine');
});

it('lets one common name belong to two species', function () {
    $ids = SpeciesAlias::where('name_normalized', 'red cedar')->pluck('species_id')->unique();

    expect($ids)->toHaveCount(2);
});

it('can run the species import again without duplicating anything', function () {
    $aliases = SpeciesAlias::count();
    $this->artisan('import:species')->assertSuccessful();

    expect(Species::count())->toBe(speciesInCsv())->and(SpeciesAlias::count())->toBe($aliases);
});

it('imports every fixture catalog row with no unmatched names', function () {
    $this->artisan('import:offerings', ['--dir' => fixtureOfferingsDir()])
        ->expectsOutputToContain('Imported 142 offerings from 3 file(s).')
        ->assertSuccessful();

    expect(Offering::count())->toBe(142)
        ->and(UnmatchedName::count())->toBe(0)
        ->and(ImportRun::count())->toBe(3);

    $loblolly = Offering::whereHas('species', fn ($q) => $q->where('scientific_name', 'Pinus taeda'))->get();
    expect($loblolly)->toHaveCount(6)
        ->and($loblolly->pluck('nursery.state_code')->unique()->sort()->values()->all())->toBe(['TX', 'VA']);
});

it('replaces a season instead of adding to it', function () {
    $this->artisan('import:offerings', ['--dir' => fixtureOfferingsDir()])->assertSuccessful();
    $this->artisan('import:offerings', ['--dir' => fixtureOfferingsDir()])->assertSuccessful();

    expect(Offering::count())->toBe(142);
});

it('skips an ambiguous name and lists it for review', function () {
    $dir = tempOfferingsDir();
    file_put_contents("$dir/2026-27/texas-west-texas-nursery.csv", OFFERINGS_HEADER
        ."Red Cedar,,bareroot,,,,,,,\n"
        ."Live Oak,,container,,,,,,,\n");

    $this->artisan('import:offerings', ['--dir' => $dir])
        ->expectsOutputToContain('texas-west-texas-nursery: Red Cedar (ambiguous)')
        ->assertSuccessful();

    expect(UnmatchedName::pluck('raw_name')->all())->toBe(['Red Cedar'])
        ->and(Offering::where('raw_name', 'Live Oak')->first()->species->scientific_name)->toBe('Quercus virginiana');
});

it('removes offerings whose file was deleted', function () {
    $this->artisan('import:offerings', ['--dir' => fixtureOfferingsDir()])->assertSuccessful();

    $dir = tempOfferingsDir();
    unlink("$dir/2026-27/kansas-forest-service-tree-store.csv");
    $this->artisan('import:offerings', ['--dir' => $dir])->assertSuccessful();

    expect(Offering::whereHas('nursery', fn ($q) => $q->where('state_code', 'KS'))->count())->toBe(0)
        ->and(Offering::count())->toBe(142 - 49);
});

it('imports nothing when a file names an unknown nursery', function () {
    $dir = tempOfferingsDir();
    copy("$dir/2026-27/texas-west-texas-nursery.csv", "$dir/2026-27/no-such-nursery.csv");

    $this->artisan('import:offerings', ['--dir' => $dir])
        ->expectsOutputToContain("no nursery has the slug 'no-such-nursery'")
        ->assertFailed();

    expect(Offering::count())->toBe(0);
});

it('rejects a bad stock type', function () {
    $dir = tempOfferingsDir();
    file_put_contents("$dir/2026-27/texas-west-texas-nursery.csv", OFFERINGS_HEADER."Live Oak,,potted,,,,,,,\n");

    $this->artisan('import:offerings', ['--dir' => $dir])
        ->expectsOutputToContain("stock_type 'potted' isn't one of")
        ->assertFailed();
});

it('runs all imports in order', function () {
    $this->artisan('import:all')->assertSuccessful();

    expect(Offering::count())->toBeGreaterThan(0);
});

it('imports or lists for review every row of the real plant lists', function () {
    // data/offerings changes with each catalog:fetch, so count from the files.
    $files = glob(base_path('data/offerings/*/*.csv'));
    $rows = collect($files)->sum(fn ($file) => count(CsvFile::read($file)));

    $this->artisan('import:offerings')->assertSuccessful();

    $skipped = UnmatchedName::with('nursery')->get()->sum(function ($name) use ($files) {
        $file = collect($files)->first(fn ($f) => basename($f, '.csv') === $name->nursery->slug);

        return collect(CsvFile::read($file))->where('raw_name', $name->raw_name)->count();
    });

    expect(ImportRun::count())->toBe(count($files))
        ->and(Offering::count() + $skipped)->toBe($rows);
});
