<?php

namespace App\Console\Commands;

use App\Mail\VisitStats;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * The week's visit counts (from the CountVisit middleware): page views by day,
 * top pages, sites that sent visitors, and searches, including the ones that
 * found nothing. The scheduler emails it every Monday; run it by hand to look.
 */
class StatsReport extends Command
{
    protected $signature = 'stats:report
        {--days=7 : How many days, ending yesterday}
        {--email : Email it to site.stats_email instead of printing it}';

    protected $description = 'Show or email the visit counts for the past week';

    /** Counts older than this are deleted; the weekly report only needs recent ones. */
    private const KEEP_DAYS = 400;

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $end = now()->subDay()->startOfDay();
        $start = $end->copy()->subDays($days - 1);
        $before = $start->copy()->subDays($days);

        $stats = [
            'start' => $start,
            'end' => $end,
            'views' => $this->total('page', $start, $end),
            'previous' => $this->total('page', $before, $start->copy()->subDay()),
            'byDay' => DB::table('visit_counts')->where('kind', 'page')->whereBetween('day', [$start->toDateString(), $end->toDateString()])
                ->groupBy('day')->orderBy('day')->selectRaw('day, sum(count) as views')->pluck('views', 'day')->all(),
            'pages' => $this->top('page', $start, $end, 10),
            'referrers' => $this->top('referrer', $start, $end, 10),
            'searches' => $this->top('search', $start, $end, 10),
            'empty' => $this->top('search_empty', $start, $end, 15),
        ];

        DB::table('visit_counts')->where('day', '<', now()->subDays(self::KEEP_DAYS)->toDateString())->delete();

        if (! $this->option('email')) {
            $this->line(view('mail.visit-stats', $stats)->render());

            return self::SUCCESS;
        }
        $to = config('site.stats_email');
        if (! $to) {
            $this->warn('No STATS_NOTIFY_EMAIL or LINKS_NOTIFY_EMAIL is set, so nothing was emailed.');

            return self::SUCCESS;
        }
        Mail::to($to)->send(new VisitStats($stats));
        $this->info("Emailed the visit counts to $to.");

        return self::SUCCESS;
    }

    private function total(string $kind, $from, $to): int
    {
        return (int) DB::table('visit_counts')->where('kind', $kind)->whereBetween('day', [$from->toDateString(), $to->toDateString()])->sum('count');
    }

    /** @return array<string, int> */
    private function top(string $kind, $from, $to, int $limit): array
    {
        return DB::table('visit_counts')->where('kind', $kind)->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->groupBy('value')->selectRaw('value, sum(count) as total')
            ->orderByDesc('total')->orderBy('value')->limit($limit)
            ->pluck('total', 'value')->map(fn ($n) => (int) $n)->all();
    }
}
