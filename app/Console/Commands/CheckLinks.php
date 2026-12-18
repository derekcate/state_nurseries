<?php

namespace App\Console\Commands;

use App\Catalog\PoliteClient;
use App\Enums\LinkOutcome;
use App\Links\LinkChecker;
use App\Mail\LinkChanges;
use App\Models\LinkCheck;
use App\Models\Nursery;
use App\Models\State;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Checks every nursery's store and info links, and each state's conservation
 * district sales link (scheduled weekly in
 * routes/console.php) and emails site.links_notify_email what changed: a link
 * broken FAILURES_TO_FLAG checks in a row, one that works again, a new or
 * changed redirect, one that can no longer be checked.
 */
class CheckLinks extends Command
{
    protected $signature = 'links:check {target?* : Nursery slugs or state:<state-slug> (default: all)}';

    protected $description = "Check nurseries' store and info links and states' district sales links, and email what changed";

    public function handle(): int
    {
        $only = $this->argument('target');
        $nurseries = Nursery::with('linkChecks')->orderBy('slug')
            ->when($only, fn ($q) => $q->whereIn('slug', $only))
            ->get();
        $states = State::with('linkChecks')->whereNotNull('district_sales_url')->orderBy('slug')
            ->when($only, fn ($q) => $q->whereIn('slug', array_map(fn ($t) => preg_replace('/^state:/', '', $t), $only)))
            ->get();

        // Every link to check: who it belongs to, which link, and its address.
        $links = [];
        foreach ($nurseries as $nursery) {
            foreach (['store' => $nursery->store_url, 'info' => $nursery->info_url] as $kind => $url) {
                $links[] = [$nursery, $nursery->slug, ['nursery_id' => $nursery->id], $kind, $url];
            }
        }
        foreach ($states as $state) {
            $links[] = [$state, 'state:'.$state->slug, ['state_code' => $state->code], 'district', $state->district_sales_url];
        }

        $checker = new LinkChecker($http = new PoliteClient);
        $changes = [];
        foreach ($links as [$owner, $label, $key, $kind, $url]) {
            $previous = $owner->linkChecks->firstWhere('kind', $kind);
            if ($url === null) {
                $previous?->delete();

                continue;
            }
            // A new address in the CSV starts with a clean slate.
            if ($previous?->url !== $url) {
                $previous?->delete();
                $previous = null;
            }

            $result = $checker->check($url);
            $failures = match ($result['outcome']) {
                LinkOutcome::Broken => ($previous->failures ?? 0) + 1,
                LinkOutcome::Unchecked => $previous->failures ?? 0,  // unknown: no change
                default => 0,
            };
            $check = LinkCheck::updateOrCreate($key + ['kind' => $kind], [
                'url' => $url, 'failures' => $failures, 'checked_at' => now(),
            ] + $result);

            $this->line(sprintf('  %-45s %-8s %-11s %s', $label, $kind, $check->outcome->label(),
                $check->final_url ?? $check->detail ?? ''));
            if ($change = $this->change($previous, $check)) {
                $changes[] = [
                    'name' => $owner instanceof State ? $owner->name.' conservation districts' : $owner->name,
                    'state' => $owner instanceof State ? $owner->code : $owner->state_code,
                    'kind' => $kind, 'check' => $check, 'change' => $change,
                ];
            }
        }

        $this->info(sprintf('Checked %d nurseries and %d state district links with %d web request(s); %d change(s).', $nurseries->count(), $states->count(), $http->requests, count($changes)));
        if ($changes) {
            $to = config('site.links_notify_email');
            if ($to) {
                Mail::to($to)->send(new LinkChanges($changes));
                $this->info("Emailed the changes to $to.");
            } else {
                $this->warn('LINKS_NOTIFY_EMAIL isn\'t set, so no email was sent.');
            }
        }

        return self::SUCCESS;
    }

    /** What's worth telling Derek about, or null. */
    private function change(?LinkCheck $before, LinkCheck $now): ?string
    {
        $flagged = $now->isFlagged() && ! ($before?->isFlagged());
        $works = in_array($now->outcome, [LinkOutcome::Ok, LinkOutcome::Redirected], true);

        return match (true) {
            $flagged => "broken {$now->failures} checks in a row ({$now->detail}). Visitors now see a warning.",
            $before?->isFlagged() && $works => 'works again. The warning is gone.',
            $now->outcome === LinkOutcome::Redirected && ($before?->outcome !== LinkOutcome::Redirected || $before->final_url !== $now->final_url) => "redirects to {$now->final_url}. Update the CSV if that's its new home.",
            $now->outcome === LinkOutcome::Unchecked && $before?->outcome !== LinkOutcome::Unchecked => "couldn't be checked: {$now->detail}",
            default => null,
        };
    }
}
