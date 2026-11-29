#!/bin/sh
# Start hook for the web service (docker-compose.coolify.yml), run by the base
# image's entrypoint after its Laravel automations (storage link, migrations).
# Registers modules, help keys, settings and permissions, then caches config,
# routes, views, events and modules. The worker and scheduler set
# AUTORUN_ENABLED=false and skip it. Written without `exit` and `set -e`, so it
# works whether the entrypoint runs or sources it.
if [ "${AUTORUN_ENABLED:-false}" = "true" ]; then
    echo "platform: platform:sync and optimize"
    if ! php /var/www/html/artisan platform:sync --no-interaction; then
        echo "platform: platform:sync failed" >&2
        return 1 2>/dev/null || exit 1
    fi
    if ! php /var/www/html/artisan optimize --no-interaction; then
        echo "platform: optimize failed" >&2
        return 1 2>/dev/null || exit 1
    fi
fi
