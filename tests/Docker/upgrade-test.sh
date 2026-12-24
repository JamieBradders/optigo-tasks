#!/usr/bin/env bash
#
# Proves that updating keeps everyone's data. It builds an old version from this repository, and two newer ones that only add migrations:
# one that works and one that fails. Then it moves an install between them through Docker Compose. The migrations exist only in the images,
# which it removes at the end along with the install and its data. Run it before every release.
#
# Usage: tests/Docker/upgrade-test.sh
# Set APP_PORT to use a port other than 18081.

set -euo pipefail

cd "$(dirname "$0")/../.."

export APP_PORT="${APP_PORT:-18081}"
# shellcheck source=tests/Docker/helpers.sh
source tests/Docker/helpers.sh

export COMPOSE_PROJECT_NAME=optigo-tasks-upgrade-test
export COMPOSE_FILE="compose.yaml:$work_dir/compose.override.yaml"
export COMPOSE_ENV_FILES=/dev/null
APP_SECRET_SEED="$(openssl rand -hex 32)"
export APP_SECRET_SEED
# compose.yaml insists on a key. The override below replaces it with the seed, as on Umbrel.
export APP_KEY=replaced
export VERSION=old
unset APP_URL APP_VERSION

image="$COMPOSE_PROJECT_NAME"

cat >"$work_dir/compose.override.yaml" <<YAML
services:
    web:
        image: $image:\${VERSION}
        pull_policy: never
        environment:
            APP_KEY: ''
            APP_SECRET_SEED: \${APP_SECRET_SEED}
YAML

remove_install() {
    docker compose down --volumes --remove-orphans >/dev/null 2>&1 || true
}

cleanup() {
    status=$?
    if [ "$status" -ne 0 ]; then
        echo '--- Container log ---'
        docker compose logs --no-color --tail 80 || true
    fi
    remove_install
    docker image rm "$image:old" "$image:new" "$image:broken" >/dev/null 2>&1 || true
    rm -rf "$work_dir"
    exit "$status"
}
trap cleanup EXIT

in_app() {
    docker compose exec --no-TTY web "$@"
}

# Run a command on the install's data in a container of its own, so that it also works while the app is stopped.
on_data() {
    docker compose --progress quiet run --rm --no-deps --no-TTY --entrypoint "$1" web "${@:2}"
}

# Expect the names of all the install's backups, one per line, to match a pattern. They are kept in $backups.
expect_backups() {
    backups="$(on_data sh -c 'mkdir -p /data/backups && ls /data/backups')"
    [[ "$backups" =~ ^$2$ ]] || fail "$1, but found: $backups"
    pass "$1"
}

# Build a version that adds the migrations in the given directory to the old one.
build_newer_version() {
    printf 'FROM %s:old\nCOPY --chown=www-data:www-data . database/migrations/\n' "$image" >"$work_dir/Dockerfile"
    docker build --quiet --tag "$image:$1" --file "$work_dir/Dockerfile" "$2" >/dev/null
}

write_migration() {
    echo "<?php return new class extends Illuminate\Database\Migrations\Migration { public function up(): void { $2 } };" >"$1"
}

start_version() {
    VERSION="$1"
    docker compose up --detach --wait
}

expect_query() {
    local found
    found="$(on_data php -r 'echo (new PDO("sqlite:/data/database.sqlite"))->query($argv[1])->fetchColumn();' "$3")"
    [ "$found" = "$2" ] || fail "$1: expected $2, got $found"
    pass "$1"
}

expect_test_table() {
    expect_query "$1" "$2" "SELECT count(*) FROM sqlite_master WHERE name = 'upgrade_test'"
}

# Go back to the old version, following the advice the app logs when an update fails.
go_back_to_old_version() {
    docker compose down
    VERSION=old
    on_data sh -c "rm -f /data/database.sqlite-journal && cp /data/backups/$1 /data/database.sqlite" || fail "the backup $1 can be restored"
    start_version old
}

expect_data_intact() {
    expect_status 'the board opens' 200 "$(request "$base_url/projects/GDN")"
    expect_body_contains 'the Project is there' 'Garden'
    expect_status 'the Task opens' 200 "$(request "$base_url/projects/GDN/tasks/1")"
    expect_body_contains 'the Task is there' 'Plant the tulips'
    expect_status 'the image opens' 200 "$(request "$base_url$image_path")"
    expect_downloaded 'the image is unchanged' "$work_dir/image.png"
}

echo '--- Building the versions ---'
remove_install
docker build --tag "$image:old" .
mkdir "$work_dir/new" "$work_dir/broken"
write_migration "$work_dir/new/2099_01_01_000000_create_upgrade_test_table.php" \
    'Illuminate\Support\Facades\Schema::create("upgrade_test", fn ($table) => $table->id());'
cp "$work_dir"/new/* "$work_dir/broken/"
write_migration "$work_dir/broken/2099_01_02_000000_fail.php" 'throw new RuntimeException("The update is broken.");'
build_newer_version new "$work_dir/new"
build_newer_version broken "$work_dir/broken"

echo '--- Setting up the old version ---'
start_version old
request "$base_url/register" >/dev/null
expect_status 'the first account can be created' 302 "$(register_account)"
create_project
create_task 'Plant the tulips'
write_png "$work_dir/image.png"
expect_status 'an image can be uploaded' 201 "$(upload_image "$work_dir/image.png")"
image_path="$(uploaded_image_path)"
turn_on_two_factor
expect_backups 'there are no backups before the first update' ''

cp "$cookies" "$work_dir/cookies-before-update"

echo '--- Updating ---'
start_version new
expect_status 'people stay signed in' 200 "$(request "$base_url/projects/create")"
expect_two_factor_sign_in_works
expect_data_intact
expect_test_table 'the migration ran' 1
docker compose restart
docker compose up --detach --wait
expect_query 'and ran only once, even after a restart' 1 "SELECT count(*) FROM migrations WHERE migration LIKE '2099%'"
expect_backups 'there is one backup' 'database-[0-9-]+\.sqlite'
create_task 'Added after the update'
expect_status 'the new version can be used' 200 "$(request "$base_url/projects/GDN/tasks/2")"

echo '--- Going back to the old version ---'
go_back_to_old_version "$backups"
# Signing in here would use up the code that the last sign-in needs, so this carries on from before the update instead.
cp "$work_dir/cookies-before-update" "$cookies"
expect_test_table 'the database is from before the update' 0
expect_data_intact
expect_status 'what was added after the update is gone' 404 "$(request "$base_url/projects/GDN/tasks/2")"

echo '--- Updating to a version that fails ---'
# shellcheck disable=SC2034 # Compose reads it.
VERSION=broken
docker compose up --detach
container="$(docker compose ps --all --quiet web)"
for _ in $(seq 240); do
    status="$(request --max-time 2 "$base_url/up" || true)"
    [ "$status" = 000 ] || fail "the app does not answer: got HTTP $status"
    restarts="$(docker inspect --format '{{.RestartCount}}' "$container")"
    [ "$restarts" -lt 2 ] || break
    sleep 0.25
done
[ "$restarts" -ge 2 ] || fail 'Docker restarts the failing version'
pass 'the app does not answer, even after Docker restarts it twice'
docker compose stop
[ "$(docker inspect --format '{{.State.ExitCode}}' "$container")" != 0 ] || fail 'the failing version exits with an error'
pass 'the failing version exits with an error'
docker compose logs --no-color >"$work_dir/log"
expect_log_contains 'the log says what failed' 'The update is broken.'
expect_backups 'the earlier backup is kept, with one of the unfinished update' \
    $'database-[0-9-]+\\.sqlite\ndatabase-[0-9-]+-unfinished-update\\.sqlite'
unfinished="$(tail -1 <<<"$backups")"
expect_log_contains 'the log says how to go back' "replace /data/database.sqlite with /data/backups/$unfinished"
expect_test_table 'the failed update had already changed the database' 1

echo '--- Going back after the failure ---'
go_back_to_old_version "$unfinished"
expect_test_table 'the database is from before the failed update' 0
expect_two_factor_sign_in_works
expect_data_intact

echo 'All checks passed.'
