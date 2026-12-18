<?php

namespace App\Console\Commands;

use App\Enums\LinkOutcome;
use App\Models\LinkCheck;
use Illuminate\Console\Command;

/** Shows the latest links:check results, problems first. */
class LinkReport extends Command
{
    protected $signature = 'links:report {--all : Also list links that work}';

    protected $description = 'Show the latest link check results';

    public function handle(): int
    {
        $order = [LinkOutcome::Broken->value => 0, LinkOutcome::Unchecked->value => 1, LinkOutcome::Redirected->value => 2, LinkOutcome::Ok->value => 3];
        $checks = LinkCheck::with('nursery', 'state')->get()
            ->when(! $this->option('all'), fn ($c) => $c->where('outcome', '!=', LinkOutcome::Ok))
            ->sortBy([fn ($a, $b) => $order[$a->outcome->value] <=> $order[$b->outcome->value], fn ($a, $b) => strcmp($a->ownerSlug(), $b->ownerSlug())]);

        if ($checks->isEmpty()) {
            $this->info(LinkCheck::exists() ? 'Every link works.' : 'No links checked yet: run links:check.');

            return self::SUCCESS;
        }
        $this->table(['Nursery or state', 'Link', 'Result', 'In a row', 'Checked', 'Details'], $checks->map(fn (LinkCheck $c) => [
            $c->ownerSlug(), $c->kind, $c->outcome->label(), $c->outcome === LinkOutcome::Broken ? $c->failures : '',
            $c->checked_at->toDateString(), mb_strimwidth($c->final_url ?? $c->detail ?? '', 0, 70, '…'),
        ]));

        return self::SUCCESS;
    }
}
