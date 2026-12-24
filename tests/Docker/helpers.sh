# Shared by the tests in this directory, which use the app over HTTP as a person would. Set APP_PORT before sourcing this file, and define
# in_app, which runs a command in the running container, before turning on two-factor authentication.
# shellcheck shell=bash

base_url="http://localhost:$APP_PORT"
work_dir="$(mktemp -d)"
cookies="$work_dir/cookies"
email='sam@example.com'
password="Aa1!$(openssl rand -hex 16)"

# Say where a test stopped when a command fails outside a check.
set -E
trap 'echo "✗ stopped at ${BASH_SOURCE[0]}:$LINENO" >&2' ERR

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

expect_log_contains() {
    grep -qF -- "$2" "$work_dir/log" || fail "$1"
    pass "$1"
}

expect_downloaded() {
    cmp -s "$work_dir/body" "$2" || fail "$1"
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

create_project() {
    expect_status 'a Project can be created' 302 "$(request "$base_url/projects" --data-urlencode 'name=Garden' --data-urlencode 'key=GDN')"
}

create_task() {
    expect_status 'a Task can be created' 302 "$(request "$base_url/projects/GDN/tasks" \
        --data-urlencode "title=$1" --data-urlencode 'status=todo')"
}

# Write a real 1x1 PNG to the given path.
write_png() {
    echo 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' | openssl base64 -d -A >"$1"
}

upload_image() {
    request "$base_url/projects/GDN/images" --header 'Accept: application/json' --form "image=@$1;type=image/png"
}

# Print the path of the image that was just uploaded.
uploaded_image_path() {
    sed -E 's/.*"url":"([^"]+)".*/\1/; s#\\/#/#g' "$work_dir/body"
}

# Print the code an authenticator app would show once turn_on_two_factor has set it up, or the one after it when given 1. Each code can only be used once.
two_factor_code() {
    in_app php -r 'require "vendor/autoload.php";
        echo (new PragmaRX\Google2FA\Google2FA)->oathTotp($argv[1], intdiv(time(), 30) + (int) $argv[2]);' "$two_factor_secret" "$1"
}

turn_on_two_factor() {
    request "$base_url/user/confirm-password" --data-urlencode "password=$password" >/dev/null
    request "$base_url/user/two-factor-authentication" --request POST >/dev/null
    request "$base_url/user/two-factor-secret-key" --header 'Accept: application/json' >/dev/null
    two_factor_secret="$(sed -E 's/.*"secretKey":"([^"]+)".*/\1/' "$work_dir/body")"
    expect_status 'two-factor authentication can be turned on' 200 "$(request "$base_url/user/confirmed-two-factor-authentication" \
        --header 'Accept: application/json' --data-urlencode "code=$(two_factor_code 0)")"
}

# Sign in on a new device, with the code after the one that turned two-factor authentication on.
expect_two_factor_sign_in_works() {
    rm -f "$cookies"
    request "$base_url/login" >/dev/null
    request "$base_url/login" --data-urlencode "email=$email" --data-urlencode "password=$password" >/dev/null
    expect_status 'signing in again needs a two-factor code' 302 "$(request "$base_url/projects/create")"
    request "$base_url/two-factor-challenge" --data-urlencode "code=$(two_factor_code 1)" >/dev/null
    expect_status 'and the authenticator still works' 200 "$(request "$base_url/projects/create")"
}
