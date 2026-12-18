<?php

use App\Enums\LinkOutcome;
use App\Mail\LinkChanges;
use App\Models\LinkCheck;
use App\Models\Nursery;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;

const KS_STORE = 'https://kansas-forest-service-3749.myshopify.com/';
const KS_INFO = 'https://www.kansasforests.org/';
const IA_STORE = 'https://nursery.iowadnr.gov/';

beforeEach(function () {
    $this->travelTo('2026-12-14 11:00:00');
    $this->artisan('import:directory')->assertSuccessful();
    config(['site.links_notify_email' => 'derek@example.test']);
    Http::preventStrayRequests();
    Sleep::fake();
    Mail::fake();
});

/**
 * Fake sites: robots.txt is missing (allow all) unless given, and each URL
 * answers with the response given for it.
 *
 * @param  array<string, mixed>  $pages  URL => response (or a closure returning one)
 */
function fakeSites(array $pages): void
{
    // Register the fake once per test and swap the pages it serves: a second
    // Http::fake() would only add a stub behind the first one.
    $first = ! isset(test()->sites);
    test()->sites = $pages;
    if (! $first) {
        return;
    }
    Http::fake(function (Request $request) {
        $url = $request->url();
        if (isset(test()->sites[$url])) {
            return value(test()->sites[$url], $request);
        }
        if (str_ends_with($url, '/robots.txt')) {
            return Http::response('', 404);
        }

        return Http::response('Not found', 404);
    });
}

function checkLinks(string ...$slugs): object
{
    return test()->artisan('links:check', ['target' => $slugs ?: ['kansas-forest-service-tree-store']]);
}

function ksCheck(string $kind = 'store'): LinkCheck
{
    return LinkCheck::whereBelongsTo(Nursery::where('slug', 'kansas-forest-service-tree-store')->sole())->where('kind', $kind)->sole();
}

it('records working, redirected and broken links', function () {
    fakeSites([
        KS_STORE => Http::response('<html>store</html>'),
        KS_INFO => Http::response('', 301, ['Location' => '/home']),     // relative redirect
        'https://www.kansasforests.org/home' => Http::response('<html>home</html>'),
        IA_STORE => Http::response('Gone', 404),
    ]);

    checkLinks('kansas-forest-service-tree-store', 'iowa-state-forest-nursery')->assertSuccessful();

    expect(ksCheck()->outcome)->toBe(LinkOutcome::Ok)
        ->and(ksCheck('info')->outcome)->toBe(LinkOutcome::Redirected)
        ->and(ksCheck('info')->final_url)->toBe('https://www.kansasforests.org/home');
    $iowa = LinkCheck::whereBelongsTo(Nursery::where('slug', 'iowa-state-forest-nursery')->sole())->sole();
    expect([$iowa->outcome, $iowa->status, $iowa->failures])->toBe([LinkOutcome::Broken, 404, 1])
        // Iowa has no info link, so there's nothing to check.
        ->and(LinkCheck::count())->toBe(3);

    $this->artisan('links:report')
        ->expectsOutputToContain('iowa-state-forest-nursery')
        ->expectsOutputToContain('https://www.kansasforests.org/home')
        ->assertSuccessful();
});

it('warns visitors and emails Derek once a link is broken two weeks running, and again when it recovers', function () {
    $broken = [KS_STORE => Http::response('Error', 500), KS_INFO => Http::response('ok')];
    fakeSites($broken);
    checkLinks();
    expect(ksCheck()->failures)->toBe(1);
    $this->get('/nurseries/kansas-forest-service-tree-store')->assertDontSee("This link didn't work", false);
    Mail::assertNothingSent();

    $this->travel(7)->days();
    checkLinks();
    expect(ksCheck()->failures)->toBe(2);
    $this->get('/nurseries/kansas-forest-service-tree-store')->assertSee("This link didn't work when we checked it on December 21, 2026", false);
    $this->get('/states/kansas')->assertSee("This link didn't work", false);
    Mail::assertSent(LinkChanges::class, fn (LinkChanges $mail) => $mail->hasTo('derek@example.test')
        && str_contains($mail->render(), 'Kansas Forest Service Tree Store (KS), store link: broken 2 checks in a row (HTTP 500)'));

    $this->travel(7)->days();
    fakeSites([KS_STORE => Http::response('ok'), KS_INFO => Http::response('ok')]);
    checkLinks();
    expect(ksCheck()->failures)->toBe(0);
    $this->get('/nurseries/kansas-forest-service-tree-store')->assertDontSee("This link didn't work", false);
    Mail::assertSent(LinkChanges::class, fn (LinkChanges $mail) => str_contains($mail->render(), 'store link: works again'));
});

it('emails a redirect once, not every week', function () {
    fakeSites([KS_STORE => Http::response('', 302, ['Location' => 'https://shop.example.test/']), 'https://shop.example.test/' => Http::response('ok'), KS_INFO => Http::response('ok')]);

    checkLinks();
    checkLinks();

    Mail::assertSentCount(1);
    Mail::assertSent(LinkChanges::class, fn (LinkChanges $mail) => str_contains($mail->render(), 'redirects to https://shop.example.test/'));
});

it("doesn't count a link it may not or can't check as broken", function () {
    fakeSites([
        'https://kansas-forest-service-3749.myshopify.com/robots.txt' => Http::response("User-agent: *\nDisallow: /\n"),
        'https://www.kansasforests.org/robots.txt' => Http::failedConnection('cURL error 60: SSL certificate problem: unable to get local issuer certificate'),
    ]);

    checkLinks();

    expect(ksCheck()->outcome)->toBe(LinkOutcome::Unchecked)
        ->and(ksCheck()->failures)->toBe(0)
        ->and(ksCheck('info')->outcome)->toBe(LinkOutcome::Unchecked);
    Http::assertNotSent(fn (Request $r) => $r->url() === KS_STORE);
});

it("doesn't count a site that turns away bots as broken", function () {
    fakeSites([KS_STORE => Http::response('Forbidden', 403), KS_INFO => Http::response('Slow down', 429)]);

    checkLinks();

    expect([ksCheck()->outcome, ksCheck()->status, ksCheck()->failures])->toBe([LinkOutcome::Unchecked, 403, 0])
        ->and(ksCheck('info')->outcome)->toBe(LinkOutcome::Unchecked);
});

it('counts a site that refuses connections as broken', function () {
    fakeSites([KS_STORE => Http::failedConnection('cURL error 6: Could not resolve host'), KS_INFO => Http::response('ok')]);

    checkLinks();

    expect(ksCheck()->outcome)->toBe(LinkOutcome::Broken)
        ->and(ksCheck()->detail)->toContain('Could not resolve host');
});

it('starts over when nurseries.csv changes an address', function () {
    fakeSites([KS_STORE => Http::response('Error', 500), KS_INFO => Http::response('ok'), 'https://new-store.example.test/' => Http::response('ok')]);
    checkLinks();
    checkLinks();
    expect(ksCheck()->isFlagged())->toBeTrue();

    Nursery::where('slug', 'kansas-forest-service-tree-store')->update(['store_url' => 'https://new-store.example.test/']);
    $this->get('/nurseries/kansas-forest-service-tree-store')->assertDontSee("This link didn't work", false);
    checkLinks();

    expect(ksCheck()->url)->toBe('https://new-store.example.test/')
        ->and(ksCheck()->outcome)->toBe(LinkOutcome::Ok);
});

it('says when no email address is set', function () {
    config(['site.links_notify_email' => null]);
    fakeSites([KS_STORE => Http::response('', 301, ['Location' => 'https://shop.example.test/']), 'https://shop.example.test/' => Http::response('ok'), KS_INFO => Http::response('ok')]);

    checkLinks()->expectsOutputToContain("LINKS_NOTIFY_EMAIL isn't set")->assertSuccessful();
    Mail::assertNothingSent();
});

it('runs weekly from the scheduler', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('links:check')->assertSuccessful();
});

it("checks a state's conservation district link and warns on the state page", function () {
    $url = 'https://www.nrdnet.org/tree-program';
    fakeSites([$url => Http::response('Gone', 404)]);

    checkLinks('state:nebraska');
    checkLinks('state:nebraska');

    $check = LinkCheck::where('state_code', 'NE')->sole();
    expect([$check->kind, $check->outcome, $check->failures, $check->nursery_id])->toBe(['district', LinkOutcome::Broken, 2, null]);
    Mail::assertSent(LinkChanges::class, fn (LinkChanges $mail) => str_contains($mail->render(), 'Nebraska conservation districts (NE), district link: broken 2 checks in a row'));
    $this->get('/states/nebraska')->assertOk()->assertSee('The district association may have moved it', false);
    $this->artisan('links:report')->expectsOutputToContain('state:nebraska')->assertSuccessful();
});
