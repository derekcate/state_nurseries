# State Nurseries: project plan

## Goal

A public website that indexes state-run tree and plant nurseries in the US and lets visitors search by plant. Someone who types "loblolly pine" (or "Pinus taeda") should see every state nursery that sells it, with a link to the nursery's store, the stock type and the season.

Live address (planned): https://statenurseries.cateenterprises.com

## Current status (Dec 2026)

- **Done:** Research on all 50 states. See [research/state_nurseries_notes.md](research/state_nurseries_notes.md).
  - 30 states run a nursery that sells to the public or to landowners: 21 through an online store and 9 by form, phone or email.
  - 6 states have a state-linked option, such as conservation districts or another state's nursery.
  - 14 have none.
- **Done:** [data/states.csv](data/states.csv) (all 50 states) and [data/nurseries.csv](data/nurseries.csv) (the 30 nurseries), built from the research notes.
- **Done:** Plan review (2026-12-05). Decisions are recorded in the next section.
- **Done: Phase 1 (2026-12-07).** Live at https://statenurseries.cateenterprises.com: the home page, a page for each state and each nursery, loaded from the CSVs by `import:directory` and deployed with `./deploy.sh`.
- **Phase 2 done and deployed (2026-12-07):** 129 species and 386 aliases (USDA PLANTS names and symbols), plant lists for Kansas, West Texas and Virginia (142 listings, all matched), search at `/search`, and a page per plant at `/plants/<slug>`. The "loblolly pine" search works.
- **Phase 3 done (2026-12-08):** `catalog:fetch` reads store sites and writes the plant-list CSVs. Readers for 15 nurseries (Georgia, Idaho, Illinois, Iowa, Kansas, Maryland, Minnesota, Missouri, Montana, North Carolina, Ohio, Oklahoma, Tennessee, West Texas, Virginia): 869 listings.
- **Phase 4 done (2026-12-14):** weekly link check with email and visitor notices, the server scheduler, and the upkeep checklist. The first scheduled run (Monday 2026-12-14) emailed as expected.
- **Added 2026-12-10:** the All plants page (`/plants`, A to Z with type filters) and a tree favicon.
- **Phase 5 in progress (started 2026-12-17).**

## TODO

- **Missouri reader (Derek, when convenient):** follow the "next page" link instead of the five fixed list pages, so a sixth page isn't missed; skip plants with no order link.
- **Maryland's buyer rules (Derek):** does it sell for planting outside Maryland (and Delaware, which it serves)? Set `sells_out_of_state` (and `sells_to` if it lists states) in `data/nurseries.csv`.
- **Buyer rules still unknown:** Arkansas, Georgia, California, Nevada, New Jersey, North Dakota and New Hampshire (ships and out of state), and the out-of-state rule for Florida, Idaho, Illinois, Kentucky, Montana, Ohio, Oklahoma and Colorado. Their pages don't say; a phone call or email would settle it.
- **Arkansas and Kentucky:** robots.txt still answered 503 and 502 on 2026-12-17 (third try). Retry now and then; if it never works, the plant lists could be entered by hand from what Derek sees in his browser.

## Decisions (2026-12-05)

| Topic | Decision |
|---|---|
| Framework | **Laravel 13** with Blade, the same as job_application_tracker, but **without** the Livewire starter kit, because visitors don't log in. It already runs on the same Ionos account, and `deploy.sh` can be adapted from that project. |
| Local database | **MySQL 8.0** (already installed). Don't install MariaDB: on Ubuntu it replaces MySQL, which job_application_tracker uses, and Ubuntu's MariaDB is 10.11, not 11.8. |
| Production database | **MariaDB 11.8** on Ionos (`DB_CONNECTION=mariadb`). Use only SQL that both MySQL and MariaDB support. |
| Collation | Set **`utf8mb4_unicode_ci`** explicitly. MySQL 8's default (`utf8mb4_0900_ai_ci`) doesn't exist in MariaDB. |
| Search | A normalized alias column searched with `LIKE`. **No FULLTEXT:** it skips short words and stopwords, ranks differently on MySQL and MariaDB, and isn't needed for a few thousand rows. |
| Source of truth | Curated data (states, nurseries, species, aliases, hand-entered offerings) lives in **CSV files in git**. The database can always be rebuilt from them. |
| Scope | State-run nurseries only, for now. `operator_type` leaves room for conservation districts later. |
| Devices | **Phones first.** Most visitors to a public site will be on phones. |

## Stack

- PHP 8.4 and Laravel 13, Blade templates and Tailwind (built locally with Vite, since the server has no Node). Pest for tests.
- MySQL 8.0 locally, MariaDB 11.8 in production. Laravel migrations for schema changes.
- Secrets live in the gitignored `.env`; `.env.example` is committed as the template.
- Hosting: Ionos shared hosting, the same account as job_application_tracker. See that project's CLAUDE.md for server details (`php8.4-cli`, composer.phar, deploy keys, `RewriteBase /`, cron).

## Repository layout (planned)

Standard Laravel layout, plus:

```
data/          CSV source of truth: states.csv, nurseries.csv, species.csv,
               species_aliases.csv, offerings/<season>/<nursery-slug>.csv
research/      source notes and the original ChatGPT document
app/Console/Commands/   import commands, catalog importers, link checker
```

## Data model

```
state            code CHAR(2) PK, name, slug,
                 status (has_nursery | state_linked | none),
                 status_note TEXT, status_url
                 -- "No state nursery; Delaware buys through Maryland's" lives here,
                 -- not in fake nursery rows.

nursery          id, state_code -> state, name, slug, operator,
                 operator_type (state_agency | state_university | district | other),
                 sales_mode (online_store | form_phone),
                 store_url, info_url, phone, email,
                 eligibility TEXT            -- "Must be planted in Minnesota", "Must own 1+ acre in NM"
                 sells_out_of_state BOOL NULL, -- may it be planted outside the state? NULL: the nursery doesn't say
                 sells_to VARCHAR NULL       -- "CT MA NJ NY PA VT" when it sells to a list of states only
                 ships BOOL NULL,
                 conservation_only BOOL NULL,
                 min_order VARCHAR NULL      -- "300 seedlings", "$100"
                 ordering_season VARCHAR, notes TEXT, last_verified DATE

nursery_serves_state
                 nursery_id -> nursery, state_code -> state  (PK both)
                 -- Maryland's Ayton nursery also serves Delaware.

species          id, scientific_name (unique), common_name, slug (unique),
                 usda_symbol VARCHAR NULL unique   -- e.g. PITA, from USDA PLANTS
                 plant_type (conifer | hardwood | shrub | vine | grass | forb | other)
                 -- Hybrids and named cultivars that aren't really the base species
                 -- (hybrid poplar, Dunstan chestnut) get their own row.

species_alias    id, species_id -> species, name, name_normalized (indexed),
                 kind (common | scientific | trade | catalog)
                 -- NOT unique on name: "red cedar" is both Juniperus virginiana
                 -- and Thuja plicata. Search shows both.

offering         id, nursery_id -> nursery, species_id -> species,
                 season VARCHAR ('2026-27'), stock_type (bareroot | container | plug | seed | cutting),
                 size_or_age VARCHAR, bundle_size INT NULL,
                 price DECIMAL(12,2) NULL, price_unit (each | bundle) NULL,
                 in_stock BOOL NULL, raw_name VARCHAR, source_url,
                 checked_on DATE NULL           -- when a person last checked the catalog
                 imported_at DATETIME, import_run_id -> import_run NULL
                 -- imported_at changes on every deploy (import:all reloads the CSVs),
                 -- so pages show checked_on, never imported_at.
                 UNIQUE (nursery_id, season, raw_name, stock_type, size_or_age)

import_run       id, nursery_id -> nursery,
                 source_type (manual | shopify | woocommerce | pdf | html),
                 started_at, finished_at, rows_seen, rows_matched, notes

unmatched_name   id, nursery_id -> nursery, raw_name, first_seen,
                 resolved_species_id NULL
                 UNIQUE (nursery_id, raw_name)
```

Design notes:

- **Enum-like fields are string columns backed by PHP enums**, not MySQL `ENUM` (same convention as job_application_tracker).
- **Species are the search key.** All matching runs through `species_alias.name_normalized`: lowercase, punctuation stripped, and "Pine, Loblolly" turned into "loblolly pine." A catalog spelling that doesn't match goes into `unmatched_name` until someone links it once; that link becomes a new `catalog` alias.
- **Ambiguous names are never guessed.** If a raw name matches more than one species, the importer sends it to `unmatched_name`.
- **Seasons, not snapshots.** Nurseries sell seasonally, so offerings are keyed by season. The site shows the current or most recent season and labels anything older.
- **Re-imports are safe to repeat.** An import replaces one nursery's offerings for one season inside a single transaction.
- **Varieties:** keep the variety text ("improved loblolly") in `offering.raw_name` and link to the species. Real hybrids get their own species row (see above).
- **Prices:** store them with `price_unit`; show them only for the current season.

## Search

- One search box. Normalize the input the same way as `name_normalized`, then match with `LIKE 'term%'` and `LIKE '% term%'` (start of any word), across aliases, common names and scientific names.
- Results are grouped by species, then listed by nursery, with columns for state, store link, stock type, season, and badges for eligibility limits ("in-state only," "conservation use only," minimum order).
- Filters, added later: state, "sells to out-of-state buyers," stock type and plant type.
- Autocomplete from the alias table is a cheap win once the data exists.

## Getting the plant lists

The 30 nurseries publish their stock in a few different formats, so importers are built per format, not per nursery:

| Source type | Examples | Approach |
|---|---|---|
| Shopify | Kansas, West Texas | `/products.json` endpoint, so no HTML scraping |
| WooCommerce | Oklahoma (ag.ok.gov/shop); check Virginia | Store API or product listing pages |
| Other web stores | MN, KY, MD, IA, MO, TN, GA, FL, WI, NC (Turbify), ID, OH, AR, MT, NM, IL, NH | One small HTML parser each, or manual entry if the structure is awkward |
| PDF catalogs | CO, ND, NJ, NY, NV, WA, IN, HI, CA | Manual CSV entry each season, with PDF text extraction to speed it up |

**Sites that block Anthropic's crawlers.** Maryland (nursery.dnr.maryland.gov) and Missouri (mdc.mo.gov) list Anthropic's crawlers (ClaudeBot, anthropic-ai, Claude-Web) as disallowed in robots.txt. Claude must not fetch those sites. Their plant lists have to be entered by Derek. Whether the site's own importer (StateNurseriesBot, allowed by their `*` rules) may read them is Derek's decision for Phase 3.

Rules for importers:

- Be polite: low request rates, an honest User-Agent (a generic project name and the site URL, no personal email), and respect for robots.txt. These are small government sites.
- Run each source at most weekly during its sale season. Most catalogs change once a year.
- Import into the staging tables (`import_run`, raw names). Promote rows to `offering` only after species matching.
- Keep manual CSV entry as a first-class path, since some nurseries will never be worth automating.

## Phases

Get Derek's confirmation before starting each phase.

**Phase 0: Repo and research (done)**
- Research, seed CSV, this plan, git repo.

**Phase 1: Skeleton and directory (done 2026-12-07)**
- Ionos (Derek): subdomain `statenurseries.cateenterprises.com`, document root (e.g. `/derek/sn/public`), PHP 8.4, SSL certificate, a new MariaDB 11.8 database.
- Local: MySQL databases `state_nurseries` and `state_nurseries_test` and an app user (Derek types the password).
- New Laravel 13 app in this repo (Blade, Tailwind, Pest). Tests run on MySQL, like job_application_tracker.
- Migrations for all the tables above.
- `data/states.csv` (all 50 states with status and note) and `data/nurseries.csv` (the 30 nurseries, extended with operator, sales mode, eligibility, minimum order and so on from the research notes). An `import:directory` command loads both and can be run again safely.
- Pages: a home page with the state list, a state page and a nursery page. Each nursery page shows "last verified." The site footer has a "not affiliated with any state agency" note and a "report a correction" link.
- A GitHub deploy key, server `.env`, and `deploy.sh` adapted from job_application_tracker. Deploy to prove the pipeline works end to end.

**Phase 2: Species and search, with manual data (done, deployed 2026-12-07)**
- `data/species.csv`: 129 species. These are the species in the three catalogs plus about 25 other common state-nursery species. Names and symbols were checked against the USDA PLANTS API. Five have no USDA symbol (Afghan pine, Mexican sycamore, Oriental arborvitae, Chinese chestnut, hybrid chestnut).
- `data/species_aliases.csv`: other common names from USDA, older scientific names, and catalog misspellings (kind `catalog`, never shown to visitors). USDA's profile API doesn't return synonyms, so those were written by hand.
- Offerings from Kansas and West Texas (Shopify `products.json`) and Virginia (WooCommerce Store API), one request each, in `data/offerings/2026-27/`. Each row has a `scientific_name` hint taken from the catalog. Bundles, packs and supplies are left out. West Texas doesn't publish how many seedlings a price buys, so its rows have no bundle size or price unit.
- Maryland and Missouri were swapped out (robots.txt, see above). North Carolina and Iowa need HTML parsing and wait for Phase 3.
- `import:species`, `import:offerings` and `import:all` (which `deploy.sh` runs). Unmatched or ambiguous catalog names are skipped and listed; fix them with an alias.
- Search (`/search?q=`): any word in any alias starting with the term; species with listings first. Plant pages at `/plants/<slug>`. Nursery pages list their plants. Every result says how many nurseries have plant lists so far.

**Phase 3: Importers (in progress)**
- `php artisan catalog:fetch` runs on the laptop, never the server. It reads a store and rewrites `data/offerings/<season>/<slug>.csv`. Review with `git diff data/`, commit, deploy. Git stays the source of truth.
- **Politeness:** all requests go through `App\Catalog\PoliteClient`.
  - Each request uses the StateNurseriesBot User-Agent and checks robots.txt first (RFC 9309 rules, wildcards included). A robots.txt that answers 5xx means stay out.
  - There's a 1.5 s pause between requests to the same site, or the site's Crawl-delay if longer, and no retries.
  - **Monthly:** a nursery checked within 30 days is skipped (`--force` overrides). The record is the newest `checked_on` in its CSV.
  - `--cached` reuses pages from the last day while a reader is being written.
- **Readers** live in `app/Catalog/Nurseries/` and are listed in `config/catalog.php`:
  - Shopify `products.json`: Kansas, West Texas, Montana.
  - WooCommerce Store API: Virginia, Tennessee.
  - WooCommerce shop pages: Oklahoma (price and pack step from each product page).
  - HTML: Iowa (Shift4Shop, one request per product), North Carolina (Turbify, walks category pages to items), Georgia (k-eCommerce, price tiers per product; 5 s between requests after it answered 429), Minnesota (list pages with price-tier tables), Ohio (sitemap, then each page's JSON-LD; the "Load more" API is disallowed in robots.txt), Illinois (seed packets, priced per pound), Idaho (TouchNet, one page lists everything).
  - The first seven readers reproduce the Phase 2 hand-built files exactly.
  - Where a store's own Latin name is wrong, the reader has a `LATIN` override with a comment (Kansas, Oklahoma, Minnesota, Idaho).
- **Rules learned:**
  - A store marking everything unavailable is between sales, so availability is left blank rather than "sold out".
  - The same plant in two pack sizes is two listings, so `bundle_size` is part of the offering key (migration `add_bundle_size_to_offerings_natural_key`).
  - When the catalog gives a Latin name we don't know, a common-name match counts only if it is the same genus and species. Otherwise the row is held as "Latin name disagrees". This caught Montana's western serviceberry, golden currant and sandbar willow, which would otherwise have landed on eastern relatives.
  - Name matching finally tries dropping trailing words ("Fraser Fir Premium Family Plug + 2 Year" becomes "Fraser fir").
- Shopify throttles HTTP/1.1 bots (429), so the client uses HTTP/2.
- North Carolina's store link now points at store.turbify.net/nc-forestry/: buynctrees.com's own https certificate is for another domain.
- Tests use frozen Phase 2 plant lists in `tests/fixtures/offerings/`, so a monthly fetch doesn't break `deploy.sh`. One test checks that every row of the real files is imported or listed for review.
- **Hybrids:** "hybrid poplar" (`Populus hybrids`, also Montana's Prairie Sky poplar) and "hybrid willow" (`Salix hybrids`) are plant entries without a USDA symbol, added at Derek's request (2026-12-07).
- **Price tiers** (Georgia, Minnesota) become one listing per tier, with `size_or_age` like "100 to 999". Prices keep a third decimal when a store uses one (Georgia's bulk pines; migration `widen_offerings_price_to_three_decimals`).
- **Hybrid oak** (`Quercus hybrids`) joined the hybrids for Idaho's bur-English and bur-Gambel oaks (2026-12-08).
- **Not readable:** Maryland, Missouri, Wisconsin, New Hampshire, Arkansas, Kentucky and Florida for now. Reasons are in `config/catalog.php`.
- **Notes:**
  - Maryland and Missouri: Derek writes these readers, from starter files and [docs/writing-a-reader.md](docs/writing-a-reader.md). **Maryland is done** (2026-12-08, Derek): three category pages, names, prices and descriptions paired by order, Latin name and size from the "*Latin* | 1-year seedlings" line, a plant listed on two pages kept once. **Missouri is done** (2026-12-08, Derek): the store is on mdc12.mdc.mo.gov (no robots.txt there; 10 s between requests, matching mdc.mo.gov's Crawl-delay). Five list pages, then each plant's order page for its price tiers (10, 25 to 75, 100 or more; at least 10, then multiples of 25). Mixes are skipped.
  - USDA symbols added from memory on 2026-12-08 were checked on 2026-12-17: southern crabapple was wrong (MAAN, now MAAN3) and woolly rose mallow got HIMOL. `usda:fetch` now checks every symbol against USDA's name.
- **Review page** (`/review/unmatched`, laptop only: the route exists only when `APP_ENV` is local or testing, so the live site answers 404). It lists every held catalog name by nursery with the store's Latin name, why it was held, the closest plants and a ready-to-paste `species_aliases.csv` line for each. `import:offerings` rebuilds `unmatched_names` on every run (keeping `first_seen`), so fixed names drop off; a name an alias fixes before the next import shows "matches … now".

**Phase 4: Upkeep (done, 2026-12-14)**
- **Link checker** (`links:check`, weekly from the scheduler; `links:report` to view). Each nursery's store and info link goes through `PoliteClient::probe()`: our User-Agent, robots.txt, the usual pauses, any status returned, redirects followed one hop at a time so the final address is recorded. Results are in `link_checks`, one row per link.
  - Outcomes: works, redirects, broken (error status or no connection), not checked (robots.txt said no or couldn't be read; the site answered 401, 403 or 429, which firewalls send to bots, as California's and New Hampshire's do; or a certificate error that browsers may work around, as with Arkansas).
  - A link broken 2 checks in a row gets a notice next to it on the nursery page and state cards. A new address in nurseries.csv starts over.
  - Derek gets an email (`LINKS_NOTIFY_EMAIL`) only when something changes: newly flagged, working again, a new or changed redirect, newly not checkable. The first run reports every redirect and unchecked link at once.
- **Scheduler:** one crontab line on the server runs `schedule:run` every 15 minutes with `php8.4-cli`.
- **Upkeep checklist:** [docs/upkeep.md](docs/upkeep.md) (weekly link email, the monthly `catalog:fetch`, the July season change, occasional retries). Stores open at different times: Georgia and North Carolina in July; Kansas, Montana and Illinois in January or February.
- **Server setup (done by Derek, 2026-12-08):** Ionos mailbox, `MAIL_*` and `LINKS_NOTIFY_EMAIL` in the server `.env`, `config:cache`, a first `links:check` by hand, and the crontab line.

**Phase 5: Polish (in progress, 2026-12-17).** Derek approved all five parts, in this order:
1. **Plant pages for search engines (done 2026-12-17).** `usda:fetch` (laptop only) reads USDA PLANTS for each symbol into `data/usda_plants.csv`: USDA's name (warns if it differs from species.csv), native status, growth habit and the states it grows in. `import:species` loads it. Plant pages get a one-line summary ("a tree, native to the lower 48 states"), a "Where it grows" list linked to state pages, and a meta description. `/sitemap.xml` lists every page; `robots.txt` points to it.
2. **Filters (done 2026-12-17)** on plant pages and search results: "Where will you plant?" (a state), stock type, "Ships to you". The query string carries them (`?plant_in=ohio&stock=bareroot&ships=1`), so there are no cookies. `Nursery::sellsFor()` answers yes, no or unknown; unknown nurseries stay listed with "Ask before you order". Buyer rules for 26 nurseries were researched on 2026-12-17 (sources in the research notes); Maryland's out-of-state rule is Derek's to check.
3. **US map (done 2026-12-17)** on the home page: a tile map, one square per state, colored by status.
4. **Conservation-district sales (done 2026-12-18).** Derek chose one statewide link per state rather than listing districts one by one (Nebraska alone has 23 NRDs, Michigan 75 districts). `states.csv` has `district_sales_url` and `district_sales_note`; the state page shows them under "Conservation district sales", noting that district plants aren't in the plant search. 14 states have one: NE, VT, MS (pages about the sales), and WY, SD, MI, ME, OR, PA, CT, MA, UT, LA (district directories), and AK (the Fairbanks district). None found for AL, AZ, DE, RI, SC, WV (sources in the research notes). `links:check` watches these links too (`links:check state:nebraska` checks one). On the map and state list (2026-12-18, Derek's request), a no-nursery state with district sales gets its own teal "Conservation district sales" group (`State::listing()`), so it doesn't look like a dead end; state-linked states keep their yellow.
5. **Visit counts and a privacy page (done 2026-12-17).** The `CountVisit` middleware adds to daily totals in `visit_counts`: pages, referring sites, search terms and searches that found nothing. No IP addresses, cookies or browser details; bots aren't counted. `stats:report` prints the past week; the scheduler emails it Mondays at 11:30 UTC to `STATS_NOTIFY_EMAIL` (or `LINKS_NOTIFY_EMAIL`). Totals older than 400 days are deleted. `/privacy` explains it, linked from the footer.

## Open questions

- **Scope beyond state nurseries.** Should the site later include conservation-district and NRD sales (Nebraska, South Dakota, Wyoming), or other public nurseries? For now, state nurseries only.
- **Prices.** Stored with their unit; shown only for the current season. Revisit once real data is in.

## Settled questions

- **Hosting versions:** Ionos runs PHP 8.4 and MariaDB 11.8. JSON columns are fine. Avoid `RETURNING`: MariaDB has it but MySQL 8 doesn't, so it would fail locally.
