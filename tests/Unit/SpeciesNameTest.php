<?php

use App\Support\SpeciesName;

it('normalizes case, punctuation, accents and hybrid signs', function (string $in, string $out) {
    expect(SpeciesName::normalize($in))->toBe($out);
})->with([
    ['Loblolly Pine', 'loblolly pine'],
    ['  Pinus   taeda ', 'pinus taeda'],
    ['Yellow-poplar', 'yellow poplar'],
    ['Virginia’s Best', 'virginias best'],
    ['Hawaiʻi', 'hawaii'],
    ['Castanea dentata × mollissima', 'castanea dentata x mollissima'],
    ['Pine, Loblolly', 'pine loblolly'],
]);

it('turns catalog names into names to look up', function (string $raw, string $expected) {
    expect(SpeciesName::candidates($raw))->toContain($expected);
})->with([
    ['Pine, Loblolly 1-0 (Pinus taeda)', 'loblolly pine'],
    ['Oak, Northern Red 1-0 (Quercus rubra)', 'northern red oak'],
    ['Texas Red Oak - D40', 'texas red oak'],
    ['Loblolly Pine (Bastrop) - Container', 'loblolly pine'],
    ['Bur Oak Seed', 'bur oak'],
    ['Honeylocust (Thornless) - Container', 'honeylocust'],
]);
