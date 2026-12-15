#!/usr/bin/env bash
#
# Starts a throwaway E2E shop (tests/E2E/compose.yaml): builds the plugin zip, installs it with the
# support plugin, starts the fake ActiveCampaign server and a message worker.
#
#   bin/e2e-up.sh                 # Shopware 6.7.17.0 on http://localhost:8167
#   SHOPWARE_VERSION=6.6.10.33 HTTP_PORT=8166 FAKE_AC_PORT=8169 E2E_PROJECT=mvxe2e66 bin/e2e-up.sh
#
# Environment: SHOPWARE_VERSION, HTTP_PORT (8167), FAKE_AC_PORT (8168), E2E_PROJECT (mvxe2e),
# E2E_PLUGIN_DIR (unpacked plugin; built with shopware-cli when not set).
# Remove everything with bin/e2e-down.sh.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
export SHOPWARE_VERSION="${SHOPWARE_VERSION:-6.7.17.0}" HTTP_PORT="${HTTP_PORT:-8167}" FAKE_AC_PORT="${FAKE_AC_PORT:-8168}"
PROJECT="${E2E_PROJECT:-mvxe2e}"

if [[ -z "${E2E_PLUGIN_DIR:-}" ]]; then
    # Zip a copy of the tracked and new files (incl. uncommitted changes), not vendor/ or node_modules/.
    rm -rf "$ROOT/build/e2e"
    mkdir -p "$ROOT/build/e2e/source/MvxActiveCampaign"
    (cd "$ROOT" && git ls-files -co --exclude-standard | rsync -a --files-from=- . "$ROOT/build/e2e/source/MvxActiveCampaign")
    shopware-cli extension zip "$ROOT/build/e2e/source/MvxActiveCampaign" --disable-git --output-directory "$ROOT/build/e2e"
    unzip -q "$ROOT"/build/e2e/*.zip -d "$ROOT/build/e2e"
    E2E_PLUGIN_DIR="$ROOT/build/e2e/MvxActiveCampaign"
fi
export E2E_PLUGIN_DIR

compose() {
    docker compose -f "$ROOT/tests/E2E/compose.yaml" -p "$PROJECT" "$@"
}
shop() {
    compose exec -T shop bash -c "cd /var/www/html && $1"
}

compose up -d
printf 'Waiting for the shop'
ready=
for _ in $(seq 1 150); do
    if [[ "$(curl -s -m 5 -o /dev/null -w '%{http_code}' "http://localhost:${HTTP_PORT}/admin")" == 200 ]]; then
        ready=1
        break
    fi
    printf '.'
    sleep 2
done
echo
[[ -n "$ready" ]] || { compose logs --tail 50 shop; echo 'The shop did not start.' >&2; exit 1; }

# The dockware APP_SECRET is shorter than the 256 bits that the admin API token needs on 6.7.
shop "grep -q '^APP_SECRET=.\{64\}' .env.local 2>/dev/null || echo \"APP_SECRET=\$(openssl rand -hex 32)\" >> .env.local"
# Production mode: no debug toolbar over the storefront, as in a real shop.
shop "grep -q '^APP_ENV=prod' .env.local || echo 'APP_ENV=prod' >> .env.local"
shop "grep -q '^MVX_E2E_FAKE_AC_URL=' .env.local || echo 'MVX_E2E_FAKE_AC_URL=http://127.0.0.1:8080' >> .env.local"
shop "bin/console plugin:refresh -q && bin/console plugin:install -n --activate MvxActiveCampaign MvxActiveCampaignE2e"
shop "mysql -h127.0.0.1 -uroot -proot shopware -e \"UPDATE sales_channel_domain SET url = 'http://localhost:${HTTP_PORT}' WHERE url = 'http://localhost'\""
shop "bin/console cache:clear -q && bin/console assets:install -q && bin/console theme:compile -q"

# Fake ActiveCampaign (port 8080 in the container) and a worker for the plugin queues.
shop "pkill -f '[p]hp -S 0.0.0.0:8080' || true; pkill -f '[m]essenger:consume' || true"
compose exec -T -d shop bash -c 'MVX_FAKE_AC_STATE=/tmp/mvx-fake-ac.state php -S 0.0.0.0:8080 /opt/mvx-tests/E2E/fake-ac/router.php > /tmp/fake-ac.log 2>&1'
compose exec -T -d shop bash -c 'cd /var/www/html && bin/console messenger:consume activecampaign activecampaign_bulk async --time-limit=7200 > /tmp/worker.log 2>&1'

for _ in $(seq 1 20); do
    curl -fs -o /dev/null "http://localhost:${FAKE_AC_PORT}/__fake/state" && break
    sleep 1
done
echo "Shop: http://localhost:${HTTP_PORT}  fake ActiveCampaign: http://localhost:${FAKE_AC_PORT}"
