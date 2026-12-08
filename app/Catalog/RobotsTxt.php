<?php

namespace App\Catalog;

/**
 * Reads a robots.txt file and answers "may this agent fetch this path?",
 * following RFC 9309: use the group naming the agent (or else the * group),
 * the longest matching rule wins, Allow wins a tie, and * and $ are wildcards.
 */
class RobotsTxt
{
    /** @param  list<array{0: 'allow'|'disallow', 1: string}>  $rules */
    private function __construct(private array $rules, public readonly ?float $crawlDelay) {}

    public static function parse(string $text, string $agent): self
    {
        $groups = [];
        $current = null;
        $readingAgents = false;
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim(explode('#', $line, 2)[0]);
            if (! str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode(':', $line, 2));
            $key = strtolower($key);
            if ($key === 'user-agent') {
                if (! $readingAgents) {
                    $groups[] = ['agents' => [], 'rules' => [], 'delay' => null];
                    $current = array_key_last($groups);
                    $readingAgents = true;
                }
                $groups[$current]['agents'][] = strtolower($value);

                continue;
            }
            $readingAgents = false;
            if ($current === null) {
                continue;
            }
            if ($key === 'allow' || $key === 'disallow') {
                $groups[$current]['rules'][] = [$key, $value];
            } elseif ($key === 'crawl-delay' && is_numeric($value)) {
                $groups[$current]['delay'] = (float) $value;
            }
        }

        $agent = strtolower($agent);
        $mine = array_filter($groups, fn ($g) => in_array($agent, $g['agents'], true));
        if (! $mine) {
            $mine = array_filter($groups, fn ($g) => in_array('*', $g['agents'], true));
        }

        $rules = array_merge([], ...array_column($mine, 'rules'));
        $delays = array_filter(array_column($mine, 'delay'), fn ($d) => $d !== null);

        return new self($rules, $delays ? max($delays) : null);
    }

    /** For a robots.txt that is missing (4xx): everything is allowed. */
    public static function allowAll(): self
    {
        return new self([], null);
    }

    /** For a robots.txt that couldn't be read (5xx, timeout): assume nothing is allowed. */
    public static function disallowAll(): self
    {
        return new self([['disallow', '/']], null);
    }

    /** @param  string  $path  path plus query, e.g. "/products.json?page=2" */
    public function allows(string $path): bool
    {
        $best = null;
        foreach ($this->rules as [$type, $pattern]) {
            if ($pattern === '') {
                continue;
            }
            $regex = '#^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($pattern, '#')).'#';
            if (! preg_match($regex, $path)) {
                continue;
            }
            if ($best === null || strlen($pattern) > strlen($best[1]) || (strlen($pattern) === strlen($best[1]) && $type === 'allow')) {
                $best = [$type, $pattern];
            }
        }

        return $best === null || $best[0] === 'allow';
    }
}
