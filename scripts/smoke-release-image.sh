#!/usr/bin/env bash
# Release-image-only check. No host binds, published ports, existing database,
# Compose project or persistent volume. Run only on an explicitly approved SHA.
set -euo pipefail

if [[ $# != 2 || ! "$2" =~ ^[0-9a-f]{40}$ ]]; then
    echo "Usage: smoke-release-image.sh <local-built-image> <approved-full-git-sha>" >&2
    exit 64
fi
image="$1"
candidate="$2"
image_id=$(docker image inspect --format '{{.Id}}' "$image")
[[ "$(docker image inspect --format '{{index .Config.Labels "org.opencontainers.image.revision"}}' "$image_id")" == "$candidate" ]]
random=$(docker run --rm --network none --entrypoint php "$image_id" -r 'echo bin2hex(random_bytes(48));')
[[ "$random" =~ ^[0-9a-f]{96}$ ]]
token="${random:0:32}"
name="moeller-release-smoke-$token"
database="smoke_$token"
password="${random:32:64}"
unset random
network_id=
db=
app=
probe=
cleanup() {
    local rc=$?
    trap - EXIT
    set +e
    for owned in "$probe" "$app" "$db"; do
        if [[ -n "$owned" ]]; then
            docker rm -f -v "$owned" >/dev/null || rc=1
        fi
    done
    if [[ -n "$network_id" ]]; then
        docker network rm "$network_id" >/dev/null || rc=1
    fi
    if [[ $rc == 0 ]]; then
        echo 'Cleanup: owned release smoke containers and network removed.'
    fi
    exit "$rc"
}
trap cleanup EXIT
trap 'exit 1' HUP INT TERM
network_id=$(docker network create --internal "$name")
[[ "$(docker network inspect --format '{{.Internal}}' "$network_id")" == true ]]
db=$(docker run -d --name "$name-db" --network "$network_id" --network-alias database \
    --tmpfs /var/lib/postgresql/data:rw,noexec,nosuid,size=1073741824 \
    --env "POSTGRES_DB=$database" --env "POSTGRES_USER=$database" --env "POSTGRES_PASSWORD=$password" postgres:17)

[[ "$(docker inspect --format '{{len .Mounts}}' "$db")" == 0 ]]
tmpfs=$(docker inspect --format '{{index .HostConfig.Tmpfs "/var/lib/postgresql/data"}}' "$db")
[[ -n "$tmpfs" && "$tmpfs" != '<no value>' ]]
[[ "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$db")" == 0 ]]
[[ "$(docker inspect --format '{{len .NetworkSettings.Networks}}' "$db")" == 1 ]]
ready=false
for attempt in $(seq 1 60); do
    if docker exec "$db" pg_isready -h 127.0.0.1 -U "$database" -d "$database" >/dev/null; then
        ready=true
        break
    fi
    sleep 1
done
[[ "$ready" == true ]]
identity=$(docker exec -e "PGPASSWORD=$password" "$db" psql -h 127.0.0.1 -U "$database" -d "$database" -Atc \
    "select current_database(),current_user,inet_server_port(),current_setting('server_version_num'),(select count(*) from information_schema.tables where table_schema='public');")
[[ "$identity" =~ ^$database\|$database\|5432\|17[0-9]+\|0$ ]]
cluster=$(docker exec -e "PGPASSWORD=$password" "$db" psql -h 127.0.0.1 -U "$database" -d "$database" -Atc 'select system_identifier::text from pg_control_system();')
[[ "$cluster" =~ ^[0-9]+$ ]]
echo "Owned release smoke PostgreSQL: $identity; cluster $cluster; internal network, tmpfs, no host ports."

runtime_env=(
    --env APP_ENV=production --env APP_DEBUG=false --env APP_URL=https://smoke.example.test
    --env APP_KEY=base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8=
    --env DB_CONNECTION=pgsql --env DB_HOST=database --env DB_PORT=5432
    --env "DB_DATABASE=$database" --env "DB_USERNAME=$database" --env "DB_PASSWORD=$password" --env DB_URL=
    --env SESSION_SECURE_COOKIE=true --env SESSION_DRIVER=file --env CACHE_STORE=database
    --env MEDIA_DISK=local --env FILESYSTEM_DISK=local --env MEDIA_STORAGE_QUOTA_BYTES=1000000000
    --env MAIL_MAILER=array --env QUEUE_CONNECTION=sync --env PULSE_ENABLED=false
    --env MOELLER_LARS_DISPOSABLE_TEST_DATABASE=0 --env MOELLER_LARS_PERSISTENT_PREVIEW=0
    --env MATOMO_ENABLED=false --env MATOMO_TRACKING_ENABLED=false --env MATOMO_REPORTING_ENABLED=false
)

assert_app_isolated() {
    local id="$1"
    [[ "$(docker inspect --format '{{len .Mounts}}' "$id")" == 0 ]]
    [[ "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$id")" == 0 ]]
    [[ "$(docker inspect --format '{{.HostConfig.NetworkMode}}' "$id")" == "$network_id" || "$(docker inspect --format '{{.HostConfig.NetworkMode}}' "$id")" == "$name" ]]
    [[ "$(docker inspect --format '{{.Image}}' "$id")" == "$image_id" ]]
}
# Verify the actual Laravel/PDO connection in this exact production image before
# forward migration, not merely the PostgreSQL server's own SQL connection.
probe=$(docker create --network "$network_id" "${runtime_env[@]}" --env "SMOKE_CLUSTER=$cluster" \
    --entrypoint php "$image_id" -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $row = (array) Illuminate\Support\Facades\DB::selectOne("select current_database() as db, current_user as usr, inet_server_port() as port, current_setting('\''server_version_num'\'') as version, (select system_identifier::text from pg_control_system()) as cluster, (select count(*) from information_schema.tables where table_schema='\''public'\'') as tables");
        if ($app->environment() !== "production" || config("database.default") !== "pgsql" ||
            $row["db"] !== getenv("DB_DATABASE") || $row["usr"] !== getenv("DB_USERNAME") ||
            (int) $row["port"] !== 5432 || (int) $row["version"] < 170000 || (int) $row["version"] >= 180000 ||
            $row["cluster"] !== getenv("SMOKE_CLUSTER") || (int) $row["tables"] !== 0) {
            fwrite(STDERR, "Effective Laravel database identity mismatch.\n"); exit(1);
        }
        echo "Effective production Laravel/PDO identity and empty schema verified.\n";
    ')
assert_app_isolated "$probe"
docker start -a "$probe"
[[ "$(docker inspect --format '{{.State.ExitCode}}' "$probe")" == 0 ]]
docker rm -v "$probe" >/dev/null
probe=

# On the empty cluster, production Apache must not start before migrations.
expect_boot_failure() {
    local expected="$1"
    shift
    probe=$(docker create --network "$network_id" "${runtime_env[@]}" "$@" "$image_id")
    assert_app_isolated "$probe"
    if timeout 90s docker start -a "$probe"; then
        echo 'Unexpectedly successful production boot.' >&2
        exit 1
    fi
    local actual
    actual=$(docker inspect --format '{{.State.ExitCode}}' "$probe")
    [[ "$(docker inspect --format '{{.State.Status}}' "$probe")" == exited ]]
    if [[ "$expected" == nonzero ]]; then
        [[ "$actual" != 0 ]]
    else
        [[ "$actual" == "$expected" ]]
    fi
    docker rm -v "$probe" >/dev/null
    probe=
}
expect_boot_failure nonzero

# The separate migration container uses the real production entrypoint.
probe=$(docker create --network "$network_id" "${runtime_env[@]}" "$image_id" php artisan migrate --force --no-interaction)
assert_app_isolated "$probe"
docker start -a "$probe"
[[ "$(docker inspect --format '{{.State.ExitCode}}' "$probe")" == 0 ]]
docker rm -v "$probe" >/dev/null
probe=

expect_boot_failure 78 --env MATOMO_TRACKING_ENABLED=true --env MATOMO_BASE_URL= --env MATOMO_SITE_ID=1 --env MATOMO_EVENT_SITE_ID=3
expect_boot_failure 78 --env MATOMO_TRACKING_ENABLED=true --env MATOMO_BASE_URL=https://analytics.example.test --env MATOMO_SITE_ID=1 --env MATOMO_EVENT_SITE_ID=1
expect_boot_failure 78 --env MATOMO_REPORTING_ENABLED=true --env MATOMO_BASE_URL=https://analytics.example.test --env MATOMO_SITE_ID=1 --env MATOMO_API_TOKEN=

# Tracking and reporting are disabled by default; unused invalid settings
# must not block boot, and no remote services exist on this internal network.
app=$(docker create --network "$network_id" "${runtime_env[@]}" \
    --env MATOMO_BASE_URL= --env MATOMO_SITE_ID=0 "$image_id")
assert_app_isolated "$app"
docker start "$app" >/dev/null
ready=false
for attempt in $(seq 1 90); do
    if docker exec "$app" curl --fail --silent --max-time 2 http://127.0.0.1:8080/up >/dev/null 2>&1; then
        ready=true
        break
    fi
    [[ "$(docker inspect --format '{{.State.Running}}' "$app")" == true ]] || break
    sleep 1
done
if [[ "$ready" != true ]]; then
    docker logs --tail 40 "$app" >&2
    exit 1
fi
docker exec --user www-data "$app" sh scripts/release-smoke.sh http://127.0.0.1:8080 "$candidate"
docker exec "$app" sh -ec 'curl --fail --silent --show-error --head http://127.0.0.1:8080/app-release.json | tr -d "\r" | grep -iq "^Cache-Control: no-store$"'
echo "Release image $image_id: production entrypoint, negative boot checks, explicit migration, Storage readiness, HTTP and source marker passed."
