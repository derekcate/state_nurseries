<?php

namespace App\Support;

use App\Models\SpeciesAlias;

/**
 * Finds the species for a catalog name, using species_aliases only.
 *
 * A name that matches more than one species ("red cedar") is never guessed:
 * it's reported as ambiguous and goes to the unmatched list for a person to
 * resolve by adding a more specific alias or a scientific-name hint.
 */
class SpeciesMatcher
{
    /** @var array<string, list<int>> normalized alias => species ids */
    private array $index = [];

    public function __construct()
    {
        foreach (SpeciesAlias::query()->get(['species_id', 'name_normalized']) as $alias) {
            $ids = $this->index[$alias->name_normalized] ?? [];
            if (! in_array($alias->species_id, $ids, true)) {
                $ids[] = $alias->species_id;
            }
            $this->index[$alias->name_normalized] = $ids;
        }
    }

    /**
     * @return array{species_id: ?int, reason: ?string}
     *                                                  reason is 'ambiguous' or 'no match' when species_id is null
     */
    public function match(string $rawName, ?string $scientificHint = null): array
    {
        // A scientific name from the catalog is the most reliable clue.
        if ($scientificHint !== null && $scientificHint !== '') {
            $ids = $this->index[SpeciesName::normalize($scientificHint)] ?? [];
            if (count($ids) === 1) {
                return ['species_id' => $ids[0], 'reason' => null];
            }
        }

        foreach (SpeciesName::candidates($rawName) as $candidate) {
            $ids = $this->index[$candidate] ?? [];
            if (count($ids) === 1) {
                return ['species_id' => $ids[0], 'reason' => null];
            }
            if (count($ids) > 1) {
                return ['species_id' => null, 'reason' => 'ambiguous'];
            }
        }

        return ['species_id' => null, 'reason' => 'no match'];
    }
}
