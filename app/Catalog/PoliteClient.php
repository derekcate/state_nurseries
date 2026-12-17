<?php

namespace App\Catalog;

use Dom\HTMLDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * The only way catalog readers reach the web. Every request:
 * - says who we are (config catalog.user_agent),
 * - is checked against the site's robots.txt first,
 * - waits at least catalog.delay_ms (or the site's Crawl-delay) after the
 *   previous request to the same site,
 * - is made once: no retries, so a struggling site isn't hit again.
 */
class PoliteClient
{
    /** @var array<string, RobotsTxt> */
    private array $robots = [];

    /** @var array<string, float> host => microtime of the last request */
    private array $lastRequest = [];

    public int $requests = 0;

    /**
     * @param  ?string  $cacheDir  keep responses here for a day and reuse them
     *                             (catalog:fetch --cached), so working on a reader
     *                             doesn't read the same store again and again
     */
    public function __construct(private ?string $cacheDir = null) {}

    public function get(string $url, array $query = []): Response
    {
        if ($query) {
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query($query);
        }

        return $this->fetch($url);
    }

    /** A JSON POST, for the few services that only answer those (USDA's distribution download). */
    public function post(string $url, array $body): Response
    {
        return $this->fetch($url, $body);
    }

    private function fetch(string $url, ?array $body = null): Response
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? throw new FetchException("Not a web address: $url");
        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        $robots = $this->allowedRobots($parts['scheme'].'://'.$host, $path);

        $key = $body === null ? $url : $url.' '.json_encode($body);
        $cache = $this->cacheDir ? $this->cacheDir.'/'.sha1($key).'.json' : null;
        if ($cache && is_file($cache) && filemtime($cache) > time() - 86400) {
            $saved = json_decode(file_get_contents($cache), true);

            return new Response(new \GuzzleHttp\Psr7\Response(200, $saved['headers'], base64_decode($saved['body'])));
        }

        $response = $this->send($host, $url, $robots->crawlDelay, body: $body);
        if (! $response->successful()) {
            throw new FetchException("$url answered HTTP {$response->status()}.");
        }
        if ($cache) {
            is_dir($this->cacheDir) || mkdir($this->cacheDir, 0755, true);
            // base64: bodies aren't always UTF-8 (North Carolina's are Windows-1252).
            file_put_contents($cache, json_encode(['headers' => $response->headers(), 'body' => base64_encode($response->body())], JSON_THROW_ON_ERROR));
        }

        return $response;
    }

    /**
     * One request for the link checker: robots.txt and the pause still apply,
     * but any status comes back (no exception) and redirects aren't followed,
     * so the caller can see each hop.
     */
    public function probe(string $url): Response
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? throw new FetchException("Not a web address: $url");
        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
        $robots = $this->allowedRobots(($parts['scheme'] ?? 'https').'://'.$host, $path);

        return $this->send($host, $url, $robots->crawlDelay, followRedirects: false);
    }

    public function json(string $url, array $query = []): array
    {
        $data = $this->get($url, $query)->json();
        if (! is_array($data)) {
            throw new FetchException("$url didn't return JSON. The store may have changed.");
        }

        return $data;
    }

    /** @param  ?string  $charset  for pages that don't declare one, e.g. 'windows-1252' */
    public function html(string $url, array $query = [], ?string $charset = null): HTMLDocument
    {
        return HTMLDocument::createFromString($this->get($url, $query)->body(), LIBXML_NOERROR, $charset);
    }

    private function allowedRobots(string $origin, string $path): RobotsTxt
    {
        $robots = $this->robotsFor($origin);
        if (! $robots->allows($path)) {
            $host = parse_url($origin, PHP_URL_HOST);
            throw new RobotsRefused("$host's robots.txt doesn't allow reading $path (or couldn't be read), so it was skipped.");
        }

        return $robots;
    }

    private function robotsFor(string $origin): RobotsTxt
    {
        if (isset($this->robots[$origin])) {
            return $this->robots[$origin];
        }
        $host = parse_url($origin, PHP_URL_HOST);
        $response = $this->send($host, "$origin/robots.txt", null);
        $agent = config('catalog.robots_agent');

        return $this->robots[$origin] = match (true) {
            $response->successful() => RobotsTxt::parse($response->body(), $agent),
            $response->clientError() => RobotsTxt::allowAll(),      // no robots.txt
            default => RobotsTxt::disallowAll(),                    // 5xx: stay away
        };
    }

    private function send(string $host, string $url, ?float $crawlDelay, bool $followRedirects = true, ?array $body = null): Response
    {
        $delayMs = max(
            config('catalog.delay_ms'),
            config('catalog.host_delay_ms')[$host] ?? 0,  // host names contain dots, so not config("...$host")
            (int) (($crawlDelay ?? 0) * 1000),
        );
        if (isset($this->lastRequest[$host])) {
            $waitMs = (int) ceil($delayMs - (microtime(true) - $this->lastRequest[$host]) * 1000);
            if ($waitMs > 0) {
                Sleep::for($waitMs)->milliseconds();
            }
        }

        try {
            $this->requests++;

            $request = Http::withUserAgent(config('catalog.user_agent'))
                ->timeout(config('catalog.timeout_seconds'))
                // HTTP/2 where the site offers it: Shopify throttles HTTP/1.1 bots with 429s.
                ->withOptions(['version' => 2.0, 'allow_redirects' => $followRedirects]);

            return $body === null ? $request->get($url) : $request->post($url, $body);
        } catch (ConnectionException $e) {
            throw new FetchException("Couldn't connect to $host: {$e->getMessage()}");
        } finally {
            $this->lastRequest[$host] = microtime(true);
        }
    }
}
