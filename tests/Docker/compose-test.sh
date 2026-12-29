#!/usr/bin/env bash
#
# Builds the production image and uses it as someone self-hosting OptiGo Tasks would: through Docker Compose and over HTTP. It works in a
# Compose project of its own, which it removes at the end along with its data.
#
# Usage: tests/Docker/compose-test.sh
# Set APP_PORT to use a port other than 18080.

set -euo pipefail

cd "$(dirname "$0")/../.."

export APP_PORT="${APP_PORT:-18080}"
# shellcheck source=tests/Docker/helpers.sh
source tests/Docker/helpers.sh

export COMPOSE_PROJECT_NAME=optigo-tasks-test
export COMPOSE_FILE=compose.yaml:compose.build.yaml
export COMPOSE_ENV_FILES=/dev/null
APP_KEY="base64:$(openssl rand -base64 32)"
export APP_KEY
unset APP_URL APP_VERSION MAIL_HOST MAIL_PORT MAIL_USERNAME MAIL_PASSWORD MAIL_FROM_ADDRESS MAIL_FROM_NAME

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

# Open the login page as it reaches the app when someone visits https://umbrel.local:8462 and a proxy passes the request on.
open_login_through_proxy() {
    curl --silent --dump-header "$work_dir/headers" --output "$work_dir/body" \
        --header 'X-Forwarded-Proto: https' --header 'X-Forwarded-Host: umbrel.local:8462' "$base_url/login"
}

# Open the page for a forgotten password as someone who is signed out, as it says whether email is on.
open_forgot_password() {
    curl --silent --output "$work_dir/body" "$base_url/forgot-password"
}

in_image() {
    docker compose run --rm --no-deps --no-TTY --entrypoint sh web -c "$1"
}

docker compose build --build-arg APP_VERSION=1.2.3
docker compose down --volumes --remove-orphans >/dev/null 2>&1

# What is in the image
[ "$(in_image 'echo "$(id -u):$(id -g)"')" = '1000:1000' ] || fail 'runs as user and group 1000'
pass 'runs as user and group 1000'

version="$(in_image 'cd /var/www/html && APP_VERSION=9.9.9 php artisan config:show app.version')"
[[ "$version" == *' 1.2.3'* ]] || fail "knows its version, whatever the environment says, but found: $version"
pass 'knows its version, whatever the environment says'

labels="$(docker image inspect optigo-tasks:local --format '{{index .Config.Labels "org.opencontainers.image.title"}} {{index .Config.Labels "org.opencontainers.image.version"}}')"
[ "$labels" = 'OptiGo Tasks 1.2.3' ] || fail "is labelled with its own name and version, but found: $labels"
pass 'is labelled with its own name and version'

unwanted="$(in_image 'cd /var/www/html && ls -d .env* .git .claude node_modules public/hot 2>/dev/null; find . -name "*.sqlite*" -not -path "./vendor/*"; find storage/app storage/logs storage/inertia-devtools -type f -not -name .gitignore 2>/dev/null; true')"
[ -z "$unwanted" ] || fail "leaves out private and development files, but found: $unwanted"
pass 'leaves out private and development files'

in_image "php -r 'exit(json_decode(file_get_contents(\"vendor/composer/installed.json\"))->dev === false ? 0 : 1);'" || fail 'leaves out development packages'
pass 'leaves out development packages'

# Page titles take the name from a variable set while building, or use the same name by default. The logo also contains the name, but not as an assignment.
in_image 'cat public/build/assets/app-*.js' >"$work_dir/bundle.js"
grep -qE '=["`]OptiGo Tasks["`]' "$work_dir/bundle.js" || fail 'page titles in the frontend say OptiGo Tasks'
pass 'page titles in the frontend say OptiGo Tasks'

# A fresh install
docker compose up --detach --wait
expect_status 'the health check passes' 200 "$(request "$base_url/up")"
expect_status 'a new install sends visitors to sign up' 302 "$(request "$base_url/")"
expect_body_contains 'at the right address' "$base_url/register"
expect_status 'the sign-up page opens' 200 "$(request "$base_url/register")"
grep -q '<title[^>]*>OptiGo Tasks</title>' "$work_dir/body" || fail 'the page is titled OptiGo Tasks'
pass 'the page is titled OptiGo Tasks'

asset="$(grep -oE '/build/assets/app-[^"]+\.js' "$work_dir/body" | head -1)"
expect_status 'the frontend loads' 200 "$(request "$base_url$asset")"

open_login_through_proxy
expect_body_contains 'a proxy that is not named is not trusted' "\"$base_url/build/assets/"
! grep -qi '^strict-transport-security' "$work_dir/headers" || fail 'the app does not force HTTPS on the whole hostname'
pass 'the app does not force HTTPS on the whole hostname'

expect_status 'the first account can be created over plain HTTP' 302 "$(register_account)"
expect_status 'and is signed in' 200 "$(request "$base_url/projects/create")"

create_project
create_task 'Plant the tulips'
expect_status 'the Task opens' 200 "$(request "$base_url/projects/GDN/tasks/1")"
expect_body_contains 'the Task is shown' 'Plant the tulips'

# Padded to just under the 10 MB limit.
write_png "$work_dir/image.png"
head -c 10400000 /dev/zero >>"$work_dir/image.png"
expect_status 'an image of nearly 10 MB can be uploaded' 201 "$(upload_image "$work_dir/image.png")"
image_path="$(uploaded_image_path)"

# Email
open_forgot_password
expect_body_contains 'email is off at first' '"emailIsOn":false'

# Restarting
docker compose stop
exit_code="$(docker inspect --format '{{.State.ExitCode}}' "$(docker compose ps --all --quiet web)")"
[ "$exit_code" = 0 ] || fail "the app stops by itself, without Docker killing it, but exited with $exit_code"
pass 'the app stops by itself, without Docker killing it'
docker compose down
MAIL_HOST=smtp.example.com docker compose up --detach --wait
expect_status 'the person is still signed in after down and up' 200 "$(request "$base_url/projects/GDN/tasks/1")"
expect_body_contains 'the Task survives down and up' 'Plant the tulips'
expect_status 'the image survives down and up' 200 "$(request "$base_url$image_path")"
expect_downloaded 'the image is unchanged' "$work_dir/image.png"

docker compose logs --no-color >"$work_dir/log"
expect_log_contains 'with half of the email settings, the log says which is missing' 'Email is off, because MAIL_FROM_ADDRESS is not set'
MAIL_HOST=smtp.example.com MAIL_FROM_ADDRESS=tasks@example.com docker compose up --detach --wait
open_forgot_password
expect_body_contains 'with a mail server and an address to send from, email is on' '"emailIsOn":true'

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

in_app() {
    docker exec "$seeded_install" "$@"
}

rm -f "$cookies"
seed="$(openssl rand -hex 32)"
start_seeded_install --env APP_SECRET_SEED="$seed"
in_app test -f bootstrap/cache/config.php || fail 'config is cached'
request "$base_url/register" >/dev/null
expect_status 'with only a seed, the first account can be created' 302 "$(register_account)"
turn_on_two_factor

start_seeded_install --env APP_SECRET_SEED="$seed"
expect_status 'the same seed keeps people signed in when the container is replaced' 200 "$(request "$base_url/projects/create")"

expect_two_factor_sign_in_works

# Locked out, with no email and no authenticator
rm -f "$cookies"
in_app php artisan optigo:reset-password "$email" --disable-two-factor >"$work_dir/output"
reset_link="$(grep -oE 'http[^[:space:]]+' "$work_dir/output" | head -1)"
expect_status 'the link from the recovery command opens' 200 "$(request "$reset_link")"
reset_token="${reset_link#*/reset-password/}"
password="Aa1!$(openssl rand -hex 16)"
expect_status 'a new password can be chosen' 302 "$(request "$base_url/reset-password" \
    --data-urlencode "token=${reset_token%%\?*}" --data-urlencode "email=$email" \
    --data-urlencode "password=$password" --data-urlencode "password_confirmation=$password")"
request "$base_url/login" --data-urlencode "email=$email" --data-urlencode "password=$password" >/dev/null
expect_status 'and signs the person in without a two-factor code' 200 "$(request "$base_url/projects/create")"

start_seeded_install --env APP_SECRET_SEED="$seed" --env TRUSTED_PROXIES='10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16'
open_login_through_proxy
expect_body_contains 'behind a named proxy, pages use the address the visitor opened' '"https://umbrel.local:8462/build/assets/'
grep -qiE '^set-cookie: .*session=.*; secure' "$work_dir/headers" || fail 'and the session cookie is secure'
pass 'and the session cookie is secure'

start_seeded_install
expect_status 'with neither a key nor a seed, pages do not open' 500 "$(request "$base_url/")"
docker logs "$seeded_install" >"$work_dir/log" 2>&1
expect_log_contains 'because the key is missing' 'MissingAppKeyException'

expect_refuses_to_start 'a data directory that cannot be written to stops the app' \
    --env APP_SECRET_SEED="$seed" --env DB_DATABASE=/readonly/database.sqlite --tmpfs /readonly:mode=0555
expect_log_contains 'the log says which directory' '/readonly cannot be written to'

echo 'All checks passed.'
