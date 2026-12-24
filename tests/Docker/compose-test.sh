#!/usr/bin/env bash
#
# Builds the production image and uses it as someone self-hosting OptiGo Tasks would: through Docker Compose and over HTTP. It works in a
# Compose project of its own, which it removes at the end along with its data.
#
# Usage: tests/Docker/compose-test.sh
# Set APP_PORT to use a port other than 18080.

set -euo pipefail

cd "$(dirname "$0")/../.."

export COMPOSE_PROJECT_NAME=optigo-tasks-test
export COMPOSE_FILE=compose.yaml:compose.build.yaml
export COMPOSE_ENV_FILES=/dev/null
export APP_PORT="${APP_PORT:-18080}"
APP_KEY="base64:$(openssl rand -base64 32)"
export APP_KEY
unset APP_URL APP_VERSION

base_url="http://localhost:$APP_PORT"
work_dir="$(mktemp -d)"
cookies="$work_dir/cookies"
email='sam@example.com'
password="Aa1!$(openssl rand -hex 16)"

seeded_install=optigo-tasks-test-seeded

remove_seeded_install() {
    docker rm --force "$seeded_install" >/dev/null 2>&1 || true
    docker volume rm "$seeded_install" >/dev/null 2>&1 || true
}

cleanup() {
    status=$?
    if [ "$status" -ne 0 ]; then
        echo '--- Container log ---'
        docker compose logs --no-color --tail 60 || true
        docker logs --tail 60 "$seeded_install" 2>&1 || true
    fi
    docker compose down --volumes --remove-orphans >/dev/null 2>&1 || true
    remove_seeded_install
    rm -rf "$work_dir"
    exit "$status"
}
trap cleanup EXIT

pass() { echo "✓ $1"; }

fail() {
    echo "✗ $1" >&2
    exit 1
}

expect_status() {
    [ "$2" = "$3" ] || fail "$1: expected HTTP $2, got $3"
    pass "$1"
}

expect_body_contains() {
    grep -qF -- "$2" "$work_dir/body" || fail "$1"
    pass "$1"
}

# Make a request as a browser would, keeping cookies and sending the CSRF token. Prints the status; the body goes to $work_dir/body.
request() {
    local token
    token="$(awk '$6 == "XSRF-TOKEN" { print $7 }' "$cookies" 2>/dev/null | sed 's/%3D/=/g' || true)"
    curl --silent --output "$work_dir/body" --write-out '%{http_code}' --cookie "$cookies" --cookie-jar "$cookies" \
        --header "X-XSRF-TOKEN: $token" --header "Referer: $base_url/" "$@"
}

register_account() {
    request "$base_url/register" \
        --data-urlencode 'name=Sam Taylor' --data-urlencode "email=$email" \
        --data-urlencode "password=$password" --data-urlencode "password_confirmation=$password"
}

in_image() {
    docker compose run --rm --no-deps --no-TTY --entrypoint sh web -c "$1"
}

docker compose build
docker compose down --volumes --remove-orphans >/dev/null 2>&1

# What is in the image
[ "$(in_image 'echo "$(id -u):$(id -g)"')" = '1000:1000' ] || fail 'runs as user and group 1000'
pass 'runs as user and group 1000'

unwanted="$(in_image 'cd /var/www/html && ls -d .env* .git .claude node_modules public/hot 2>/dev/null; find . -name "*.sqlite*" -not -path "./vendor/*"; find storage/app storage/logs storage/inertia-devtools -type f -not -name .gitignore 2>/dev/null; true')"
[ -z "$unwanted" ] || fail "leaves out private and development files, but found: $unwanted"
pass 'leaves out private and development files'

in_image "php -r 'exit(json_decode(file_get_contents(\"vendor/composer/installed.json\"))->dev === false ? 0 : 1);'" || fail 'leaves out development packages'
pass 'leaves out development packages'

# Page titles take the name from a variable set while building. The logo also contains the name, but not as an assignment.
in_image 'cat public/build/assets/app-*.js' >"$work_dir/bundle.js"
grep -qE '=["`]OptiGo Tasks["`]' "$work_dir/bundle.js" || fail 'page titles in the frontend say OptiGo Tasks'
pass 'page titles in the frontend say OptiGo Tasks'

# A fresh install
docker compose up --detach --wait
expect_status 'the health check passes' 200 "$(request "$base_url/up")"
expect_status 'the welcome page opens' 200 "$(request "$base_url/")"
grep -q '<title[^>]*>OptiGo Tasks</title>' "$work_dir/body" || fail 'the page is titled OptiGo Tasks'
pass 'the page is titled OptiGo Tasks'

asset="$(grep -oE '/build/assets/app-[^"]+\.js' "$work_dir/body" | head -1)"
expect_status 'the frontend loads' 200 "$(request "$base_url$asset")"

expect_status 'the first account can be created over plain HTTP' 302 "$(register_account)"
expect_status 'and is signed in' 200 "$(request "$base_url/projects/create")"

request "$base_url/projects" --data-urlencode 'name=Garden' --data-urlencode 'key=GDN' >/dev/null
request "$base_url/projects/GDN/tasks" --data-urlencode 'title=Plant the tulips' --data-urlencode 'status=todo' >/dev/null
expect_status 'a Task can be created' 200 "$(request "$base_url/projects/GDN/tasks/1")"
expect_body_contains 'the Task is shown' 'Plant the tulips'

# A PNG just under the 10 MB limit: a real 1x1 image, padded.
echo 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' | openssl base64 -d -A >"$work_dir/image.png"
head -c 10400000 /dev/zero >>"$work_dir/image.png"
expect_status 'an image of nearly 10 MB can be uploaded' 201 "$(request "$base_url/projects/GDN/images" \
    --header 'Accept: application/json' --form "image=@$work_dir/image.png;type=image/png")"
image_path="$(sed -E 's/.*"url":"([^"]+)".*/\1/; s#\\/#/#g' "$work_dir/body")"

# Restarting
docker compose down
docker compose up --detach --wait
expect_status 'the person is still signed in after down and up' 200 "$(request "$base_url/projects/GDN/tasks/1")"
expect_body_contains 'the Task survives down and up' 'Plant the tulips'
expect_status 'the image survives down and up' 200 "$(request "$base_url$image_path")"
cmp -s "$work_dir/body" "$work_dir/image.png" || fail 'the image is unchanged'
pass 'the image is unchanged'

# Errors
docker compose exec --no-TTY web mv /data/database.sqlite /data/moved.sqlite
expect_status 'a broken install answers with an error' 500 "$(request "$base_url/")"
docker compose exec --no-TTY web mv /data/moved.sqlite /data/database.sqlite
docker compose logs --no-color >"$work_dir/log"
grep -q 'production.ERROR' "$work_dir/log" || fail "errors go to the container's log"
pass "errors go to the container's log"

# With a seed instead of a key, as on Umbrel
docker compose down --volumes >/dev/null 2>&1
remove_seeded_install

# Start a new container on the same data, with the given extra options, without waiting for it.
run_seeded_install() {
    docker rm --force "$seeded_install" >/dev/null 2>&1 || true
    docker run --detach --name "$seeded_install" --publish "$APP_PORT:8080" --volume "$seeded_install:/data" \
        --env APP_URL="$base_url" --env DB_CONNECTION=sqlite --env DB_DATABASE=/data/database.sqlite \
        --env QUEUE_CONNECTION=sync --env AUTORUN_ENABLED=true "$@" optigo-tasks:local >/dev/null
}

# Wait until the part of the container's state given as a Docker template has the given value.
wait_for_state() {
    for _ in $(seq 60); do
        [ "$(docker inspect --format "$1" "$seeded_install")" != "$2" ] || return 0
        sleep 1
    done
    return 1
}

start_seeded_install() {
    run_seeded_install "$@"
    wait_for_state '{{.State.Health.Status}}' healthy || fail 'the install with a seed becomes healthy'
}

# Start it with something wrong, and expect it to stop by itself. Its log goes to $work_dir/log.
expect_refuses_to_start() {
    local description="$1"
    shift
    run_seeded_install "$@"
    wait_for_state '{{.State.Status}}' exited || fail "$description"
    [ "$(docker inspect --format '{{.State.ExitCode}}' "$seeded_install")" != 0 ] || fail "$description: exited without an error"
    docker logs "$seeded_install" >"$work_dir/log" 2>&1
    pass "$description"
}

expect_log_contains() {
    grep -qF -- "$2" "$work_dir/log" || fail "$1"
    pass "$1"
}

# List the backups in the install's data, one per line.
backups() {
    docker run --rm --volume "$seeded_install:/data" --entrypoint sh optigo-tasks:local -c 'ls /data/backups 2>/dev/null || true'
}

expect_backups_match() {
    local found
    found="$(backups)"
    [[ "$found" =~ ^$2$ ]] || fail "$1, but found: $found"
    pass "$1"
}

# Write a migration to $work_dir/$1.php that runs the PHP in $2.
write_migration() {
    echo "<?php return new class extends Illuminate\Database\Migrations\Migration { public function up(): void { $2 } };" >"$work_dir/$1.php"
    chmod 644 "$work_dir/$1.php"
}

rm -f "$cookies"
seed="$(openssl rand -hex 32)"
start_seeded_install --env APP_SECRET_SEED="$seed"
docker exec "$seeded_install" test -f bootstrap/cache/config.php || fail 'config is cached'
request "$base_url/register" >/dev/null
expect_status 'with only a seed, the first account can be created' 302 "$(register_account)"
request "$base_url/user/confirm-password" --data-urlencode "password=$password" >/dev/null
request "$base_url/user/two-factor-authentication" --request POST >/dev/null
request "$base_url/user/two-factor-secret-key" --header 'Accept: application/json' >/dev/null
two_factor_secret="$(sed -E 's/.*"secretKey":"([^"]+)".*/\1/' "$work_dir/body")"

# Print the code an authenticator app would show, or the one after it when given 1. Each code can only be used once.
two_factor_code() {
    docker exec "$seeded_install" php -r 'require "vendor/autoload.php";
        echo (new PragmaRX\Google2FA\Google2FA)->oathTotp($argv[1], intdiv(time(), 30) + (int) $argv[2]);' "$two_factor_secret" "$1"
}

expect_status 'and two-factor authentication can be turned on' 200 "$(request "$base_url/user/confirmed-two-factor-authentication" \
    --header 'Accept: application/json' --data-urlencode "code=$(two_factor_code 0)")"

start_seeded_install --env APP_SECRET_SEED="$seed"
expect_status 'the same seed keeps people signed in after an update' 200 "$(request "$base_url/projects/create")"

rm -f "$cookies"
request "$base_url/login" >/dev/null
request "$base_url/login" --data-urlencode "email=$email" --data-urlencode "password=$password" >/dev/null
expect_status 'signing in again needs a two-factor code' 302 "$(request "$base_url/projects/create")"
request "$base_url/two-factor-challenge" --data-urlencode "code=$(two_factor_code 1)" >/dev/null
expect_status 'and an authenticator set up before the update still works' 200 "$(request "$base_url/projects/create")"

start_seeded_install
expect_status 'with neither a key nor a seed, pages do not open' 500 "$(request "$base_url/")"
docker logs "$seeded_install" >"$work_dir/log" 2>&1
grep -q 'MissingAppKeyException' "$work_dir/log" || fail 'because the key is missing'
pass 'because the key is missing'

# Updating, imitated by adding a migration to the image
migration=/var/www/html/database/migrations/2099_01_01_000000_update.php
[ -z "$(backups)" ] || fail 'starting and restarting one version makes no backups'
pass 'starting and restarting one version makes no backups'

write_migration broken 'throw new RuntimeException("The update is broken.");'
expect_refuses_to_start 'an update that fails stops the app' \
    --env APP_SECRET_SEED="$seed" --volume "$work_dir/broken.php:$migration:ro"
expect_log_contains 'the log says what failed' 'The update is broken.'
expect_log_contains 'and where the backup is' '/data/backups/database-'
expect_refuses_to_start 'it stops again when restarted' \
    --env APP_SECRET_SEED="$seed" --volume "$work_dir/broken.php:$migration:ro"
expect_backups_match 'only the backup from before the first try is kept' 'database-[0-9-]+-unfinished-update\.sqlite'

write_migration working 'Illuminate\Support\Facades\Schema::create("update_test", fn ($table) => $table->id());'
start_seeded_install --env APP_SECRET_SEED="$seed" --volume "$work_dir/working.php:$migration:ro"
expect_status 'a working update keeps people signed in' 200 "$(request "$base_url/projects/create")"
expect_backups_match 'and its backup is kept' 'database-[0-9-]+\.sqlite'

expect_refuses_to_start 'a data directory that cannot be written to stops the app' \
    --env APP_SECRET_SEED="$seed" --env DB_DATABASE=/readonly/database.sqlite --tmpfs /readonly:mode=0555
expect_log_contains 'the log says which directory' '/readonly cannot be written to'

echo 'All checks passed.'
