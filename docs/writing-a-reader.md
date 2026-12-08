# Writing a reader for Maryland or Missouri

Maryland's and Missouri's robots.txt don't allow Anthropic's crawlers, so Claude can't look at their pages. Derek writes these two readers. Claude can help with everything except the sites themselves: errors, PHP, tests, and showing a technique on another nursery's page.

The starting files are [app/Catalog/Nurseries/Maryland.php](../app/Catalog/Nurseries/Maryland.php) and [app/Catalog/Nurseries/Missouri.php](../app/Catalog/Nurseries/Missouri.php). They already do the general work: they fetch a page, loop over the products and build one row each. The `TODO` comments mark what depends on the site. [Idaho.php](../app/Catalog/Nurseries/Idaho.php) is a finished reader of the same kind, to compare against.

## 1. Check robots.txt

Open the site's robots.txt in your browser: https://nursery.dnr.maryland.gov/robots.txt or https://mdc.mo.gov/robots.txt.

- `User-agent: *` followed by `Disallow:` lines applies to every bot, ours included. Our bot must stay out of any path listed there.
- Lines under a named agent (`ClaudeBot`, `anthropic-ai` and so on) apply only to that agent.

If the page with the plants is disallowed for `*`, stop: that site can't have a reader. `catalog:fetch` checks robots.txt itself and refuses disallowed pages, but it's better to know before you start.

## 2. Find the page with the plants, and check the plants are in its HTML

1. Open the store and find the page that lists the plants, with prices. Note its address.
2. Press **Ctrl+U** to see the page source: the HTML as it arrived, which is what the reader gets.
3. Press **Ctrl+F** and search for a plant name and a price you can see on the page.
   - **Found:** good, the reader can read this page. Go on to step 3.
   - **Not found:** the page fills itself in with JavaScript after it loads, as Florida's does. Press **F12**, open the **Network** tab, choose **Fetch/XHR**, reload, and look for a request whose response holds the plants. Tell Claude what you find, and whether robots.txt allows that address: the reader would then use `$this->http->json()` instead.

Some stores spread plants over several pages ("Page 2", "Next"). Note how the address changes from page to page (`?page=2`, for example); the reader can loop over them later.

## 3. Find the selectors

A CSS selector names a part of the page: `li.product` means "an `<li>` with the class `product`", and `.price` means "anything with the class `price`".

1. Right-click a plant's name and choose **Inspect**. The developer tools open with that element highlighted.
2. Move up through the parent elements until one highlights the **whole product**: name, price and all. Note its tag and class, for example `<div class="card product">`, which becomes `div.card`. That's `PRODUCT`.
3. Inside it, note the element holding the name (`NAME`) and the one holding the price (`PRICE`).
4. Test them in the **Console** tab:

   ```js
   document.querySelectorAll('div.card').length                         // should equal the number of plants
   document.querySelector('div.card').querySelector('.price').textContent  // should show a price
   ```

5. Also look at how the store shows:
   - the Latin name (often in italics: `<i>` or `<em>`);
   - bareroot or container, and the size or age (`1-0`, `12-18"`);
   - the bundle size ("bundle of 25", "sold in lots of 10"), and whether the price is per seedling (`Each`) or per bundle (`Bundle`);
   - the wording for sold out ("Sold out", "Out of stock", "Unavailable").

## 4. Fill in the TODOs

Put the page address and the selectors into the constants at the top of the reader, then work through the other TODOs. If the whole store is one stock type, a fixed value is fine (Idaho uses `StockType::Container` for everything).

Leave out anything that isn't a single plant: packets of mixed species, wildlife packs, tools, gift cards.

## 5. Turn it on and try it

Add the reader to `sources` in [config/catalog.php](../config/catalog.php), plus a `use` line at the top, like the others:

```php
'maryland-ayton-state-tree-nursery' => Maryland::class,
'missouri-george-o-white-nursery' => Missouri::class,
```

Then try it, writing to a scratch folder rather than `data/`:

```bash
php artisan catalog:fetch maryland-ayton-state-tree-nursery --cached --dir=storage/app/try
```

- `--cached` keeps each page for a day, so trying again doesn't fetch it from the site again.
- `--dir=storage/app/try` writes `storage/app/try/2026-27/maryland-ayton-state-tree-nursery.csv`, which git ignores. Open it in a text editor or LibreOffice Calc and compare it with the store.
- Run the command again after each change to the reader. The site isn't asked again until the cache is a day old.

The command lists names that match no plant. Fix those as for the other stores, with an alias in `data/species_aliases.csv` or a new plant in `data/species.csv`. If the store's Latin name is wrong for one product, add a `LATIN` override, as in [Idaho.php](../app/Catalog/Nurseries/Idaho.php).

## 6. Make it real

```bash
php artisan catalog:fetch maryland-ayton-state-tree-nursery --cached   # writes data/offerings/2026-27/
php artisan import:all                                                 # then check /review/unmatched
php artisan test
vendor/bin/pint
git diff data/
```

Commit, push and run `./deploy.sh`. Each `catalog:fetch --all` from then on refreshes it monthly, like the others.

## Getting help from Claude

Paste the command's output or the error, and your reader's code: both are yours. Describe the site in your own words ("each plant is a table row, the price is in the third column"). Please don't paste the site's HTML: Claude stays off these two sites, and their pages too. Claude can also write a test for your reader once it works.
