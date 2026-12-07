# State Nurseries

An index of US state-run tree and plant nurseries, with search by plant species ("who sells loblolly pine?").

- [PLAN.md](PLAN.md): project plan, data model and phases
- [data/states.csv](data/states.csv) and [data/nurseries.csv](data/nurseries.csv): all 50 states and the 30 state nurseries. These CSVs are the source of truth; `php artisan import:directory` loads them into the database.
- [data/species.csv](data/species.csv), [data/species_aliases.csv](data/species_aliases.csv) and [data/offerings/](data/offerings/): plants, their other names, and nursery plant lists by season. `php artisan import:all` loads everything.
- [research/state_nurseries_notes.md](research/state_nurseries_notes.md): status of all 50 states, sources and caveats

Stack: PHP 8.4 and Laravel 13; MySQL 8 locally, MariaDB 11.8 in production (Ionos).
