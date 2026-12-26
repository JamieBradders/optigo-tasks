#!/bin/sh
# Runs when the container starts, after the database is updated (40).
if [ "${AUTORUN_ENABLED:-false}" != "false" ]; then
    php "$APP_BASE_DIR/artisan" app:check-email-settings --no-interaction
fi
