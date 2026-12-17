<?php

namespace App\Http\Middleware;

use App\Support\SpeciesName;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds one to today's count for the page, the site the visitor came from and
 * what they searched for. Nothing about the visitor is kept: no IP address,
 * no cookie, no browser details. See /privacy and stats:report.
 */
class CountVisit
{
    /** User-Agents of crawlers, link checkers and scripts, which aren't visitors. */
    private const BOTS = '/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|java\/|http-?client|headless|lighthouse|facebookexternalhit|scan/i';

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /** After the page is sent, so counting never slows it down. */
    public function terminate(Request $request, Response $response): void
    {
        if (! $this->countable($request, $response)) {
            return;
        }
        $day = now()->toDateString();
        $counts = [['page', '/'.ltrim($request->path(), '/')]];

        $referrer = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        if ($referrer && $referrer !== $request->getHost()) {
            $counts[] = ['referrer', preg_replace('/^www\./', '', strtolower($referrer))];
        }
        if ($request->routeIs('search') && $request->attributes->has('search_results')) {
            $term = SpeciesName::normalize(mb_substr((string) $request->query('q', ''), 0, 100));
            if ($term !== '') {
                $counts[] = ['search', $term];
                if ($request->attributes->get('search_results') === 0) {
                    $counts[] = ['search_empty', $term];
                }
            }
        }

        try {
            foreach ($counts as [$kind, $value]) {
                DB::table('visit_counts')->upsert(
                    ['day' => $day, 'kind' => $kind, 'value' => mb_substr($value, 0, 191), 'count' => 1],
                    ['day', 'kind', 'value'],
                    ['count' => DB::raw('count + 1')],
                );
            }
        } catch (\Throwable $e) {
            report($e); // a counting problem must never break the site
        }
    }

    private function countable(Request $request, Response $response): bool
    {
        $agent = (string) $request->userAgent();

        return $request->isMethod('GET')
            && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && ! $request->is('review/*')
            && $request->headers->get('Sec-Purpose') !== 'prefetch'
            && $agent !== ''
            && ! preg_match(self::BOTS, $agent);
    }
}
