<?php

use App\Enums\SalesMode;
use App\Enums\StateStatus;
use App\Models\Nursery;
use App\Models\State;

/** Copies the real CSVs to a temp folder so a test can change them. */
function tempDataDir(): string
{
    $dir = sys_get_temp_dir().'/sn-import-'.uniqid();
    mkdir($dir);
    copy(base_path('data/states.csv'), "$dir/states.csv");
    copy(base_path('data/nurseries.csv'), "$dir/nurseries.csv");

    return $dir;
}

it('imports the real CSV files', function () {
    $this->artisan('import:directory')->assertSuccessful();

    expect(State::count())->toBe(50)
        ->and(State::where('status', StateStatus::HasNursery)->count())->toBe(30)
        ->and(State::where('status', StateStatus::StateLinked)->count())->toBe(6)
        ->and(State::where('status', StateStatus::None)->count())->toBe(14)
        ->and(Nursery::count())->toBe(30)
        ->and(Nursery::where('sales_mode', SalesMode::OnlineStore)->count())->toBe(21);

    expect(State::find('DE')->servedBy->pluck('slug')->all())->toBe(['maryland-ayton-state-tree-nursery'])
        ->and(State::find('NC')->slug)->toBe('north-carolina');

    $mn = Nursery::where('slug', 'minnesota-state-forest-nursery')->first();
    expect($mn->sells_out_of_state)->toBeFalse()
        ->and($mn->ships)->toBeTrue()
        ->and($mn->min_order)->toBe('300 seedlings');

    $ny = Nursery::where('slug', 'new-york-saratoga-tree-nursery')->first();
    expect($ny->sellsFor('VT'))->toBeTrue()
        ->and($ny->sellsFor('OH'))->toBeFalse()
        ->and($mn->sellsFor('WI'))->toBeFalse()
        ->and(Nursery::where('slug', 'georgia-flint-river-nursery')->first()->sellsFor('AL'))->toBeNull()
        ->and(Nursery::where('slug', 'maryland-ayton-state-tree-nursery')->first()->sellsFor('DE'))->toBeTrue();
});

it('rejects a district sales link without its note', function () {
    $dir = sys_get_temp_dir().'/sn-dir-'.uniqid();
    mkdir($dir);
    copy(base_path('data/nurseries.csv'), "$dir/nurseries.csv");
    $in = fopen(base_path('data/states.csv'), 'r');
    $out = fopen("$dir/states.csv", 'w');
    $header = fgetcsv($in, escape: '');
    fputcsv($out, $header, escape: '');
    while ($row = fgetcsv($in, escape: '')) {
        $row = array_combine($header, $row);
        if ($row['code'] === 'NE') {
            $row['district_sales_note'] = '';
        }
        fputcsv($out, array_values($row), escape: '');
    }
    fclose($in);
    fclose($out);

    $this->artisan('import:directory', ['--dir' => $dir])
        ->expectsOutputToContain('district_sales_url and district_sales_note go together')
        ->assertFailed();

    array_map('unlink', glob("$dir/*"));
    rmdir($dir);
});

it('rejects sells_to without sells_out_of_state', function () {
    $dir = sys_get_temp_dir().'/sn-dir-'.uniqid();
    mkdir($dir);
    copy(base_path('data/states.csv'), "$dir/states.csv");
    $csv = file_get_contents(base_path('data/nurseries.csv'));
    file_put_contents("$dir/nurseries.csv", str_replace(',1,CT MA NJ NY PA VT,', ',,CT MA NJ NY PA VT,', $csv));

    $this->artisan('import:directory', ['--dir' => $dir])
        ->expectsOutputToContain('sells_to lists states, so sells_out_of_state must be 1.')
        ->assertFailed();

    array_map('unlink', glob("$dir/*"));
    rmdir($dir);
});

it('can run again without duplicating anything', function () {
    $this->artisan('import:directory')->assertSuccessful();
    $this->artisan('import:directory')->assertSuccessful();

    expect(State::count())->toBe(50)
        ->and(Nursery::count())->toBe(30)
        ->and(State::find('DE')->servedBy()->count())->toBe(1);
});

it('removes nurseries that were taken out of the CSV', function () {
    $this->artisan('import:directory')->assertSuccessful();

    $dir = tempDataDir();
    $lines = file("$dir/nurseries.csv");
    file_put_contents("$dir/nurseries.csv", implode('', array_filter($lines, fn ($l) => ! str_contains($l, 'oklahoma-forest-regeneration-center'))));

    $this->artisan('import:directory', ['--dir' => $dir])
        ->expectsOutputToContain('Removed nursery no longer in the CSV: oklahoma-forest-regeneration-center')
        ->assertSuccessful();

    expect(Nursery::count())->toBe(29);
});

it('imports nothing when a file has an invalid value', function () {
    $dir = tempDataDir();
    $csv = file_get_contents("$dir/nurseries.csv");
    file_put_contents("$dir/nurseries.csv", str_replace(',state_agency,online_store,https://ag.ok.gov', ',state_agency,web_shop,https://ag.ok.gov', $csv));

    $this->artisan('import:directory', ['--dir' => $dir])
        ->expectsOutputToContain("sales_mode 'web_shop' isn't one of: online_store, form_phone")
        ->assertFailed();

    expect(State::count())->toBe(0)->and(Nursery::count())->toBe(0);
});

it('rejects a nursery in a state that is not listed', function () {
    $dir = tempDataDir();
    $csv = file_get_contents("$dir/nurseries.csv");
    file_put_contents("$dir/nurseries.csv", str_replace("\nOK,oklahoma", "\nXX,oklahoma", $csv));

    $this->artisan('import:directory', ['--dir' => $dir])
        ->expectsOutputToContain("state 'XX' isn't in states.csv")
        ->assertFailed();
});
