#!/bin/sh
set -eu

if [ "$#" -ne 2 ] || ! printf '%s\n' "$2" | grep -Eq '^[0-9a-f]{40}$'; then
    echo "Usage: release-smoke.sh <ingress-base-url> <approved-40-character-git-sha>" >&2
    exit 64
fi
base_url="${1%/}"
expected_sha="$2"

# Match the HTTP PHP actor, including writable cache and Storage paths.
artisan_as_web_user() {
    if [ "$(id -u)" = "0" ]; then
        runuser -u www-data -- php artisan "$@"
    elif [ "$(id -u)" = "$(id -u www-data)" ]; then
        php artisan "$@"
    else
        echo "Release smoke requires the application PHP actor." >&2
        return 73
    fi
}
artisan_as_web_user migrate:status --pending=1 --no-interaction >/dev/null
artisan_as_web_user runtime:check-config --no-interaction >/dev/null
artisan_as_web_user media:measure-capacity --require-ready --no-interaction >/dev/null

marker=$(mktemp)
trap 'rm -f -- "$marker"' EXIT
trap 'exit 1' HUP INT TERM
status=$(curl --fail --silent --show-error --max-time 15 --max-filesize 4096 --output "$marker" --write-out '%{http_code}' "$base_url/app-release.json")
if [ "$status" != "200" ]; then
    echo "The ingress did not return HTTP 200 for the release marker." >&2
    exit 1
fi
php -r '
    $marker = json_decode(file_get_contents($argv[1]), true);
    if (!is_array($marker) || array_keys($marker) !== ["git_sha"] || $marker["git_sha"] !== $argv[2]) {
        fwrite(STDERR, "Release marker does not match the independently approved source.\n");
        exit(1);
    }
' "$marker" "$expected_sha"

status=$(curl --fail --silent --show-error --max-time 15 --output /dev/null --write-out '%{http_code}' "$base_url/up")
if [ "$status" != "200" ]; then
    echo "The ingress health endpoint did not return HTTP 200." >&2
    exit 1
fi
status=$(curl --fail --silent --show-error --max-time 30 --output /dev/null --write-out '%{http_code}' "$base_url/")
if [ "$status" != "200" ]; then
    echo "The ingress public home endpoint did not return HTTP 200." >&2
    exit 1
fi

echo "Release smoke checks passed (source marker, pending migrations, configuration, measured quota and HTTP)."
