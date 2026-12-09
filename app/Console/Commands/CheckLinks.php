<?php

namespace App\Console\Commands;

use App\Catalog\PoliteClient;
use App\Enums\LinkOutcome;
use App\Links\LinkChecker;
use App\Mail\LinkChanges;
use App\Models\LinkCheck;
use App\Models\Nursery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Checks every nursery's store and info links (scheduled weekly in
 * routes/console.php) and emails site.links_notify_email what changed: a link
 * broken FAILURES_TO_FLAG checks in a row, one that works again, a new or
 * changed redirect, one that can no longer be checked.
 */
class CheckLinks extends Command
{
    protected $signature = 'links:check {nursery?* : Nursery slugs (default: all)}';

    protected $description = "Check nurseries' store and info links, and email what changed";

    public function handle(): int
    {
        $nurseries = Nursery::with('linkChecks')->orderBy('slug')
            ->when($this->argument('nursery'), fn ($q, $slugs) => $q->whereIn('slug', $slugs))
            ->get();
        $checker = new LinkChecker($http = new PoliteClient);
        $changes = [];

        foreach ($nurseries as $nursery) {
            foreach (['store' => $nursery->store_url, 'info' => $nursery->info_url] as $kind => $url) {
                $previous = $nursery->linkChecks->firstWhere('kind', $kind);
                if ($url === null) {
                    $previous?->delete();

                    continue;
                }
                // A new address in nurseries.csv starts with a clean slate.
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
                $check = LinkCheck::updateOrCreate(['nursery_id' => $nursery->id, 'kind' => $kind], [
                    'url' => $url, 'failures' => $failures, 'checked_at' => now(),
                ] + $result);

                $this->line(sprintf('  %-45s %-5s %-11s %s', $nursery->slug, $kind, $check->outcome->label(),
                    $check->final_url ?? $check->detail ?? ''));
                if ($change = $this->change($previous, $check)) {
                    $changes[] = ['nursery' => $nursery, 'kind' => $kind, 'check' => $check, 'change' => $change];
                }
            }
        }

        $this->info(sprintf('Checked %d nurseries with %d web request(s); %d change(s).', $nurseries->count(), $http->requests, count($changes)));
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
            $now->outcome === LinkOutcome::Redirected && ($before?->outcome !== LinkOutcome::Redirected || $before->final_url !== $now->final_url) => "redirects to {$now->final_url}. Update nurseries.csv if that's its new home.",
            $now->outcome === LinkOutcome::Unchecked && $before?->outcome !== LinkOutcome::Unchecked => "couldn't be checked: {$now->detail}",
            default => null,
        };
    }
}
