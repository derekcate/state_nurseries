<?php

namespace App\Links;

use App\Catalog\FetchException;
use App\Catalog\PoliteClient;
use App\Catalog\RobotsRefused;
use App\Enums\LinkOutcome;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;

/**
 * Checks one link the way a visitor's click would, through PoliteClient (our
 * User-Agent, robots.txt, the pause between requests), following redirects
 * one hop at a time so the final address can be recorded.
 */
class LinkChecker
{
    private const MAX_REDIRECTS = 5;

    /**
     * Answers that say "not you" rather than "not here": firewalls send 403
     * to bots (California's and New Hampshire's sites do) while visitors
     * get the page, so they don't count as broken.
     */
    private const REFUSED = [401, 403, 429];

    public function __construct(private PoliteClient $http) {}

    /** @return array{outcome: LinkOutcome, status: ?int, final_url: ?string, detail: ?string} */
    public function check(string $url): array
    {
        $current = $url;
        try {
            for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
                $response = $this->http->probe($current);
                $location = $response->header('Location');
                if ($response->redirect() && $location !== '') {
                    $current = (string) UriResolver::resolve(new Uri($current), new Uri($location));

                    continue;
                }
                $status = $response->status();
                if (in_array($status, self::REFUSED, true)) {
                    return $this->result(LinkOutcome::Unchecked, $status, $current === $url ? null : $current, "HTTP $status: the site refused our check");
                }
                if ($status >= 400) {
                    return $this->result(LinkOutcome::Broken, $status, $current, "HTTP $status");
                }

                return $current === $url
                    ? $this->result(LinkOutcome::Ok, $status)
                    : $this->result(LinkOutcome::Redirected, $status, $current);
            }

            return $this->result(LinkOutcome::Broken, null, $current, 'More than '.self::MAX_REDIRECTS.' redirects');
        } catch (RobotsRefused $e) {
            return $this->result(LinkOutcome::Unchecked, null, $current === $url ? null : $current, $e->getMessage());
        } catch (FetchException $e) {
            // Browsers fetch a missing intermediate certificate themselves
            // (Arkansas's store), so a certificate error isn't proof of a broken link.
            $outcome = preg_match('/SSL certificate|certificate problem|cURL error 60/i', $e->getMessage())
                ? LinkOutcome::Unchecked : LinkOutcome::Broken;

            return $this->result($outcome, null, $current === $url ? null : $current, $e->getMessage());
        }
    }

    private function result(LinkOutcome $outcome, ?int $status, ?string $finalUrl = null, ?string $detail = null): array
    {
        return ['outcome' => $outcome, 'status' => $status, 'final_url' => $finalUrl, 'detail' => $detail !== null ? mb_substr($detail, 0, 500) : null];
    }
}
