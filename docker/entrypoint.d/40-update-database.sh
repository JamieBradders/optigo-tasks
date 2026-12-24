#!/bin/sh
# Runs when the container starts, before the base image's own Laravel script (50). If it fails, the container stops.
if [ "${AUTORUN_ENABLED:-false}" != "false" ]; then
    php "$APP_BASE_DIR/artisan" app:update-database --no-interaction
fi
