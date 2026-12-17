<?php

namespace App\Http\Controllers;

use App\Enums\PlantType;
use App\Models\Offering;
use App\Models\Species;
use App\Models\SpeciesAlias;
use App\Models\State;
use App\Support\PlantFilters;
use App\Support\SpeciesName;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PlantController extends Controller
{
    /** Shortest search term we act on, after normalizing. */
    private const MIN_LENGTH = 2;

    private const MAX_RESULTS = 40;

    public function search(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        $term = SpeciesName::normalize(mb_substr($query, 0, 100));

        $species = new Collection;
        if (mb_strlen($term) >= self::MIN_LENGTH) {
            // Match the start of any word in any alias: "oak" finds "white oak",
            // "pinus t" finds "Pinus taeda". The normalized form holds only
            // a-z, 0-9 and spaces, so it is safe inside LIKE.
            $ids = SpeciesAlias::query()
                ->where(fn ($q) => $q->where('name_normalized', 'like', "$term%")
                    ->orWhere('name_normalized', 'like', "% $term%"))
                ->distinct()
                ->pluck('species_id');

            $species = Species::whereIn('id', $ids)
                ->withCount('offerings')
                ->get()
                ->sortBy([
                    fn ($a, $b) => ($b->offerings_count > 0) <=> ($a->offerings_count > 0),
                    fn ($a, $b) => $this->rank($a, $term) <=> $this->rank($b, $term),
                    fn ($a, $b) => strcasecmp($a->common_name, $b->common_name),
                ])
                ->take(self::MAX_RESULTS)
                ->values();

            $species->load(['offerings' => fn ($q) => $q->with('nursery.state', 'nursery.alsoServes')]);
            $species->each(fn (Species $s) => $s->setRelation('offerings', $this->latestPerNursery($s->offerings)));
        }

        $filters = PlantFilters::fromRequest($request);
        $hidden = 0;
        foreach ($species as $s) {
            $all = $s->offerings;
            $s->setRelation('offerings', $filters->apply($all));
            $hidden += $all->pluck('nursery_id')->unique()->count() - $s->offerings->pluck('nursery_id')->unique()->count();
        }

        if (mb_strlen($term) >= self::MIN_LENGTH) {
            $request->attributes->set('search_results', $species->count()); // for the visit counts
        }

        return view('plants.search', [
            'filters' => $filters,
            'hidden' => $hidden,
            'query' => $query,
            'tooShort' => $query !== '' && mb_strlen($term) < self::MIN_LENGTH,
            'species' => $species,
        ]);
    }

    /** Every plant on at least one plant list, A to Z, optionally of one type. */
    public function index(Request $request): View
    {
        $type = PlantType::tryFrom((string) $request->query('type', ''));

        $plants = Species::query()
            ->whereHas('offerings')
            ->withCount(['offerings as nurseries_count' => fn ($q) => $q->select(DB::raw('count(distinct nursery_id)'))])
            ->get()
            ->sortBy('common_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $types = $plants->countBy(fn (Species $s) => $s->plant_type->value);
        if ($type !== null) {
            $plants = $plants->filter(fn (Species $s) => $s->plant_type === $type)->values();
        }

        return view('plants.index', [
            'type' => $type,
            // Only types that have plants, in the enum's order, with their counts.
            'types' => collect(PlantType::cases())->filter(fn ($t) => $types->has($t->value))
                ->mapWithKeys(fn ($t) => [$t->value => ['type' => $t, 'count' => $types[$t->value]]]),
            'total' => $types->sum(),
            'byLetter' => $plants->groupBy(fn (Species $s) => mb_strtoupper(mb_substr($s->common_name, 0, 1))),
        ]);
    }

    public function show(Request $request, Species $species): View
    {
        $species->load(['aliases', 'offerings' => fn ($q) => $q->with('nursery.state', 'nursery.alsoServes')]);
        $all = $this->latestPerNursery($species->offerings);
        $filters = PlantFilters::fromRequest($request);
        $species->setRelation('offerings', $filters->apply($all));

        return view('plants.show', [
            'filters' => $filters,
            'hidden' => $all->pluck('nursery_id')->unique()->count() - $species->offerings->pluck('nursery_id')->unique()->count(),
            'sellerCount' => $all->pluck('nursery_id')->unique()->count(),
            'species' => $species,
            'growsIn' => State::whereIn('code', $species->usdaStateCodes())->orderBy('name')->get(),
        ]);
    }

    /** Exact name first, then names that start with the term, then the rest. */
    private function rank(Species $species, string $term): int
    {
        $common = SpeciesName::normalize($species->common_name);
        $scientific = SpeciesName::normalize($species->scientific_name);

        return match (true) {
            $common === $term || $scientific === $term => 0,
            str_starts_with($common, $term) || str_starts_with($scientific, $term) => 1,
            default => 2,
        };
    }

    /**
     * Keeps only each nursery's most recent season, sorted by state and nursery.
     *
     * @param  Collection<int, Offering>  $offerings
     * @return Collection<int, Offering>
     */
    private function latestPerNursery(Collection $offerings): Collection
    {
        $latest = $offerings->groupBy('nursery_id')->map(fn ($group) => $group->max('season'));

        return $offerings
            ->filter(fn (Offering $o) => $o->season === $latest[$o->nursery_id])
            ->sortBy([
                fn ($a, $b) => strcmp($a->nursery->state->name, $b->nursery->state->name),
                fn ($a, $b) => strcmp($a->nursery->name, $b->nursery->name),
                fn ($a, $b) => strcmp($a->raw_name, $b->raw_name),
            ])
            ->values();
    }
}
