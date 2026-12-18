# Upkeep checklist

What keeps the site's plant lists and links current, and when.

## Every week (automatic)

The server checks every nursery's store and info links on Mondays at 11:00 UTC (`links:check`, run by the scheduler from the server's crontab). You get an email only when something changes:

- **broken 2 checks in a row:** visitors now see "This link didn't work when we checked it" next to the link.
- **works again:** the warning is gone.
- **redirects to …:** the link still works, but from a new address. If that's the nursery's new home, put the new address in `data/nurseries.csv`.
- **couldn't be checked:** its robots.txt said no or couldn't be read, or there was a certificate problem that browsers may work around.

To fix a link, change `store_url` or `info_url` in `data/nurseries.csv` (or a state's `district_sales_url` in `data/states.csv`), commit and deploy. A changed address starts with a clean record at the next check.

To see every result: `ssh jat-prod`, then `cd ~/derek/sn && php8.4-cli artisan links:report --all`. Without `--all` it lists only the problems.

At 11:30 a second email brings last week's visit counts: page views by day, the most viewed pages, sites that sent visitors, and searches. "Searches that found no plant" is worth reading: a misspelling or another common name can be added to `data/species_aliases.csv`, and a plant you don't have yet may be one to add. For other periods: `php8.4-cli artisan stats:report --days=30`.

## Every month (on the laptop, around the 6th)

1. `php artisan catalog:fetch --all`. Stores checked in the last 30 days are skipped, so running it twice does no harm.
2. `git diff data/offerings` and look over what changed. A store whose row count jumps or drops a lot may have changed its layout (Missouri's reader lists five pages by address, for example).
3. `php artisan import:all`, then `php artisan serve` and open http://localhost:8000/review/unmatched. Fix any names there.
4. `php artisan test`, commit, push, `./deploy.sh`.

## July: the new season

Seasons run July to June. From July 1, `catalog:fetch` writes to a new folder, `data/offerings/2027-28/`. Pages show each nursery's newest season, so a nursery moves to the new season as soon as its first fetch after July 1 is deployed.

- Run the monthly steps in early July. Stores that haven't opened yet usually show everything as unavailable, which the site displays as "availability unknown" rather than "sold out".
- In the fall, once every store has a file in the new folder, delete the old season's folder (`git rm -r data/offerings/2026-27`), commit and deploy.
- Read through `data/nurseries.csv` for dates that have passed: `ordering_season` notes like "Spring sales start January 4, 2027" need the new year. Update `last_verified` for rows you check.

## Now and then

- **Stores we can't read yet** (`config/catalog.php` explains each one): retry Arkansas and Kentucky, whose robots.txt answered with server errors. Florida needs a different approach, because its prices load by script.
- **USDA data:** after adding species, run `php artisan usda:fetch SYMBOL...` for the new symbols (or with none, for all, about 12 minutes), read its warnings about names that differ from species.csv, then `import:species`, `git diff data/`, commit and deploy.
