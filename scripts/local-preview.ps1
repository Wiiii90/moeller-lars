param(
    [ValidateSet('dev', 'hotfix/v0.4.2')]
    [string] $PreviewBranch = 'dev'
)

$ErrorActionPreference = 'Stop'

$RunTimer = [System.Diagnostics.Stopwatch]::StartNew()

Set-Location 'P:\moeller-lars'

$Changes = git status --porcelain
if ($LASTEXITCODE) { throw 'Git-Status fehlgeschlagen.' }
if ($Changes) { throw 'Lokale Git-Aenderungen vorhanden. Erst committen, stashen oder verwerfen.' }

# The script is parsed before execution. If Git updates this script itself,
# restart from the new file rather than continuing the stale in-memory code.
$OriginalScriptHash = (Get-FileHash -LiteralPath $PSCommandPath -Algorithm SHA256).Hash

# Fetch the existing remote target before switching, including the first
# local checkout of the maintenance branch.
Write-Host "[1/3] Synchronizing $PreviewBranch"
foreach ($Attempt in 1..4) {
    git fetch origin $PreviewBranch
    if ($LASTEXITCODE -eq 0) { break }
    if ($Attempt -eq 4) { throw 'Git-Fetch nach vier Versuchen fehlgeschlagen.' }
    Write-Warning "Git-Fetch fehlgeschlagen ($Attempt/4), erneuter Versuch in 2 Sekunden."
    Start-Sleep -Seconds 2
}
git switch $PreviewBranch
if ($LASTEXITCODE) { throw "Cannot switch to $PreviewBranch." }

git merge --ff-only FETCH_HEAD
if ($LASTEXITCODE) { throw 'Git fast-forward failed.' }

$ActualBranch = (git branch --show-current)
if ($LASTEXITCODE -or $ActualBranch -ne $PreviewBranch) {
    throw "Preview branch mismatch: expected $PreviewBranch."
}

$UpdatedScriptHash = (Get-FileHash -LiteralPath $PSCommandPath -Algorithm SHA256).Hash
if ($UpdatedScriptHash -ne $OriginalScriptHash) {
    Write-Host 'Preview script was updated; restarting the current version.'
    & $PSCommandPath -PreviewBranch $PreviewBranch
    return
}

# Both previews stay persistent. The Hotfix must never mount the Dev data
# or start its app/worker containers, even when both share one Git checkout.
$IsHotfix = $PreviewBranch -ne 'dev'
$ComposeOptions = @()
$PreviewPort = '8001'
$PostgresVolume = 'moeller-lars_postgres_data'
$WebContainer = 'moeller-lars-local-web'
$WorkerContainer = 'moeller-lars-local-rights-worker'
if ($IsHotfix) {
    $ComposeOptions = @('--project-name', 'moeller-lars-hotfix', '-f', 'compose.yaml', '-f', 'compose.preview-hotfix.yaml')
    $PreviewPort = '8002'
    $PostgresVolume = 'moeller-lars_hotfix_postgres_data'
    $WebContainer = 'moeller-lars-local-hotfix-web'
    $WorkerContainer = 'moeller-lars-local-hotfix-rights-worker'

    $DockerEndpoint = (docker context inspect --format '{{.Endpoints.docker.Host}}')
    if ($LASTEXITCODE -or $DockerEndpoint -notmatch '^npipe:///' -or
        ($env:DOCKER_HOST -and $env:DOCKER_HOST -notmatch '^npipe:///')) {
        throw 'Hotfix preview requires the local Windows Docker Desktop endpoint.'
    }
}

$PreviousPreviewPort = $env:MOELLER_LARS_LOCAL_PREVIEW_PORT
$PreviousGitSha = $env:APP_GIT_SHA
try {
    $env:MOELLER_LARS_LOCAL_PREVIEW_PORT = $PreviewPort
    if ($IsHotfix) {
        # Inspect the resolved config before issuing any state-changing Docker
        # command. Capture it rather than printing environment values.
        $ResolvedConfig = docker compose @ComposeOptions --profile preview config --format json
        if ($LASTEXITCODE) { throw 'Cannot resolve the isolated Hotfix Compose configuration.' }
        $HotfixConfig = ($ResolvedConfig -join "`n") | ConvertFrom-Json
        $Ports = @($HotfixConfig.services.preview.ports)
        if ($HotfixConfig.name -ne 'moeller-lars-hotfix' -or
            $HotfixConfig.volumes.postgres_data.name -ne $PostgresVolume -or
            $HotfixConfig.services.preview.container_name -ne $WebContainer -or
            $HotfixConfig.services.'media-rights-worker'.container_name -ne $WorkerContainer -or
            $Ports.Count -ne 1 -or $Ports[0].host_ip -ne '127.0.0.1' -or
            [string] $Ports[0].published -ne $PreviewPort -or $Ports[0].target -ne 8080) {
            throw 'Hotfix preview is not isolated from Dev. No containers or volumes were changed.'
        }
        foreach ($ServiceName in @('preview', 'media-rights-worker')) {
            $Service = $HotfixConfig.services.$ServiceName
            $MediaMount = @($Service.volumes | Where-Object { $_.target -eq '/var/www/html/storage/app/private' })
            if ($Service.environment.DB_HOST -ne 'postgres' -or
                $Service.environment.DB_DATABASE -ne 'moeller_lars_testing' -or
                $Service.environment.DB_URL -or
                $MediaMount.Count -ne 1 -or $MediaMount[0].type -ne 'volume' -or
                $MediaMount[0].source -ne 'hotfix_media_data' -or
                $HotfixConfig.volumes.hotfix_media_data.name -ne 'moeller-lars_hotfix_media_data') {
                throw 'Hotfix database or media storage is not isolated. No containers or volumes were changed.'
            }
        }
        $PostgresMount = @($HotfixConfig.services.postgres.volumes | Where-Object { $_.target -eq '/var/lib/postgresql/data' })
        if ($PostgresMount.Count -ne 1 -or $PostgresMount[0].type -ne 'volume' -or $PostgresMount[0].source -ne 'postgres_data') {
            throw 'Hotfix PostgreSQL does not use its isolated volume. No containers or volumes were changed.'
        }
    }

    # Protect the released v0.4.1 migration baseline before starting either preview.
    # Additional forward migrations are allowed; existing migration files must
    # remain byte-identical. The actual local migration ledger is checked below
    # before the new image can execute migrations.
    $ReleasedMigrationBase = 'abcf7484eddf83e93b7426dcf7a730ac2c5d8378'
    $MigrationChanges = @(git diff --name-status --no-renames $ReleasedMigrationBase HEAD -- database/migrations)
    if ($LASTEXITCODE) { throw 'Cannot verify released migration baseline.' }
    $UnexpectedMigrationChanges = @($MigrationChanges | Where-Object { $_ -notmatch '^A\s' })
    if ($UnexpectedMigrationChanges.Count -gt 0) {
        throw ('Existing released migrations changed: ' + ($UnexpectedMigrationChanges -join '; '))
    }

    $env:APP_GIT_SHA = (git rev-parse HEAD).Trim()
    if ($LASTEXITCODE) { throw 'Git SHA konnte nicht gelesen werden.' }

    $AnalyticsDemo = 'storage\app\analytics-demo.php'
    if (-not $IsHotfix -and -not (Test-Path $AnalyticsDemo)) { throw "Lokale Analytics-Demo fehlt: $AnalyticsDemo" }

    docker volume create $PostgresVolume | Out-Null
    if ($LASTEXITCODE) { throw 'Lokales PostgreSQL-Volume konnte nicht bereitgestellt werden.' }

    # Check the actual persistent database before the new preview executes its
    # forward migrations. Starting this existing service does not rebuild the app
    # or replace its PostgreSQL volume.
    docker compose @ComposeOptions up -d --no-build --wait postgres
    if ($LASTEXITCODE) { throw 'Local PostgreSQL could not be started for preview compatibility check.' }

    $MigrationTable = @(docker compose @ComposeOptions exec -T postgres psql -X -qAt -v ON_ERROR_STOP=1 -U postgres -d moeller_lars_testing -c "SELECT to_regclass('public.migrations') IS NOT NULL")
    if ($LASTEXITCODE -or $MigrationTable.Count -ne 1) { throw 'Cannot inspect local preview migration ledger.' }
    if ($MigrationTable[0] -eq 't') {
        $AppliedMigrations = @(docker compose @ComposeOptions exec -T postgres psql -X -qAt -v ON_ERROR_STOP=1 -U postgres -d moeller_lars_testing -c 'SELECT migration FROM public.migrations ORDER BY migration')
        if ($LASTEXITCODE) { throw 'Cannot read local preview migration ledger.' }
        $KnownMigrations = @(Get-ChildItem -LiteralPath 'database/migrations' -Filter '*.php' -File | Select-Object -ExpandProperty BaseName)
        $UnknownMigrations = @($AppliedMigrations | Where-Object { $_ -cnotin $KnownMigrations })
        # These two pre-release migrations created an obsolete projection and
        # its index. Released v0.4.0 intentionally removed their files after
        # 2026_09_30_010000 dropped the entire table. Older local previews may
        # legitimately retain the historical ledger rows; verify retirement,
        # preserve the ledger, and reject every other unknown migration.
        $RetiredProjectionMigrations = @(
            '2026_08_29_000002_add_publication_event_states'
            '2026_09_18_000001_optimize_publication_pending_state_lookup'
        )
        $HistoricalProjectionRows = @($UnknownMigrations | Where-Object { $_ -cin $RetiredProjectionMigrations })
        if ($HistoricalProjectionRows.Count -gt 0) {
            if ('2026_09_30_010000_drop_publication_event_states' -cnotin $AppliedMigrations) {
                throw 'Local publication projection retirement is not recorded. Review before starting; do not reset the database.'
            }
            $ProjectionRetired = @(docker compose @ComposeOptions exec -T postgres psql -X -qAt -v ON_ERROR_STOP=1 -U postgres -d moeller_lars_testing -c "SELECT to_regclass('public.publication_event_states') IS NULL AND to_regclass('committed.publication_event_states') IS NULL")
            if ($LASTEXITCODE -or $ProjectionRetired.Count -ne 1 -or $ProjectionRetired[0] -ne 't') {
                throw 'Local publication projection retirement cannot be confirmed. Review before starting; do not reset the database.'
            }
            $UnknownMigrations = @($UnknownMigrations | Where-Object { $_ -cnotin $RetiredProjectionMigrations })
        }
        if ($UnknownMigrations.Count -gt 0) {
            throw ('Local preview contains migrations absent from ' + $PreviewBranch + ': ' + ($UnknownMigrations -join '; ') + '. Review before starting; do not reset the database.')
        }
    } elseif ($MigrationTable[0] -eq 'f') {
        $ExistingTables = @(docker compose @ComposeOptions exec -T postgres psql -X -qAt -v ON_ERROR_STOP=1 -U postgres -d moeller_lars_testing -c "SELECT count(*) FROM pg_catalog.pg_tables WHERE schemaname IN ('public', 'committed')")
        if ($LASTEXITCODE -or $ExistingTables.Count -ne 1 -or $ExistingTables[0] -ne '0') {
            throw 'Local preview database has no migration ledger and cannot be confirmed empty.'
        }
    } else {
        throw 'Unexpected result from local preview migration ledger check.'
    }

    # Never let a local Vite dev-server marker leak into the frozen preview image.
    Remove-Item 'public\hot' -Force -ErrorAction SilentlyContinue

    # Compile the costly PHP system extensions once per base recipe/config revision.
    # The tagged Docker image survives normal BuildKit cache eviction. Release builds
    # still use the same canonical php-base-build stage from Dockerfile.
    $DockerfileSource = Get-Content -LiteralPath 'Dockerfile' -Raw
    $BaseRecipe = [regex]::Match(
        $DockerfileSource,
        '(?ms)^FROM [^\r\n]+ AS php-base-build[ \t]*\r?\n.*?(?=^FROM \$\{PHP_BASE_IMAGE\} AS php-base[ \t]*$)'
    )
    if (-not $BaseRecipe.Success) { throw 'Cannot locate the canonical PHP base recipe in Dockerfile.' }

    $BaseFingerprintInput = $BaseRecipe.Value
    foreach ($ConfigPath in @('docker/php-runtime.ini', 'docker/apache-mpm.conf')) {
        $BaseFingerprintInput += "`n$ConfigPath=$((Get-FileHash -LiteralPath $ConfigPath -Algorithm SHA256).Hash)"
    }
    $Hasher = [System.Security.Cryptography.SHA256]::Create()
    try {
        $FingerprintBytes = [System.Text.Encoding]::UTF8.GetBytes($BaseFingerprintInput)
        $BaseFingerprint = ([BitConverter]::ToString($Hasher.ComputeHash($FingerprintBytes))).Replace('-', '').ToLowerInvariant()
    } finally {
        $Hasher.Dispose()
    }
    $LocalBaseImage = "moeller-lars-local-php-base:$($BaseFingerprint.Substring(0, 20))"

    docker image inspect $LocalBaseImage *> $null
    if ($LASTEXITCODE -ne 0) {
        Write-Host '[2/3] Building changed PHP system base (retained for subsequent previews)'
        docker build --file Dockerfile --target php-base-build --tag $LocalBaseImage .
        if ($LASTEXITCODE) { throw 'PHP base build failed. Existing preview container remains untouched.' }
    } else {
        Write-Host "[2/3] Reusing prepared PHP system base: $LocalBaseImage"
    }

    Write-Host "Building application preview: $PreviewBranch ($($env:APP_GIT_SHA.Substring(0, 7)))"
    $PreviousBaseImage = $env:PHP_BASE_IMAGE
    try {
        $env:PHP_BASE_IMAGE = $LocalBaseImage
        docker compose @ComposeOptions build preview
        if ($LASTEXITCODE) { throw 'Application preview build failed. Existing preview container remains untouched.' }
    } finally {
        if ($null -eq $PreviousBaseImage) {
            Remove-Item Env:PHP_BASE_IMAGE -ErrorAction SilentlyContinue
        } else {
            $env:PHP_BASE_IMAGE = $PreviousBaseImage
        }
    }

    # The old worker must not process jobs with its previous application image
    # while the replacement preview migrates the shared database.
    docker compose @ComposeOptions stop media-rights-worker
    if ($LASTEXITCODE) { throw 'Could not stop the old local media-rights worker before preview migration.' }

    Write-Host '[3/3] Starting application preview and media-rights worker'
    docker compose @ComposeOptions up -d --no-build --wait preview
    if ($LASTEXITCODE) { throw 'Application preview failed to start.' }

    docker compose @ComposeOptions up -d --no-build media-rights-worker
    if ($LASTEXITCODE) { throw 'Lokaler Bildrechte-Worker konnte nicht gestartet werden.' }

    $WorkerStatus = docker inspect --format '{{.State.Status}}' $WorkerContainer
    if ($LASTEXITCODE -ne 0 -or $WorkerStatus -ne 'running') {
        throw 'Lokaler Bildrechte-Worker laeuft nicht. Docker-Logs pruefen.'
    }

    if (Test-Path $AnalyticsDemo) {
        docker cp $AnalyticsDemo "${WebContainer}:/var/www/html/storage/app/analytics-demo.php"
        if ($LASTEXITCODE) { throw 'Lokale Analytics-Demo konnte nicht in den Preview-Container kopiert werden.' }

        docker exec $WebContainer php artisan tinker --execute="require storage_path('app/analytics-demo.php');"
        if ($LASTEXITCODE) { throw 'Lokale Analytics-Demo konnte nicht geladen werden.' }
    }

    Write-Host ''
    Write-Host "Branch:  $PreviewBranch"
    Write-Host "Git:     $($env:APP_GIT_SHA.Substring(0, 7))"
    Write-Host "Preview: http://127.0.0.1:$PreviewPort"
    if ($IsHotfix -and $MigrationTable[0] -eq 'f') {
        Write-Host "Neue Hotfix-Datenbank. Erstes Konto: docker exec -it $WebContainer php artisan admin:provision"
    }

    $RunTimer.Stop()
    $RunFinishedAt = Get-Date
    $RunDuration = '{0:00}:{1:00}:{2:00}' -f [math]::Floor($RunTimer.Elapsed.TotalHours), $RunTimer.Elapsed.Minutes, $RunTimer.Elapsed.Seconds

    Write-Host "Dauer:   $RunDuration"
    Write-Host "Fertig:  $($RunFinishedAt.ToString('yyyy-MM-dd HH:mm:ss'))"
} finally {
    $env:MOELLER_LARS_LOCAL_PREVIEW_PORT = $PreviousPreviewPort
    $env:APP_GIT_SHA = $PreviousGitSha
}
