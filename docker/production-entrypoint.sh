#!/bin/sh
set -eu

require_nonempty() {
    name="$1"
    eval "value=\${$name:-}"
    if [ -z "$value" ]; then
        echo "Required production configuration $name is missing." >&2
        exit 78
    fi
}

require_nonempty APP_KEY
require_nonempty APP_URL
require_nonempty DB_HOST
require_nonempty DB_PORT
require_nonempty DB_DATABASE
require_nonempty DB_USERNAME
require_nonempty DB_PASSWORD

if [ "${APP_ENV:-}" != "production" ]; then
    echo "Production image requires APP_ENV=production." >&2
    exit 78
fi
case "$APP_URL" in
    https://*) ;;
    *) echo "Production APP_URL must use HTTPS." >&2; exit 78 ;;
esac
if [ "${DB_CONNECTION:-}" != "pgsql" ]; then
    echo "Production DB_CONNECTION must be pgsql." >&2
    exit 78
fi
if [ "${SESSION_SECURE_COOKIE:-}" != "true" ]; then
    echo "Production SESSION_SECURE_COOKIE must be true." >&2
    exit 78
fi
if [ "${MEDIA_DISK:-}" != "local" ]; then
    echo "Production MEDIA_DISK must be local for the declared persistent media contract." >&2
    exit 78
fi

# The platform runs forward migrations as a separate CLI container. Do not
# require the target schema or warm the Storage cache before that command.
if [ "${1:-}" != "apache2-foreground" ]; then
    exec "$@"
fi

# Apache serves requests as www-data. A successful root permission test is not
# evidence that the actual PHP actor can read and write its runtime.
run_as_web_user() {
    if [ "$(id -u)" = "0" ]; then
        runuser -u www-data -- "$@"
    elif [ "$(id -u)" = "$(id -u www-data)" ]; then
        "$@"
    else
        echo "Unexpected application runtime user." >&2
        return 73
    fi
}

for path in /var/www/html/storage/framework /var/www/html/storage/framework/cache /var/www/html/storage/framework/sessions /var/www/html/storage/framework/views /var/www/html/storage/logs /var/www/html/storage/app/private /var/www/html/bootstrap/cache; do
    if ! run_as_web_user test -d "$path" || ! run_as_web_user test -r "$path" || ! run_as_web_user test -w "$path" || ! run_as_web_user test -x "$path"; then
        echo "Required writable runtime path is unavailable to the PHP worker: $path" >&2
        exit 73
    fi
done

# Check effective Laravel configuration, including independent current Matomo
# flags and their existing fallback, before any web request can have effects.
run_as_web_user php artisan config:clear --no-interaction
run_as_web_user php artisan runtime:check-config --no-interaction || exit 78

# The password policy admits long Unicode values; do not silently fall back
# to a truncating hashing algorithm on a runtime without Argon2id support.
if ! run_as_web_user php -r 'exit(in_array("argon2id", password_algos(), true) ? 0 : 1);'; then
    echo "Production requires Argon2id password hashing support." >&2
    exit 78
fi

# Laravel 13's --pending=1 is a read-only nonzero gate for pending migrations.
# Migration execution is exclusively the separately authorized platform step.
run_as_web_user php artisan migrate:status --pending=1 --no-interaction

# Individual framework cache commands propagate errors, unlike the aggregate
# optimize command's display-only task failures. Write them as the PHP actor.
for task in config:cache event:cache route:cache view:cache; do
    run_as_web_user php artisan "$task" --no-interaction
done

# Preserve the existing cached Storage presentation snapshot. An unconfigured
# allowance still permits browsing; actual upload admission remains fail-closed.
# The separate release smoke requires a valid quota and measured capacity.
run_as_web_user php artisan media:measure-capacity --no-interaction

exec "$@"
