<?php

namespace App\Http\Controllers;

use App\Models\Nursery;
use App\Models\State;
use Illuminate\View\View;

class DirectoryController extends Controller
{
    public function home(): View
    {
        $states = State::orderBy('name')->get();

        return view('directory.home', [
            'states' => $states,
            'counts' => $states->countBy(fn (State $state) => $state->status->value)->all()
                + ['has_nursery' => 0, 'state_linked' => 0, 'none' => 0],
            'districtCount' => $states->filter(fn (State $state) => $state->listing() === 'district')->count(),
        ]);
    }

    public function state(State $state): View
    {
        $state->load(['nurseries' => fn ($q) => $q->orderBy('name')->with('linkChecks'), 'servedBy.state', 'servedBy.linkChecks', 'linkChecks']);

        return view('directory.state', ['state' => $state]);
    }

    public function nursery(Nursery $nursery): View
    {
        $nursery->load(['state', 'alsoServes', 'linkChecks']);
        $latestSeason = $nursery->offerings()->max('season');
        $offerings = $latestSeason === null ? collect() : $nursery->offerings()
            ->where('season', $latestSeason)
            ->with('species')
            ->get()
            ->sortBy(fn ($o) => [mb_strtolower($o->species->common_name), $o->raw_name])
            ->values();

        return view('directory.nursery', ['nursery' => $nursery, 'offerings' => $offerings]);
    }
}
