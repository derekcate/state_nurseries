#!/usr/bin/env bash
#
# Deploy the committed, pushed state of `main` to Ionos.
# Run from the laptop:  ./deploy.sh
#
# Steps:
#   1. Safety checks: on main, nothing uncommitted, main pushed to GitHub.
#   2. Run the test suite.
#   3. Build CSS/JS (public/build is gitignored, and the server has no Node).
#   4. On the server: maintenance mode on, upload the build, git pull,
#      composer install, migrate, import the CSVs, rebuild caches,
#      maintenance mode off.
#   5. Check the live site answers.
#
# "jat-prod" is the SSH nickname in ~/.ssh/config on the laptop. It's the same
# Ionos account as job_application_tracker, so the same nickname and key work,
# and the server's host name isn't stored in the repo.

set -euo pipefail

SERVER="jat-prod"
APP_DIR="derek/sn"   # relative to the Ionos home folder
SITE_URL="https://statenurseries.cateenterprises.com"

cd "$(dirname "$0")"

step() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
fail() { printf '\n\033[1;31mDeploy stopped: %s\033[0m\n' "$*" >&2; exit 1; }

# Reuse one SSH connection for every step. It closes 60s after the script ends.
SSH_OPTS="-o ControlMaster=auto -o ControlPath=$HOME/.ssh/cm-%C -o ControlPersist=60"

# --- 1. Safety checks ------------------------------------------------------
step "Checking git"
[[ $(git branch --show-current) == main ]] || fail "not on the main branch."
[[ -z $(git status --porcelain) ]] || fail "there are uncommitted changes (see 'git status')."
git fetch --quiet origin
[[ $(git rev-parse HEAD) == $(git rev-parse origin/main) ]] \
    || fail "main differs from GitHub's main. Run 'git push' (or 'git pull') first."
echo "Deploying: $(git log -1 --format='%h %s')"

# --- 2. Tests --------------------------------------------------------------
step "Running tests"
php artisan test --compact || fail "tests failed."

# --- 3. Build assets -------------------------------------------------------
step "Building CSS and JavaScript"
if ! command -v npm >/dev/null; then
    # Scripts don't load ~/.bashrc, so load nvm by hand.
    export NVM_DIR="$HOME/.nvm"
    # shellcheck source=/dev/null
    . "$NVM_DIR/nvm.sh"
fi
npm run build

# --- 4. Server -------------------------------------------------------------
read -r -p $'\nTests passed and assets are built. Deploy to the live site now? [y/N] ' answer
[[ $answer =~ ^[Yy]$ ]] || fail "cancelled; nothing on the server was changed."

step "Connecting to the server"
# shellcheck disable=SC2086
ssh $SSH_OPTS "$SERVER" "cd $APP_DIR && php8.4-cli artisan down --retry=15" \
    || fail "couldn't connect, or 'artisan down' failed. The live site was not changed."

step "Uploading built assets"
rsync -az --delete -e "ssh $SSH_OPTS" public/build/ "$SERVER:$APP_DIR/public/build/" \
    || fail "upload failed. The site is still in maintenance mode: fix the problem and run ./deploy.sh again."

step "Updating code and data on the server"
# shellcheck disable=SC2086
ssh $SSH_OPTS "$SERVER" "bash -s" <<REMOTE || fail "a server step failed (see above). The site is still in maintenance mode: fix the problem and run ./deploy.sh again."
set -euo pipefail
cd $APP_DIR
git pull --ff-only
php8.4-cli ~/bin/composer.phar install --no-dev --optimize-autoloader --no-interaction
php8.4-cli artisan migrate --force
php8.4-cli artisan import:directory
php8.4-cli artisan optimize
php8.4-cli artisan up
REMOTE

# --- 5. Check --------------------------------------------------------------
step "Checking the live site"
status=$(curl -s -o /dev/null -w '%{http_code}' "$SITE_URL/")
[[ $status == 200 ]] || fail "$SITE_URL/ answered $status instead of 200."

printf '\n\033[1;32mDeployed %s. %s is up.\033[0m\n' "$(git log -1 --format=%h)" "$SITE_URL"
