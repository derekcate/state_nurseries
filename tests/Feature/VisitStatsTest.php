<?php

use App\Mail\VisitStats;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Firefox/140.0';

beforeEach(function () {
    $this->travelTo('2026-12-16 15:00:00'); // a Wednesday
    $this->artisan('import:directory')->assertSuccessful();
    $this->artisan('import:species')->assertSuccessful();
    $this->artisan('import:offerings', ['--dir' => base_path('tests/fixtures/offerings')])->assertSuccessful();
});

function counts(string $kind): array
{
    return DB::table('visit_counts')->where('kind', $kind)->pluck('count', 'value')->map(fn ($n) => (int) $n)->all();
}

it('counts page views, referring sites and searches, without storing the visitor', function () {
    $this->get('/plants/loblolly-pine', ['User-Agent' => BROWSER, 'Referer' => 'https://www.google.com/search?q=seedlings'])->assertOk();
    $this->get('/plants/loblolly-pine', ['User-Agent' => BROWSER])->assertOk();
    $this->get('/search?q=Loblolly+Pine', ['User-Agent' => BROWSER])->assertOk();
    $this->get('/search?q=pawpaw+tree', ['User-Agent' => BROWSER])->assertOk();

    expect(counts('page'))->toBe(['/plants/loblolly-pine' => 2, '/search' => 2])
        ->and(counts('referrer'))->toBe(['google.com' => 1])
        ->and(counts('search'))->toBe(['loblolly pine' => 1, 'pawpaw tree' => 1])
        ->and(counts('search_empty'))->toBe(['pawpaw tree' => 1])
        ->and(DB::table('visit_counts')->value('day'))->toStartWith('2026-12-16');
    expect(Schema::getColumnListing('visit_counts'))->toBe(['id', 'day', 'kind', 'value', 'count']);
});

it("doesn't count bots, errors, non-pages or the review page", function () {
    $this->get('/', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])->assertOk();
    $this->get('/', ['User-Agent' => 'StateNurseriesBot/0.1'])->assertOk();
    $this->get('/plants/nope', ['User-Agent' => BROWSER])->assertNotFound();
    $this->get('/sitemap.xml', ['User-Agent' => BROWSER])->assertOk();
    $this->get('/review/unmatched', ['User-Agent' => BROWSER])->assertOk();

    expect(DB::table('visit_counts')->count())->toBe(0);
});

it('emails the week on Mondays, with no-result searches', function () {
    Mail::fake();
    config(['site.stats_email' => 'stats@example.test']);
    $this->travelTo('2026-12-15 12:00:00');
    $this->get('/', ['User-Agent' => BROWSER]);
    $this->get('/search?q=monkey+puzzle', ['User-Agent' => BROWSER]);
    $this->travelTo('2026-12-21 11:30:00'); // Monday: covers Dec 14 to 20

    $this->artisan('stats:report --email')->expectsOutputToContain('Emailed the visit counts to stats@example.test')->assertSuccessful();

    Mail::assertSent(VisitStats::class, function (VisitStats $mail) {
        $text = $mail->render();

        return $mail->hasTo('stats@example.test')
            && $mail->envelope()->subject === 'State Nurseries: 2 page views last week'
            && str_contains($text, 'Tue Dec 15: 2')
            && str_contains($text, "Searches that found no plant (worth an alias or a new species):\n  1  monkey puzzle");
    });
});

it('prints the report when not emailing, and is scheduled for Mondays', function () {
    $this->artisan('stats:report')->expectsOutputToContain('Page views: 0')->assertSuccessful();

    $this->artisan('schedule:list')->expectsOutputToContain('stats:report --email')->assertSuccessful();
});

it('has a privacy page linked from every page', function () {
    $this->get('/privacy')->assertOk()->assertSee('no IP address, no cookie');
    $this->get('/')->assertSee(route('privacy'));
});
