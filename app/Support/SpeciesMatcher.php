<?php

namespace App\Support;

use App\Models\Species;
use App\Models\SpeciesAlias;

/**
 * Finds the species for a catalog name, using species_aliases only.
 *
 * A name that matches more than one species ("red cedar") is never guessed:
 * it's reported as ambiguous and goes to the unmatched list for a person to
 * resolve by adding a more specific alias or a scientific-name hint.
 *
 * A catalog's Latin name and its common name must agree on genus and
 * species. When the Latin name is unknown, a match on the common name only
 * counts if it is the same genus and species: otherwise Montana's
 * "Serviceberry, Amelanchier alnifolia" would land on the eastern
 * Amelanchier arborea. Such rows are held for review instead.
 */
class SpeciesMatcher
{
    /** @var array<string, list<int>> normalized alias => species ids */
    private array $index = [];

    /** @var array<int, string> species id => "genus species", normalized */
    private array $binomials = [];

    public function __construct()
    {
        foreach (SpeciesAlias::query()->get(['species_id', 'name_normalized']) as $alias) {
            $ids = $this->index[$alias->name_normalized] ?? [];
            if (! in_array($alias->species_id, $ids, true)) {
                $ids[] = $alias->species_id;
            }
            $this->index[$alias->name_normalized] = $ids;
        }
        foreach (Species::query()->pluck('scientific_name', 'id') as $id => $name) {
            $this->binomials[$id] = self::binomial($name);
        }
    }

    /**
     * @return array{species_id: ?int, reason: ?string}
     *                                                  reason is 'ambiguous', 'no match' or 'Latin name disagrees' when species_id is null
     */
    public function match(string $rawName, ?string $scientificHint = null): array
    {
        // A scientific name from the catalog is the most reliable clue.
        $hint = null;
        if ($scientificHint !== null && $scientificHint !== '') {
            $ids = $this->index[SpeciesName::normalize($scientificHint)] ?? [];
            if (count($ids) === 1) {
                // ...unless the name clearly means a different species: the
                // store's Latin name is then probably wrong (Oklahoma once
                // listed chinkapin oak as Quercus lyrata, overcup oak).
                $byName = $this->matchName($rawName);
                if ($byName !== null && ! self::agree($this->binomials[$byName], $this->binomials[$ids[0]])) {
                    return ['species_id' => null, 'reason' => 'Latin name disagrees'];
                }

                return ['species_id' => $ids[0], 'reason' => null];
            }
            $hint = self::binomial($scientificHint);
        }

        foreach (SpeciesName::candidates($rawName) as $candidate) {
            $ids = $this->index[$candidate] ?? [];
            if (count($ids) === 1) {
                if ($hint !== null && ! self::agree($this->binomials[$ids[0]], $hint)) {
                    return ['species_id' => null, 'reason' => 'Latin name disagrees'];
                }

                return ['species_id' => $ids[0], 'reason' => null];
            }
            if (count($ids) > 1) {
                return ['species_id' => null, 'reason' => 'ambiguous'];
            }
        }

        return ['species_id' => null, 'reason' => 'no match'];
    }

    /**
     * Same genus and species. A genus-level entry ("malus species",
     * "populus hybrids") agrees with any species of its genus.
     */
    private static function agree(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }
        [$genusA, $restA] = explode(' ', $a.' ', 2);
        [$genusB, $restB] = explode(' ', $b.' ', 2);
        $generic = fn (string $rest) => in_array(trim($rest), ['species', 'hybrids'], true);

        return $genusA === $genusB && ($generic($restA) || $generic($restB));
    }

    /**
     * Species a held name might be, for the review page, most likely first:
     * the species its Latin name or common name point to (both, when they
     * disagree; all of them, when ambiguous), then others of the Latin
     * name's genus, then species sharing the most words with the name.
     *
     * @return list<int>
     */
    public function suggestions(string $rawName, ?string $scientificHint = null, int $limit = 6): array
    {
        $ids = [];
        if ($scientificHint !== null && $scientificHint !== '') {
            array_push($ids, ...($this->index[SpeciesName::normalize($scientificHint)] ?? []));
        }
        foreach (SpeciesName::candidates($rawName) as $candidate) {
            if ($found = $this->index[$candidate] ?? []) {
                array_push($ids, ...$found);
                break;
            }
        }
        if ($scientificHint !== null && $scientificHint !== '') {
            // Same genus, closest spelling first ("Abies concolr" => white fir).
            $hintBinomial = self::binomial($scientificHint);
            $genus = explode(' ', $hintBinomial)[0];
            $sameGenus = array_filter($this->binomials, fn (string $b) => str_starts_with($b.' ', "$genus "));
            uasort($sameGenus, fn (string $a, string $b) => levenshtein($a, $hintBinomial) <=> levenshtein($b, $hintBinomial));
            array_push($ids, ...array_keys($sameGenus));
        }
        if (! $ids) {
            $words = array_filter(
                array_unique(explode(' ', SpeciesName::normalize($rawName))),
                fn (string $word) => strlen($word) >= 3 && ! ctype_digit($word),
            );
            $scores = [];
            foreach ($this->index as $alias => $aliasIds) {
                $shared = count(array_intersect($words, explode(' ', $alias)));
                foreach ($shared ? $aliasIds : [] as $id) {
                    $scores[$id] = max($scores[$id] ?? 0, $shared);
                }
            }
            arsort($scores);
            $ids = array_keys($scores);
        }

        return array_slice(array_values(array_unique($ids)), 0, $limit);
    }

    /** The one species a name points to, or null if none or several. */
    private function matchName(string $rawName): ?int
    {
        foreach (SpeciesName::candidates($rawName) as $candidate) {
            $ids = $this->index[$candidate] ?? [];
            if ($ids) {
                return count($ids) === 1 ? $ids[0] : null;
            }
        }

        return null;
    }

    /** "Sambucus nigra ssp. canadensis" => "sambucus nigra"; hybrid marks are skipped. */
    private static function binomial(string $scientificName): string
    {
        $words = array_values(array_diff(explode(' ', SpeciesName::normalize($scientificName)), ['x']));

        return implode(' ', array_slice($words, 0, 2));
    }
}
