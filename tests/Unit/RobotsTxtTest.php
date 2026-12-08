<?php

use App\Catalog\RobotsTxt;

it('uses the group for our agent instead of the * group', function () {
    $robots = RobotsTxt::parse("User-agent: *\nDisallow: /\n\nUser-agent: StateNurseriesBot\nDisallow: /private/\n", 'StateNurseriesBot');

    expect($robots->allows('/products.json'))->toBeTrue()
        ->and($robots->allows('/private/x'))->toBeFalse();
});

it('falls back to the * group', function () {
    $robots = RobotsTxt::parse("User-agent: ClaudeBot\nDisallow: /\n\nUser-agent: *\nDisallow: /cart\n", 'StateNurseriesBot');

    expect($robots->allows('/shop'))->toBeTrue()->and($robots->allows('/cart'))->toBeFalse();
});

it('lets the longest rule win and Allow win a tie', function () {
    $robots = RobotsTxt::parse("User-agent: *\nDisallow: /shop\nAllow: /shop/trees\nDisallow: /a\nAllow: /a\n", 'StateNurseriesBot');

    expect($robots->allows('/shop/trees/oak'))->toBeTrue()
        ->and($robots->allows('/shop/cart'))->toBeFalse()
        ->and($robots->allows('/a'))->toBeTrue();
});

it('understands * and $ wildcards', function () {
    // Oklahoma's rule: nothing with a query string.
    $robots = RobotsTxt::parse("User-agent: *\nDisallow: /*?\nDisallow: /*.pdf$\nCrawl-delay: 3\n", 'StateNurseriesBot');

    expect($robots->allows('/wp-json/wc/store/v1/products'))->toBeTrue()
        ->and($robots->allows('/wp-json/wc/store/v1/products?per_page=100'))->toBeFalse()
        ->and($robots->allows('/list.pdf'))->toBeFalse()
        ->and($robots->allows('/list.pdf.html'))->toBeTrue()
        ->and($robots->crawlDelay)->toBe(3.0);
});

it('treats an empty Disallow as allowing everything', function () {
    expect(RobotsTxt::parse("User-agent: *\nDisallow:\n", 'StateNurseriesBot')->allows('/'))->toBeTrue()
        ->and(RobotsTxt::disallowAll()->allows('/'))->toBeFalse()
        ->and(RobotsTxt::allowAll()->allows('/anything'))->toBeTrue();
});
