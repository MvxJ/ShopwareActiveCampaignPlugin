#!/usr/bin/env bash
#
# Lifecycle smoke test: install, update, keep-user-data uninstall and full uninstall of the plugin
# in a running shop, asserting that a full uninstall leaves no plugin data behind.
#
# Run from the shop root (or set CONSOLE):
#   custom/plugins/MvxActiveCampaign/bin/lifecycle-smoke.sh
#
# Environment:
#   CONSOLE  console command of the shop          (default: bin/console)
#   MYSQL    mysql client command incl. database  (default: built from DATABASE_URL, else
#            "mysql -h127.0.0.1 -uroot shopware" with MYSQL_PWD=root)
set -euo pipefail

PLUGIN=MvxActiveCampaign
PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CONSOLE="${CONSOLE:-bin/console}"

if [[ -z "${MYSQL:-}" ]]; then
    if [[ -n "${DATABASE_URL:-}" ]]; then
        MYSQL="$(php -r '$u = parse_url($argv[1]);
            printf("mysql -h%s -P%d -u%s %s", $u["host"], $u["port"] ?? 3306, urldecode($u["user"]),
                ltrim($u["path"], "/"));' "$DATABASE_URL")"
        MYSQL_PWD="$(php -r 'echo urldecode(parse_url($argv[1])["pass"] ?? "");' "$DATABASE_URL")"
    else
        MYSQL="mysql -h127.0.0.1 -uroot shopware"
        MYSQL_PWD="${MYSQL_PWD:-root}"
    fi
    export MYSQL_PWD
fi

SEED_CONFIG_KEY="${PLUGIN}.config.lifecycleSmokeSeed"
SEED_TASK_CLASS='Mvx\\ActiveCampaign\\LifecycleSmokeSeedTask'

sql() {
    $MYSQL --batch --skip-column-names -e "$1"
}

step() {
    printf '\n==> %s\n' "$1"
}

fail() {
    printf '\nFAIL: %s\n' "$1" >&2
    exit 1
}

assert_count() {
    local expected="$1" query="$2" message="$3" actual
    actual="$(sql "$query")"
    [[ "$actual" == "$expected" ]] || fail "$message (expected $expected, got $actual)"
    printf '    ok: %s\n' "$message"
}

seed_config() {
    sql "INSERT INTO system_config (id, configuration_key, configuration_value, created_at)
         VALUES (UNHEX(REPLACE(UUID(), '-', '')), '${SEED_CONFIG_KEY}', '{\"_value\":\"seed\"}', NOW(3))"
}

# Shopware itself removes scheduled tasks whose class is not registered whenever plugins change state,
# so this row is seeded right before the full uninstall only.
seed_task() {
    sql "INSERT INTO scheduled_task (id, name, scheduled_task_class, run_interval, default_run_interval, status,
             next_execution_time, created_at)
         VALUES (UNHEX(REPLACE(UUID(), '-', '')), 'mvx_active_campaign.lifecycle_smoke_seed', '${SEED_TASK_CLASS}',
             3600, 3600, 'scheduled', NOW(3), NOW(3))"
}

# Messages of the plugin queues and a plugin message in the failure transport (JSON serializer headers).
seed_messages() {
    local queue
    for queue in activecampaign activecampaign_bulk failed; do
        sql "INSERT INTO messenger_messages (body, headers, queue_name, created_at, available_at)
             VALUES ('{}', CONCAT('{\"type\":\"Mvx', CHAR(92), CHAR(92), 'ActiveCampaign', CHAR(92), CHAR(92), 'Sync\"}'),
                 '${queue}', NOW(), NOW())"
    done
}

plugin_tables() {
    php -r 'require $argv[1]; echo implode(" ", Mvx\ActiveCampaign\Lifecycle\Uninstall\PluginTables::ALL);' \
        "${PLUGIN_DIR}/src/Lifecycle/Uninstall/PluginTables.php"
}

assert_seeds_remain() {
    assert_count 1 "SELECT COUNT(*) FROM system_config WHERE configuration_key = '${SEED_CONFIG_KEY}'" \
        'seeded configuration key is kept'
    assert_count 1 "SELECT COUNT(*) FROM flow WHERE event_name = 'mvx_active_campaign.form.double_opt_in'" \
        'form double opt-in flow exists once'
}

assert_clean() {
    assert_count 0 "SELECT COUNT(*) FROM system_config WHERE configuration_key LIKE '${PLUGIN}.%'" \
        'no plugin configuration left'
    assert_count 0 "SELECT COUNT(*) FROM scheduled_task WHERE scheduled_task_class LIKE 'Mvx\\\\\\\\ActiveCampaign\\\\\\\\%'" \
        'no plugin scheduled tasks left'
    assert_count 0 "SELECT COUNT(*) FROM migration WHERE class LIKE 'Mvx\\\\\\\\ActiveCampaign%'" \
        'no plugin migrations left'
    assert_count 0 "SELECT COUNT(*) FROM messenger_messages WHERE queue_name IN ('activecampaign', 'activecampaign_bulk')
        OR (queue_name = 'failed' AND headers LIKE '%Mvx%ActiveCampaign%')" 'no plugin messages left'

    assert_count 0 "SELECT COUNT(*) FROM mail_template_type WHERE technical_name = 'mvx_active_campaign_form_double_opt_in'" \
        'no form double opt-in mail template type left'
    assert_count 0 "SELECT COUNT(*) FROM flow WHERE event_name = 'mvx_active_campaign.form.double_opt_in'" \
        'no form double opt-in flow left'

    local table
    for table in $(plugin_tables); do
        assert_count 0 "SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema = DATABASE() AND table_name = '${table}'" "table ${table} dropped"
    done
}

step 'Refresh plugin list'
$CONSOLE plugin:refresh --quiet

installed="$(sql "SELECT installed_at IS NOT NULL FROM plugin WHERE name = '${PLUGIN}'")"
if [[ "$installed" == "1" ]]; then
    step 'Plugin is installed, removing it first'
    $CONSOLE plugin:uninstall "$PLUGIN"
fi

# Leftovers of an aborted earlier run
sql "DELETE FROM system_config WHERE configuration_key = '${SEED_CONFIG_KEY}'"
sql "DELETE FROM scheduled_task WHERE scheduled_task_class = '${SEED_TASK_CLASS}'"

step 'Install and activate'
$CONSOLE plugin:install --activate "$PLUGIN"
$CONSOLE cache:clear --quiet
seed_config

step 'Update'
$CONSOLE plugin:update "$PLUGIN"

step 'Status command'
$CONSOLE mvx-active-campaign:status

step 'Deactivate'
$CONSOLE plugin:deactivate "$PLUGIN"

step 'Uninstall keeping user data'
$CONSOLE plugin:uninstall --keep-user-data "$PLUGIN"
assert_seeds_remain

step 'Reinstall and activate'
$CONSOLE plugin:install --activate "$PLUGIN"
$CONSOLE cache:clear --quiet
assert_seeds_remain

step 'Full uninstall'
seed_task
seed_messages
$CONSOLE plugin:uninstall "$PLUGIN"
assert_clean

step 'Install and activate again'
$CONSOLE plugin:install --activate "$PLUGIN"
$CONSOLE cache:clear --quiet

printf '\nLifecycle smoke test passed.\n'
