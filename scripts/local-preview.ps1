param(
    # Internal target used by the fixed hotfix launcher. The normal entry
    # always defaults to dev, regardless of the currently checked-out branch.
    [ValidateSet('dev', 'hotfix/v0.4.1')]
    [string] $PreviewBranch = 'dev'
)

$ErrorActionPreference = 'Stop'

# Temporary exclusive ownership of the existing persistent preview during
# v0.4.1. Remove this policy only after the accepted Hotfix schema and source
# have been reconciled into dev, or genuinely independent previews exist.
if ($PreviewBranch -ne 'hotfix/v0.4.1') {
    throw 'Shared local preview is reserved for hotfix/v0.4.1. Use scripts/local-preview-hotfix.ps1. Dev preview is disabled until release reconciliation.'
}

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
    if ($PreviewBranch -eq 'dev') {
        & $PSCommandPath
    } else {
        & (Join-Path $PSScriptRoot 'local-preview-hotfix.ps1')
    }
    return
}

# The persistent preview belongs exclusively to this maintenance branch now.
# Compare the released migration baseline, not an independently evolving dev.
# Additional forward migrations are allowed; existing migration files must
# remain byte-identical. The actual local migration ledger is checked below
# before the new image can execute migrations.
$ReleasedMigrationBase = '3a1cad0e2f3a9239eb6e9ff3edfb6f84770693a9'
$MigrationChanges = @(git diff --name-status --no-renames $ReleasedMigrationBase HEAD -- database/migrations)
if ($LASTEXITCODE) { throw 'Cannot verify released migration baseline.' }
$UnexpectedMigrationChanges = @($MigrationChanges | Where-Object { $_ -notmatch '^A\s' })
if ($UnexpectedMigrationChanges.Count -gt 0) {
    throw ('Existing released migrations changed: ' + ($UnexpectedMigrationChanges -join '; '))
}

$env:APP_GIT_SHA = (git rev-parse HEAD).Trim()
if ($LASTEXITCODE) { throw 'Git SHA konnte nicht gelesen werden.' }

$AnalyticsDemo = 'storage\app\analytics-demo.php'
if (-not (Test-Path $AnalyticsDemo)) { throw "Lokale Analytics-Demo fehlt: $AnalyticsDemo" }

docker volume create moeller-lars_postgres_data | Out-Null
if ($LASTEXITCODE) { throw 'Lokales PostgreSQL-Volume konnte nicht bereitgestellt werden.' }

# Check the actual persistent database before the new preview executes its
# forward migrations. Starting this existing service does not rebuild the app
# or replace its PostgreSQL volume.
docker compose up -d --no-build --wait postgres
if ($LASTEXITCODE) { throw 'Local PostgreSQL could not be started for preview compatibility check.' }

$MigrationTable = @(docker compose exec -T postgres psql -X -qAt -v ON_ERROR_STOP=1 -U postgres -d moeller_lars_testing -c "SELECT to_regclass('public.migrations') IS NOT NULL")
if ($LASTEXITCODE -or $MigrationTable.Count -ne 1) { throw 'Cannot inspect local preview migration ledger.' }
if ($MigrationTable[0] -eq 't') {
    $AppliedMigrations = @(docker compose exec -T postgres psql -X -qAt -v ON_ERROR_STOP=1 -U postgres -d moeller_lars_testing -c 'SELECT migration FROM public.migrations ORDER BY migration')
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
        $ProjectionRetired = @(docker compose exec -T postgres psql -X -qAt -v ON_ERROR_STOP=1 -U postgres -d moeller_lars_testing -c "SELECT to_regclass('public.publication_event_states') IS NULL AND to_regclass('committed.publication_event_states') IS NULL")
        if ($LASTEXITCODE -or $ProjectionRetired.Count -ne 1 -or $ProjectionRetired[0] -ne 't') {
            throw 'Local publication projection retirement cannot be confirmed. Review before starting; do not reset the database.'
        }
        $UnknownMigrations = @($UnknownMigrations | Where-Object { $_ -cnotin $RetiredProjectionMigrations })
    }
    if ($UnknownMigrations.Count -gt 0) {
        throw ('Local preview contains migrations absent from Hotfix: ' + ($UnknownMigrations -join '; ') + '. Review before starting; do not reset the database.')
    }
} elseif ($MigrationTable[0] -eq 'f') {
    $ExistingTables = @(docker compose exec -T postgres psql -X -qAt -v ON_ERROR_STOP=1 -U postgres -d moeller_lars_testing -c "SELECT count(*) FROM pg_catalog.pg_tables WHERE schemaname IN ('public', 'committed')")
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
    docker compose build preview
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
docker compose stop media-rights-worker
if ($LASTEXITCODE) { throw 'Could not stop the old local media-rights worker before preview migration.' }

Write-Host '[3/3] Starting application preview and media-rights worker'
docker compose up -d --no-build --wait preview
if ($LASTEXITCODE) { throw 'Application preview failed to start.' }

docker compose up -d --no-build media-rights-worker
if ($LASTEXITCODE) { throw 'Lokaler Bildrechte-Worker konnte nicht gestartet werden.' }

$WorkerStatus = docker inspect --format '{{.State.Status}}' moeller-lars-local-rights-worker
if ($LASTEXITCODE -ne 0 -or $WorkerStatus -ne 'running') {
    throw 'Lokaler Bildrechte-Worker laeuft nicht. Docker-Logs pruefen.'
}

docker cp $AnalyticsDemo moeller-lars-local-web:/var/www/html/storage/app/analytics-demo.php
if ($LASTEXITCODE) { throw 'Lokale Analytics-Demo konnte nicht in den Preview-Container kopiert werden.' }

docker exec moeller-lars-local-web php artisan tinker --execute="require storage_path('app/analytics-demo.php');"
if ($LASTEXITCODE) { throw 'Lokale Analytics-Demo konnte nicht geladen werden.' }

Write-Host ''
Write-Host "Branch:  $PreviewBranch"
Write-Host "Git:     $($env:APP_GIT_SHA.Substring(0, 7))"
Write-Host 'Preview: http://127.0.0.1:8001'

$RunTimer.Stop()
$RunFinishedAt = Get-Date
$RunDuration = '{0:00}:{1:00}:{2:00}' -f [math]::Floor($RunTimer.Elapsed.TotalHours), $RunTimer.Elapsed.Minutes, $RunTimer.Elapsed.Seconds

Write-Host "Dauer:   $RunDuration"
Write-Host "Fertig:  $($RunFinishedAt.ToString('yyyy-MM-dd HH:mm:ss'))"
