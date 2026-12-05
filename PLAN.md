# State Nurseries: project plan

## Goal

A public website that indexes state-run tree and plant nurseries in the US and lets visitors search by plant. Someone who types "loblolly pine" (or "Pinus taeda") should see every state nursery that sells it, with a link to the nursery's store, the stock type and the season.

## Current status (Dec 2026)

- **Done:** Research on all 50 states. See [research/state_nurseries_notes.md](research/state_nurseries_notes.md).
  - 30 states run a nursery that sells to the public or to landowners: 21 through an online store and 9 by form, phone or email.
  - 6 states have a state-linked option, such as conservation districts or another state's nursery.
  - 14 have none.
- **Done:** Seed list of the 30 nursery states with store links: [data/state_nurseries.csv](data/state_nurseries.csv).
- **Next:** Phase 1 below, on the Linux dev laptop.

## Stack

This setup mirrors the production web host:

- Linux, PHP 8.x and MariaDB 10.6+.
- Plain PHP with PDO and prepared statements. No framework, so it deploys to ordinary shared hosting. Composer only if a library earns its place, such as a PDF text extractor.
- Schema changes as numbered SQL migration files, applied in order.
- Config (DB credentials) in `config/config.local.php`, which git ignores. A committed `config/config.example.php` shows the keys.

## Repository layout (planned)

```
public/        web root: index.php, search.php, nursery.php, species.php, assets/
src/           shared PHP: db connection, queries, view helpers
sql/           001_schema.sql, 002_seed_states.sql, ...
scripts/       PHP CLI tools: CSV import, catalog importers, link checker
data/          seed CSVs (nurseries, species, offerings)
research/      source notes and the original ChatGPT document
config/        config.example.php (committed), config.local.php (ignored)
```

## Data model

```
state            code CHAR(2) PK, name

nursery          id, state_code -> state, name, operator, operator_type
                 (state_agency | state_university | district | other),
                 sales_mode (online_store | form_phone | state_linked | none),
                 store_url, info_url, phone, email,
                 in_state_only BOOL NULL, ships BOOL NULL,
                 ordering_season VARCHAR, notes TEXT, last_verified DATE

species          id, scientific_name (unique), common_name, slug,
                 plant_type (conifer | hardwood | shrub | vine | grass | forb | other)

species_alias    id, species_id -> species, name, kind (common | scientific | trade)
                 -- "loblolly pine", "Pinus taeda", "old-field pine" all resolve
                 -- to one species. Catalog spellings go here as well.

offering         id, nursery_id -> nursery, species_id -> species,
                 season VARCHAR ('2026-27'), stock_type (bareroot | container | plug | seed),
                 size_or_age VARCHAR, bundle_size INT, price DECIMAL NULL,
                 in_stock BOOL NULL, raw_name VARCHAR, source_url,
                 imported_at DATETIME, import_run_id -> import_run

import_run       id, nursery_id, source_type (manual | shopify | woocommerce | pdf | html),
                 started_at, finished_at, rows_seen, rows_matched, notes

unmatched_name   id, nursery_id, raw_name, first_seen, resolved_species_id NULL
                 -- catalog names that didn't match an alias wait here for review
```

Design notes:

- **Species are the search key.** All matching runs through `species_alias`, so variants like "Pine, Loblolly" and "Loblolly Pine (improved)" map to one species. New raw names go into `unmatched_name` until someone links them once.
- **Seasons, not snapshots.** Nurseries sell seasonally, so offerings are keyed by season. The site shows the current or most recent season and labels anything older.
- **States with no nursery stay in the database** (`sales_mode = none`, or `state_linked`). That way the state page can say "no state nursery; try X."
- **Varieties:** the catalogs include things like "improved loblolly" and "Chinese chestnut, Dunstan." Keep the variety text in `offering.raw_name` and still link the offering to the base species.

## Search

- One search box. Matching runs against `species.common_name`, `species.scientific_name` and `species_alias.name`.
- Use a MariaDB `FULLTEXT` index on the alias names. Fall back to `LIKE 'term%'` for very short or partial input ("oak", "pin").
- Results are grouped by species, then listed by nursery, with columns for state, store link, stock type and season.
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

Rules for importers:

- Be polite: low request rates, an honest User-Agent, and respect for robots.txt. These are small government sites.
- Run each source at most weekly during its sale season. Most catalogs change once a year.
- Import into the staging tables (`import_run`, raw names). Promote rows to `offering` only after species matching.
- Keep manual CSV entry as a first-class path, since some nurseries will never be worth automating.

## Phases

**Phase 0: Repo and research (done)**
- Research, seed CSV, this plan, git repo.

**Phase 1: Skeleton and directory (MVP, no plant data yet)**
- Dev environment on the Linux laptop: PHP, MariaDB, local vhost or `php -S`.
- `sql/001_schema.sql` with all the tables above, plus a seed for the 50 states.
- `scripts/import_nurseries.php` loads `data/state_nurseries.csv`. Extend the CSV with columns for sales_mode, operator, notes and so on, taken from the research notes, and include all 50 states.
- Pages: a home page with the state list and the nursery directory, plus a nursery detail page.
- Deploy to the host to prove the pipeline works end to end.

**Phase 2: Species and search, with manual data**
- Seed `species` and `species_alias` with about 150 common conservation species. Start from the species that appear across the catalogs.
- Hand-enter offerings for 3–5 nurseries with easy catalogs (e.g., Virginia, North Carolina, Missouri, Maryland, Iowa) as CSV in `data/offerings/`.
- Build the search page and species page. This is the "loblolly pine" milestone.

**Phase 3: Importers**
- Write the Shopify importer first (Kansas, West Texas), then WooCommerce, then HTML parsers for the large stores.
- Add an admin page (password-protected) or a CLI to resolve `unmatched_name` entries.

**Phase 4: Upkeep**
- A link checker (cron) that records HTTP status and redirects and flags nurseries whose store URL broke. Several URLs already redirect: buynctrees.com goes to Turbify, the Arkansas store link goes to mip.agri.arkansas.gov, and INForestryX.com goes to a dead site.
- Show "last verified" dates on nursery pages.
- A seasonal refresh checklist: most stores open between July and October.

**Phase 5: Polish**
- A US map on the home page, plus filters.
- Species pages with a short description and native range. These matter for SEO, because "where to buy loblolly pine seedlings" is the query people actually type.
- Optional: list conservation-district sales for states with no nursery.

## Open questions

- **Scope beyond state nurseries.** Should the site include conservation-district and NRD sales (Nebraska, South Dakota, Wyoming), or other public nurseries? Start with state nurseries only and leave room in `operator_type`.
- **Prices.** Show them, or only show availability? Prices change every season and go stale fast. Store them, but consider showing them only for the current season.
- **Residency limits.** Many nurseries sell only to in-state buyers or only for conservation use. Show these as badges so out-of-state visitors aren't misled.
- **Hosting versions.** Confirm the host's PHP and MariaDB versions before using newer features (e.g., JSON columns, `RETURNING`).
