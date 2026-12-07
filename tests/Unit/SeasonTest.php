<?php

use App\Support\Season;
use Carbon\CarbonImmutable;

it('starts a new season in July', function (string $date, string $season) {
    expect(Season::current(CarbonImmutable::parse($date)))->toBe($season);
})->with([
    ['2026-06-30', '2025-26'],
    ['2026-07-01', '2026-27'],
    ['2026-12-07', '2026-27'],
    ['2099-08-01', '2099-00'],
]);

it('checks season names', function () {
    expect(Season::isValid('2026-27'))->toBeTrue()
        ->and(Season::isValid('2099-00'))->toBeTrue()
        ->and(Season::isValid('2026-28'))->toBeFalse()
        ->and(Season::isValid('2026'))->toBeFalse();
});
