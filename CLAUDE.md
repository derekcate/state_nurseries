# CLAUDE.md

State Nurseries: a public Laravel site indexing US state-run tree nurseries, searchable by plant species. Planned for https://statenurseries.cateenterprises.com. The plan, data model and phases are in [PLAN.md](PLAN.md); read it before starting a phase. Research on all 50 states is in [research/state_nurseries_notes.md](research/state_nurseries_notes.md).

## Working with Derek
- Derek is new to Linux and Laravel. Explain what each step does and check that it worked before moving on.
- Say what a `sudo` command will change before asking Derek to run it (sudo needs his password, so he runs those).
- Never ask for passwords in chat. Secrets go in the gitignored `.env`, which Derek edits himself.
- Get Derek's confirmation before starting each phase.

## Stack
- PHP 8.4, Laravel 13, Blade + Tailwind (no Livewire starter kit; visitors don't log in), Pest.
- MySQL 8.0 locally; **MariaDB 11.8** in production (`DB_CONNECTION=mariadb`). Use only SQL both support (no `RETURNING`, no FULLTEXT). Collation `utf8mb4_unicode_ci`, set explicitly.
- Enum-like fields are string columns backed by PHP enums, never MySQL `ENUM`.
- Curated data lives in CSV files under `data/` and is the source of truth; the database is rebuilt from them by import commands that are safe to run again.

## Commands
- `php artisan serve`: local site at http://localhost:8000. Run `npm run dev` alongside it while editing CSS, or `npm run build` once.
- `php artisan import:directory`: load `data/states.csv` and `data/nurseries.csv`. Safe to run again; imports nothing if a file has an error.
- `php artisan test`: full test suite (runs on the MySQL database `state_nurseries_test`). Run it before every commit and deploy.
- `vendor/bin/pint`: code formatting.

## Local environment (Ubuntu 24.04 laptop)
- MySQL 8.0.46 on 127.0.0.1. `root` uses `auth_socket` (`sudo mysql`). App DB `state_nurseries`, test DB `state_nurseries_test`, user `sn_app@localhost` (password in `.env`). Don't install MariaDB: it would replace MySQL, which job_application_tracker also uses.
- PHP 8.4.27, Composer at `/usr/local/bin/composer`, Node via nvm (`~/.nvm`).
- Repo: https://github.com/derekcate/state_nurseries

## Production: Ionos shared hosting
- Live at https://statenurseries.cateenterprises.com (first deployed 2026-12-07). App folder `~/derek/sn`; document root `/derek/sn/public`. Database is MariaDB 11.8 (`DB_CONNECTION=mariadb`), `QUEUE_CONNECTION=sync`.
- Deploy with `./deploy.sh` from the laptop: tests, build, upload `public/build`, `git pull`, composer install, migrate, `import:directory`, caches. It needs `main` committed and pushed. It reaches the server through the SSH nickname `jat-prod` (same Ionos account as job_application_tracker).
- The server pulls from GitHub with a read-only deploy key (`~/.ssh/sn_deploy`, SSH nickname `github-sn` on the server).
- Config is cached in production: after editing the server `.env`, run `php8.4-cli artisan config:cache` in `~/derek/sn`, or the change is ignored.

Same account and conventions as `~/git/job_application_tracker` (see its CLAUDE.md): over SSH, plain `php` is PHP 4.4.9, so always use `php8.4-cli`, including in cron and scripts; Composer is `php8.4-cli ~/bin/composer.phar`; there is no Node on the server, so build assets locally and rsync `public/build`; `public/.htaccess` needs `RewriteBase /`; code arrives by `git pull` with a read-only deploy key.

## Importers
Be polite to these small government sites: low request rates, an honest generic User-Agent (project name and site URL, no personal email), respect robots.txt, and at most weekly runs during a sale season.
