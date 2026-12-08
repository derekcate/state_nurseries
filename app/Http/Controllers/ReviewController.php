<?php

namespace App\Http\Controllers;

use App\Models\Species;
use App\Models\UnmatchedName;
use App\Support\SpeciesMatcher;
use Illuminate\View\View;

/**
 * Pages for whoever keeps the data, on the laptop only (see routes/web.php):
 * fixes go into the CSV files under data/, which are then committed.
 */
class ReviewController extends Controller
{
    public function unmatched(): View
    {
        $matcher = new SpeciesMatcher;
        $names = UnmatchedName::with('nursery.state')->get()
            ->sortBy([fn ($a, $b) => strcmp($a->nursery->name, $b->nursery->name), fn ($a, $b) => strnatcasecmp($a->raw_name, $b->raw_name)]);

        $ids = [];
        $items = $names->map(function (UnmatchedName $name) use ($matcher, &$ids) {
            $match = $matcher->match($name->raw_name, $name->scientific_name);
            $suggestions = $match['species_id'] ? [] : $matcher->suggestions($name->raw_name, $name->scientific_name);
            array_push($ids, $match['species_id'] ?? 0, ...$suggestions);

            return [
                'name' => $name,
                'reason' => $match['reason'],
                'matches_now' => $match['species_id'],
                'suggestions' => $suggestions,
                'alias' => $this->aliasName($name, $match['reason']),
            ];
        });

        return view('review.unmatched', [
            'groups' => $items->groupBy(fn ($item) => $item['name']->nursery->name),
            'species' => Species::findMany(array_unique($ids))->keyBy('id'),
        ]);
    }

    /**
     * The name to put in species_aliases.csv. A Latin name covers every size
     * of the plant (and is usually a misspelling); an ambiguous common name
     * needs the full catalog name, or it stays ambiguous; otherwise the name
     * without its "(20 cui Conifer)" part covers every size.
     */
    private function aliasName(UnmatchedName $name, ?string $reason): string
    {
        if ($reason === 'no match' && $name->scientific_name !== null) {
            return $name->scientific_name;
        }
        if ($reason === 'ambiguous') {
            return $name->raw_name;
        }

        return trim(preg_replace('/\s*\([^)]*\)/', '', $name->raw_name)) ?: $name->raw_name;
    }
}
