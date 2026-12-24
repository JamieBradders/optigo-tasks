# Plan: package this Laravel app for Docker and Umbrel

## Goal

Make this app installable on home servers from one public, multi-architecture Docker image, used in two ways:

1. A generic `compose.yaml` for anyone running Docker.
2. An Umbrel package, distributed first through our own community app store repository.

Users must be able to install, set up and update the app without SSH, terminal commands or editing files on Umbrel.

Local development stays on Laravel Herd. Do **not** install Laravel Sail or change the Herd workflow.

## Milestones

1. **Running on the owner's Umbrel**, starting at version `0.1.0`: phases 1 to 5 and 7, except the automated store pull request in phase 4. The tickets are in `docs/tickets/umbrel`.
2. **Public release**: phase 6, opening the source repository, and automated store pull requests.

## Decisions

| Topic                           | Decision                                                                                                              |
| ------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| Database, queue, scheduler      | SQLite, `QUEUE_CONNECTION=sync`, no worker and no scheduler                                                           |
| Encryption key                  | Derived from Umbrel's seed when `APP_KEY` is not set. See ADR 0003                                                    |
| First user                      | Keep the existing registration, which closes after the first account. No setup screen and no administrator (ADR 0001) |
| Umbrel login                    | On by default. Owners can turn it off in the app's settings                                                           |
| HTTPS                           | Umbrel opens the app over HTTPS and needs umbrelOS 2.0 or later. Plain Docker works over HTTP                         |
| Passkeys                        | Shown only where they can work. Password and two-factor login work everywhere                                         |
| Email                           | Not supported yet: messages go to the log. Backlog ticket 51                                                          |
| Password recovery without email | Not in either milestone. Backlog ticket 52                                                                            |
| Building the image              | GitHub Actions, when the owner pushes a version tag                                                                   |
| Licence                         | AGPL-3.0                                                                                                              |
| Contributions                   | Issues are open to everyone. Pull requests are limited to collaborators, through GitHub's repository settings         |
| Source repository               | Private until milestone 2. The image and store repository are public, and the image contains the PHP source           |

Must be finished before the first release: ticket 18 (saved text turning into formatting), ticket 27 (PHPStan errors, which fail CI) and ticket 65 (numbered lists changing each time they are saved).

Can follow in a later update, because the owner is the only person using the app at first: ticket 19 (simultaneous changes and SQLite locking), ticket 55 (simultaneous first registrations) and ticket 57 (the app's name). Finish 19 and 55 before anyone else uses the app.

## Project values

| Placeholder   | Meaning                                           | Value                                             |
| ------------- | ------------------------------------------------- | ------------------------------------------------- |
| `APP_NAME`    | Display name                                      | OptiGo Tasks                                      |
| `IMAGE`       | Image name                                        | `ghcr.io/jamiebradders/optigo-tasks`              |
| `STORE_REPO`  | Umbrel store repository, already public           | `JamieBradders/optigo-umbrel-community-app-store` |
| `STORE_ID`    | Store prefix                                      | `optigo`                                          |
| `APP_ID`      | Permanent after first release                     | `optigo-tasks`                                    |
| `UMBREL_PORT` | Not used in Umbrel's official store on 2026-12-24 | `8462`                                            |

## Working rules

- The owner makes every commit and push. Leave work uncommitted, with the test suite passing.
- Write tests before the functionality they cover.
- Do not commit, push, tag, publish an image, change repository visibility or modify `STORE_REPO` on GitHub without asking.
- Never commit secrets, `.env` files, databases or generated keys.
- Files below are starting points, not verified code. Adapt them to this app, and check the current docs where marked **Verify**.
- Do not add Redis, MySQL, Horizon or similar unless the audit shows that the app needs them.
- Never edit or delete an existing migration if the app has already been released.

---

## Phase 0: Audit (done 2026-12-24)

- Laravel 13. CI uses PHP 8.4 and Node 22. No PHP extension beyond the base image's set was identified; confirm when the image is first built.
- The migrations and raw SQL are SQLite-compatible. There are no queued jobs, scheduled tasks, Redis or websockets.
- Uploads go to the `local` disk under `storage/app`. The app limit is 10 MB, below the base image's 100 MB.
- The build writes to `public/build`. Wayfinder runs `php artisan` during the build and its output is not in git, so **the build needs PHP as well as Node**. `VITE_APP_NAME` is baked in.
- There are no `env()` calls outside `config/`, forced HTTPS or secure-only cookies. `/up` exists.
- Passkeys accept only the origin in `APP_URL`, and browsers allow them only over HTTPS or on localhost.
- No `.env`, database or key files, or matches for common secret patterns, were found in git history.
- There is no README. PHPStan reports five errors (ticket 27).

---

## Phase 1: Make the app ready for self-hosting

### 1.1 Application key

Each installation needs its own stable key. Umbrel provides a stable `APP_SEED`, which we pass in as `APP_SECRET_SEED`. In `config/app.php`:

```php
'key' => env('APP_KEY') ?: (env('APP_SECRET_SEED')
    ? 'base64:'.base64_encode(hash('sha256', env('APP_SECRET_SEED'), true))
    : null),
```

This assumes the AES-256 cipher. An explicit `APP_KEY` always wins. Add tests for: explicit key, derived key, same seed gives same key, and neither set. Keep `APP_PREVIOUS_KEYS` working.

### 1.2 HTTP and proxies

- The app must work over plain HTTP on a custom port, such as `http://umbrel.local:1234`.
- Do not force HTTPS. `SESSION_SECURE_COOKIE` must not default to `true`.
- Make trusted proxies configurable with `TRUSTED_PROXIES` and trust none by default. Laravel 13's `TrustProxies` middleware falls back to `config('trustedproxy.proxies')`, which works with cached config.
- The base image sends an HSTS header, which would push every other app on the same hostname to HTTPS for a year. The image removes it and leaves the choice to the proxy.
- Umbrel's gateway ends HTTPS and sends `X-Forwarded-Proto`, `X-Forwarded-Host` and `X-Forwarded-For`. It replaces any sent by the client, so a tunnel should connect to the app's Umbrel port over HTTPS. It passes on the visitor's own `X-Forwarded-Port` and `X-Forwarded-Prefix`, so the app does not trust those two.
- Hide passkey sign-in and registration when the browser cannot use them, or when the page's origin differs from `APP_URL`.

### 1.3 First-run setup

The welcome page and registration already handle a fresh install, and registration closes once a user exists. Keep both. The only change is to make sure that two simultaneous first registrations cannot both succeed. The owner plans to improve onboarding later.

### 1.4 SQLite

Ticket 19 covers this. Set a busy timeout and WAL journal mode through the SQLite connection config, so simultaneous requests wait instead of failing. Run all migrations against an empty SQLite database.

**Done when:** tests pass, `php artisan optimize` succeeds, the app still works in Herd, and migrations run cleanly on empty SQLite. Run `php artisan optimize:clear` afterwards.

---

## Phase 2: Production image

> Built in ticket 58. The files in the repository replace the samples below.

### 2.1 `.dockerignore`

Exclude at least: `.git`, `.github`, `.env*` (keep `.env.example`), `vendor`, `node_modules`, `public/build`, `public/hot`, `public/storage`, `database/*.sqlite*`, `storage/logs/*`, `storage/app` user files, `bootstrap/cache/*.php`, and editor folders.

Keep the directory structure Laravel needs under `storage/framework` and `bootstrap/cache`.

### 2.2 `Dockerfile`

```dockerfile
ARG PHP_VERSION=8.4
ARG NODE_VERSION=22

FROM serversideup/php:${PHP_VERSION}-fpm-nginx AS base
USER root
# Add extensions found in the audit: RUN install-php-extensions <names>
RUN docker-php-serversideup-set-id www-data 1000:1000 \
 && docker-php-serversideup-set-file-permissions --owner 1000:1000 --service nginx \
 && mkdir -p /data \
 && chown 1000:1000 /data
USER www-data
WORKDIR /var/www/html

FROM base AS vendor
COPY --chown=www-data:www-data . .
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

FROM node:${NODE_VERSION}-trixie-slim AS node

# Wayfinder runs `php artisan` during the build, so this stage needs PHP and Node
FROM vendor AS assets
USER root
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
ENV VITE_APP_NAME="OptiGo Tasks"
RUN npm ci && npm run build

FROM base AS production
ARG APP_VERSION=dev
ENV APP_NAME="OptiGo Tasks" \
    APP_ENV=production \
    APP_DEBUG=false \
    APP_VERSION=${APP_VERSION} \
    LOG_CHANNEL=stderr \
    PHP_OPCACHE_ENABLE=1 \
    TRUSTED_PROXY=off \
    HEALTHCHECK_PATH=/up
COPY --from=vendor --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=assets --chown=www-data:www-data /var/www/html/public/build /var/www/html/public/build
COPY --chmod=755 docker/entrypoint.d/ /etc/entrypoint.d/
```

- Use the versions found in the audit.
- **Do not set `AUTORUN_ENABLED` in the image.** It would make workers run migrations too. Set it only on the `web` service.
- **Verify** the `set-id` and `set-file-permissions` syntax for the base image version used. The `--service` flag may differ between releases.
- Umbrel app data normally belongs to `1000:1000`, which is why the IDs change.
- `TRUSTED_PROXY` is the base image's own setting, and defaults to trusting Cloudflare's IP header. Turn it off and let Laravel handle proxies through `TRUSTED_PROXIES`.
- Match the Node image's Debian release to the base image's.
- Confirm that `npm ci` installs the right native packages on ARM; `package.json` lists only x64 ones as optional dependencies.

### 2.3 `docker/entrypoint.d/40-update-database.sh`

> Built in ticket 59. It runs `php artisan app:update-database`, which also runs the migrations, in place of the base image. A backup is named `-unfinished-update` until its update succeeds, so that a container restarting after a failed update does not replace it.

This runs before the base image's `50-laravel-automations.sh`. It should act only when `AUTORUN_ENABLED=true` and:

1. Create the subdirectories the app needs in `storage/app`.
2. With SQLite, create `DB_DATABASE` if it is missing.
3. If the database exists and is not empty, back it up to `/data/backups` before migrations run. Use SQLite's `VACUUM INTO` (possible through PHP PDO), because copying the file is unsafe in WAL mode.
4. Keep the three newest backups. Back up only when there are migrations to run, so that restarts do not push out the backup from before the last update.
5. Stop startup with a clear message if a directory is not writable or a backup fails.

Make it safe to run on every start. The base image's docs say startup scripts are sourced, except under S6, where they are executed. Do not `exit 0` early, and **verify** that a failing script and a failing migration both stop this image from serving requests.

**Done when:**

- The image builds for `linux/amd64` and `linux/arm64`.
- `docker run --rm --entrypoint id <image>` shows UID and GID 1000.
- The final image has no `.env`, `.git`, `node_modules`, dev dependencies or SQLite database.

---

## Phase 3: Generic `compose.yaml`

> Built in ticket 58. The files in the repository replace the samples below.

```yaml
services:
    web:
        image: IMAGE:${APP_VERSION:-0.1.0}
        restart: unless-stopped
        ports:
            - '${APP_PORT:-8080}:8080'
        environment: &app-env
            APP_KEY: ${APP_KEY:?Set APP_KEY - see the README}
            APP_URL: ${APP_URL:-http://localhost:8080}
            DB_CONNECTION: sqlite
            DB_DATABASE: /data/database.sqlite
            QUEUE_CONNECTION: sync # change to database only when a worker is added
            AUTORUN_ENABLED: 'true'
        volumes: &app-volumes
            - app-data:/data
            - app-files:/var/www/html/storage/app

    # Reference only: leave out until the app has queued jobs
    worker:
        image: IMAGE:${APP_VERSION:-0.1.0}
        restart: unless-stopped
        command:
            ['php', 'artisan', 'queue:work', '--tries=3', '--max-time=3600']
        environment:
            <<: *app-env
            AUTORUN_ENABLED: 'false'
        volumes: *app-volumes
        depends_on:
            web:
                condition: service_healthy

    # Reference only: leave out until the app has scheduled tasks. Same as worker, with
    # command: ["php", "artisan", "schedule:work"]

volumes:
    app-data:
    app-files:
```

- Never mount a volume over the whole of `storage/`. It hides the `framework` directories.
- The image's web health check is wrong for workers. **Verify** the base image's queue and scheduler health checks and use those, or disable the check on those services.
- Add a local build override file, such as `compose.build.yaml`, for testing.

**Done when**, using a fresh project and no published image:

- The app starts, `/up` returns 200, and setup completes in a browser.
- An uploaded file and a database record survive `docker compose down` followed by `up`.
- A queued job and a scheduled task run, if used.
- Only `web` runs migrations, and login works over plain HTTP.

---

## Phase 4: GitHub Actions

### `.github/workflows/tests.yml`

Run on pull requests and the default branch: PHP tests, frontend build, and a production image build without publishing. If a suitable workflow exists, extend it.

### `.github/workflows/release.yml`

Run on tags matching `v*.*.*`:

1. Run the tests, and stop on failure.
2. Build for `linux/amd64` and `linux/arm64`, preferably on native runners. Pass in `APP_VERSION`.
3. Push to GHCR as `X.Y.Z`, without the `v`. Move `latest` only for stable releases.
4. Print the digest of the **multi-architecture index**, not one platform's digest.
5. Confirm the image can be pulled without signing in, and fail clearly if not.
6. **Milestone 2:** create a GitHub release with user-facing notes.
7. **Milestone 2:** open a pull request in `STORE_REPO` that updates every app image reference, `version` and `releaseNotes` together.

Requirements:

- Step 7 uses a secret named `STORE_REPO_TOKEN`: a fine-grained token limited to `STORE_REPO`, with contents and pull request write access. The built-in `GITHUB_TOKEN` cannot write to another repository.
- Skip step 7 with a notice if the secret is missing.
- Give each job the minimum permissions. Use current action versions, pinned to commit SHAs.
- Treat release notes as untrusted text: do not interpolate them into shell scripts, and edit YAML with a YAML-aware tool.

**Done when:** the workflows pass `actionlint` and the owner has reviewed them. Do not create a tag to test them without asking.

---

## Phase 5: Umbrel store package

These files belong in `STORE_REPO`, **not** in this Laravel repository. If it is not checked out locally, ask for its path. It already exists, with the store ID `optigo`, so `umbrel-app-store.yml` does not change.

Before writing them, read Umbrel's current packaging guidance, which overrides this plan:
https://github.com/getumbrel/umbrel-apps/tree/master/.agents/skills

```text
APP_ID/
  umbrel-app.yml
  docker-compose.yml
  data/db/.gitkeep
  data/files/.gitkeep
```

### `APP_ID/umbrel-app.yml`

```yaml
manifestVersion: 2.0
id: APP_ID
storage:
    dataRoot: data
environment:
    - name: APP_URL
      services: [web]
      note: Change this only if you open the app through another address, such as a tunnel. Passkeys work only at this address.
category: files
name: APP_NAME
version: '0.1.0'
tagline: <short description>
icon: <public image URL>
description: >-
    <full description>
releaseNotes: ''
developer: <name>
website: <URL>
dependencies: []
repo: <URL>
support: <issues URL>
port: UMBREL_PORT
gallery: []
path: ''
requiresHttps: true
defaultUsername: ''
defaultPassword: ''
submitter: <name>
submission: <store repository URL>
```

### `APP_ID/docker-compose.yml`

```yaml
services:
    app_proxy:
        environment:
            APP_HOST: APP_ID_web_1
            APP_PORT: 8080

    web:
        image: IMAGE:0.1.0@sha256:<index digest>
        restart: on-failure
        environment: &app-env
            APP_SECRET_SEED: ${APP_SEED}
            APP_URL: https://${DEVICE_DOMAIN_NAME}:${APP_PROXY_PORT}
            TRUSTED_PROXIES: ${NETWORK_IP}/16
            DB_CONNECTION: sqlite
            DB_DATABASE: /data/database.sqlite
            QUEUE_CONNECTION: sync # change to database only when a worker is added
            AUTORUN_ENABLED: 'true'
        volumes: &app-volumes
            - ${APP_DATA_DIR}/data/db:/data
            - ${APP_DATA_DIR}/data/files:/var/www/html/storage/app
```

Add `worker` and `scheduler` only if needed, with the same `command`, `depends_on`, health check and `AUTORUN_ENABLED: "false"` as in phase 3.

Rules:

- No `build:`, top-level `networks:`, published web `ports:` or `latest` tags. Pin every image by index digest.
- `app_proxy` has only an `environment` section, and no other service may reference it.
- `files` is the closest category in use in the official store, which has no productivity category. Confirm it when packaging.
- Leave Umbrel's own authentication enabled. If a mobile app, API or webhook needs access, propose the narrowest possible `PROXY_AUTH_WHITELIST` and ask first.
- Mount directories, not single files.
- Umbrel updates copy only certain files into existing installs. New directories in `data/` will not appear, so any future one needs a migration path.
- Do not run database migrations in Umbrel hooks.

**Done when:** both YAML files parse, `docker compose config` succeeds with sample values for the Umbrel variables, and all placeholders except the digest are filled in.

---

## Phase 6: Documentation

Update the README with:

- Docker quick start, including how to generate `APP_KEY`, and a warning to keep it: encrypted data cannot be read without it.
- Umbrel installation through the community store URL.
- Environment variables, ports and data locations.
- Updating, backing up and restoring, including the automatic pre-migration backups.
- Running behind an HTTPS reverse proxy or tunnel, and which address passkeys work on.
- That email is not supported yet, so **Owners** must copy **Invitation** links.
- That copying only this app's data to another Umbrel makes two-factor secrets unreadable (ADR 0003).

Add `docs/RELEASING.md` covering versioning, the release steps, the store pull request, and these migration rules:

- Never edit or delete a released migration.
- Users may skip versions, so every upgrade path must work.
- Stop using a column in one release and drop it in a later one.

The AGPL-3.0 `LICENSE` is in place, and `composer.json` and the image's label name it as `AGPL-3.0-only`.

---

## Phase 7: Upgrade test

> Built in ticket 60 as `tests/Docker/upgrade-test.sh`, which runs in CI and can be run before a release. It adds the extra migrations to throwaway images, so the temporary branch in steps 2 and 7 is not needed.

A fresh install does not reveal upgrade problems. Test locally:

1. Build image `0.1.0`, start it, complete setup, and add a record, an encrypted value and an uploaded file.
2. In a temporary branch, add a harmless migration and build `0.1.1`.
3. Switch versions while keeping the volumes.
4. Confirm the migration ran once, a backup was made, all data is intact and login still works.
5. Restore the backup and confirm `0.1.0` works with it.
6. Test a migration that fails, and confirm the web service does not start in a half-working state.
7. Remove the temporary migration.

## Adding a queue or scheduler later

The app uses neither today. Do not build this now, but include these steps in `docs/RELEASING.md`. The Dockerfile does not need to change.

In the same release that introduces the first queued job:

1. Confirm that migrations for the `jobs` and `failed_jobs` tables exist.
2. Add the `worker` service from phase 3 to both compose files, using the same image as `web`.
3. Change `QUEUE_CONNECTION` from `sync` to `database` in both files. Without a worker, `database` jobs are stored but never run.

For the first scheduled task, add the `scheduler` service to both compose files. Run only one scheduler.

Umbrel copies the new `docker-compose.yml` during an app update, so those users need to do nothing. Generic Docker users must update their own `compose.yaml`, so say this prominently in the release notes. The release workflow must update the image reference in every service.

---

## Owner's checklist

These steps need the owner's accounts or device:

- [ ] Tag the first release, then make the GHCR package public. Re-run any job that failed because the package was still private.
- [ ] Commit and push the store package, and add the store URL in umbrelOS if it is not there.
- [ ] Install, create the first account, restart the app and check that data persists.
- [ ] Check whether a non-owner Umbrel account can open the app, whether passkeys work with Umbrel's certificate, and whether pages load through an HTTPS tunnel.
- [ ] Release a second version and update through the Umbrel interface.

Milestone 2:

- [ ] Add the `STORE_REPO_TOKEN` secret.
- [ ] Make the source repository public, and limit pull requests to collaborators.

## Final report

Finish by summarising what changed, what was tested and the results, what could not be tested, any departures from this plan, and what remains for the owner.
