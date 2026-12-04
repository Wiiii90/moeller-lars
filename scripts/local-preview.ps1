param(
    # Internal target used by the fixed hotfix launcher. The normal entry
    # always defaults to dev, regardless of the currently checked-out branch.
    [ValidateSet('dev', 'hotfix/v0.4.1')]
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
    if ($PreviewBranch -eq 'dev') {
        & $PSCommandPath
    } else {
        & (Join-Path $PSScriptRoot 'local-preview-hotfix.ps1')
    }
    return
}

# The same persistent local database and media are used by both previews.
# The container runs migrations on startup. Refuse a hotfix build when its
# migration source differs from current dev; do not migrate or reset data
# to compensate for a branch mismatch.
if ($PreviewBranch -eq 'hotfix/v0.4.1') {
    git fetch origin dev
    if ($LASTEXITCODE) { throw 'Cannot verify current dev migration source.' }

    $HotfixMigrations = git rev-parse 'HEAD:database/migrations'
    if ($LASTEXITCODE) { throw 'Cannot resolve hotfix migration source.' }
    $DevMigrations = git rev-parse 'FETCH_HEAD:database/migrations'
    if ($LASTEXITCODE) { throw 'Cannot resolve dev migration source.' }
    if ($HotfixMigrations -ne $DevMigrations) {
        throw 'Hotfix and dev migrations differ. Shared preview database compatibility must be reviewed before building.'
    }
}

$env:APP_GIT_SHA = (git rev-parse HEAD).Trim()
if ($LASTEXITCODE) { throw 'Git SHA konnte nicht gelesen werden.' }

$AnalyticsDemo = 'storage\app\analytics-demo.php'
if (-not (Test-Path $AnalyticsDemo)) { throw "Lokale Analytics-Demo fehlt: $AnalyticsDemo" }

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

docker volume create moeller-lars_postgres_data | Out-Null
if ($LASTEXITCODE) { throw 'Lokales PostgreSQL-Volume konnte nicht bereitgestellt werden.' }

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
