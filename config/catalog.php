<?php

use App\Catalog\Nurseries\Georgia;
use App\Catalog\Nurseries\Idaho;
use App\Catalog\Nurseries\Illinois;
use App\Catalog\Nurseries\Iowa;
use App\Catalog\Nurseries\Kansas;
use App\Catalog\Nurseries\Maryland;
use App\Catalog\Nurseries\Minnesota;
use App\Catalog\Nurseries\Missouri;
use App\Catalog\Nurseries\Montana;
use App\Catalog\Nurseries\NorthCarolina;
use App\Catalog\Nurseries\Ohio;
use App\Catalog\Nurseries\Oklahoma;
use App\Catalog\Nurseries\Tennessee;
use App\Catalog\Nurseries\Virginia;
use App\Catalog\Nurseries\WestTexas;

/*
 * Settings for `php artisan catalog:fetch`, which reads nursery web stores
 * and writes data/offerings/<season>/<nursery-slug>.csv.
 */

return [

    // Sent with every request, so site owners can see who is reading and why.
    // No personal email: the site URL leads to the "report a correction" link.
    'user_agent' => 'StateNurseriesBot/0.1 (+https://statenurseries.cateenterprises.com)',

    // The product token that robots.txt rules are matched against.
    'robots_agent' => 'StateNurseriesBot',

    // Minimum pause between two requests to the same site. A longer
    // Crawl-delay in the site's robots.txt wins.
    'delay_ms' => 1500,

    // Slower pauses for sites that asked for them: Georgia answered 429 (too
    // many requests); Missouri's store has no robots.txt, so it gets the 10 s
    // Crawl-delay from mdc.mo.gov's; Maryland's matches its Crawl-delay.
    'host_delay_ms' => [
        'gaseedlings.org' => 5000,
        'mdc12.mdc.mo.gov' => 10000,
        'nursery.dnr.maryland.gov' => 2000,
    ],

    'timeout_seconds' => 30,

    // catalog:fetch skips a nursery whose CSV was checked fewer than this many
    // days ago (the newest checked_on in the file). --force reads it anyway.
    'refresh_days' => 30,

    // checked_on is written as the date here, not in UTC (the app's timezone),
    // so an evening run isn't dated tomorrow.
    'timezone' => 'America/New_York',

    /*
     * Which reader handles which nursery (slug from data/nurseries.csv).
     *
     * Not here, on purpose (checked 2026-12-07):
     * - Maryland (nursery.dnr.maryland.gov), Missouri (mdc.mo.gov): robots.txt
     *   disallows Anthropic's crawlers, so Claude may not write readers for
     *   them from their pages. Derek may set them up himself.
     * - Wisconsin (shop.wi.gov): robots.txt disallows every bot.
     * - New Hampshire (buynhseedlings.com): Cloudflare challenges bots.
     * - Arkansas (mip.agri.arkansas.gov): robots.txt answered 503 on 2026-12-07
     *   and again on 2026-12-08, which means stay out; try again later. Its
     *   server also leaves out Sectigo's "OV R36" intermediate certificate,
     *   which a reader would have to supply (the request then verifies).
     * - Kentucky (secure2.kentucky.gov): robots.txt answered 502 on 2026-12-07
     *   and 2026-12-08, so stay out for now. Its store page lists every
     *   product on one page.
     * - Florida (ffsseedlingsales.fdacs.gov): products and prices load by
     *   script after the page arrives, so there is nothing to read in the
     *   HTML. Mostly pines and wiregrass.
     */
    'sources' => [
        'georgia-flint-river-nursery' => Georgia::class,
        'idaho-pitkin-forest-nursery' => Idaho::class,
        'illinois-mason-state-tree-nursery' => Illinois::class,
        'iowa-state-forest-nursery' => Iowa::class,
        'kansas-forest-service-tree-store' => Kansas::class,
        'maryland-ayton-state-tree-nursery' => Maryland::class,
        'missouri-george-o-white-nursery' => Missouri::class,
        'minnesota-state-forest-nursery' => Minnesota::class,
        'montana-conservation-seedling-nursery' => Montana::class,
        'north-carolina-forest-service-nurseries' => NorthCarolina::class,
        'ohio-buckeye-state-tree-nursery' => Ohio::class,
        'oklahoma-forest-regeneration-center' => Oklahoma::class,
        'tennessee-east-tennessee-nursery' => Tennessee::class,
        'texas-west-texas-nursery' => WestTexas::class,
        'virginia-department-of-forestry-nurseries' => Virginia::class,
    ],

];
