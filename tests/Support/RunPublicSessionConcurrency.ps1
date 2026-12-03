# Dedicated disposable PostgreSQL runner; never uses the persistent preview.
$ErrorActionPreference = 'Stop'
trap {
    Write-Error -ErrorRecord $_ -ErrorAction Continue
    exit 1
}
$repoPath = (Get-Location).Path
if ((git branch --show-current) -notin @('dev', 'testing') -or (git rev-parse --show-toplevel).Replace('/', '\') -ne $repoPath) {
    throw 'Run from a dev or testing checkout for the explicitly isolated Public HTTP regression.'
}
$token = [guid]::NewGuid().ToString('N')
$sourceSha = git rev-parse HEAD
if ($LASTEXITCODE -ne 0) { throw 'Cannot identify qualification source.' }
. (Join-Path $PSScriptRoot 'QualificationEvidence.ps1')
$reportDirectory = New-QualificationEvidenceDirectory -RepoPath $repoPath -Name "public-session-$token" -UseCampaignStage
$reportPath = Join-Path $reportDirectory 'qualification.log'
New-Item -ItemType File -Path $reportPath | Out-Null
Set-Content -LiteralPath $reportPath -Encoding utf8 -Value @("Source: $sourceSha", 'Suite: Public Session concurrency', "Arguments: $($args -join ' ')")
Write-Host "Qualification log: $reportPath"
$relativeRoot = "storage/framework/testing/public-session-$token"
$runtimeRoot = Join-Path $repoPath $relativeRoot
$containerName = "moeller-public-session-$token"
$databaseName = "public_session_$token"
$passwordValue = [guid]::NewGuid().ToString('N')
$oldEnvironment = @{}
$createdContainer = $false
New-Item -ItemType Directory -Path $runtimeRoot | Out-Null
try {
    $containerId = docker run -d --name $containerName --publish '127.0.0.1::5432' --tmpfs '/var/lib/postgresql/data:rw,noexec,nosuid,size=1073741824' --env "POSTGRES_DB=$databaseName" --env "POSTGRES_USER=$databaseName" --env "POSTGRES_PASSWORD=$passwordValue" postgres:17
    if ($LASTEXITCODE -ne 0) { throw 'Disposable PostgreSQL launch failed.' }
    $createdContainer = $true
    $details = (docker inspect $containerId | ConvertFrom-Json)[0]
    $binding = $details.NetworkSettings.Ports.'5432/tcp'[0]
    if ($details.Mounts.Count -ne 0 -or -not $details.HostConfig.Tmpfs.'/var/lib/postgresql/data' -or $binding.HostIp -ne '127.0.0.1') {
        throw 'Disposable PostgreSQL isolation mismatch.'
    }
    $deadline = [DateTime]::UtcNow.AddSeconds(30)
    do {
        docker exec $containerId pg_isready -h 127.0.0.1 -U $databaseName -d $databaseName | Out-Null
        if ($LASTEXITCODE -eq 0) { break }
    } while ([DateTime]::UtcNow -lt $deadline)
    if ($LASTEXITCODE -ne 0) { throw 'Disposable PostgreSQL did not become ready.' }
    $identity = docker exec --env "PGPASSWORD=$passwordValue" $containerId psql -h 127.0.0.1 -U $databaseName -d $databaseName -Atc "select current_database(),current_user,inet_server_port(),current_setting('server_version_num'),(select count(*) from information_schema.tables where table_schema='public');"
    if ($LASTEXITCODE -ne 0 -or $identity -notmatch "^$databaseName\|$databaseName\|5432\|17[0-9]+\|0$") { throw 'Initial SQL identity/schema verification failed.' }
    $clusterIdentity = docker exec --env "PGPASSWORD=$passwordValue" $containerId psql -h 127.0.0.1 -U $databaseName -d $databaseName -Atc "select system_identifier::text from pg_control_system();"
    if ($LASTEXITCODE -ne 0 -or $clusterIdentity -notmatch '^[0-9]+$') { throw 'Cluster identity verification failed.' }
    $databaseEvidence = "Verified PostgreSQL: $identity; loopback port $($binding.HostPort); tmpfs; no persistent mounts."
    Add-Content -LiteralPath $reportPath -Encoding utf8 -Value $databaseEvidence
    Write-Output $databaseEvidence
    $values = @{
        PUBLIC_SESSION_RUNTIME=$runtimeRoot; PUBLIC_SESSION_DATABASE=$databaseName; PUBLIC_SESSION_USER=$databaseName; PUBLIC_SESSION_PORT=$binding.HostPort; PUBLIC_SESSION_CLUSTER=$clusterIdentity
        SESSION_DRIVER='database'; SESSION_ENCRYPT='true'; SESSION_HTTP_ONLY='true'; SESSION_SAME_SITE='lax'; SESSION_SECURE_COOKIE='false'; CACHE_STORE='array'; PULSE_ENABLED='false'; TELESCOPE_ENABLED='false'; NIGHTWATCH_ENABLED='false'; APP_ENV='testing'; APP_KEY='base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8='
        DB_CONNECTION='pgsql'; DB_HOST='127.0.0.1'; DB_PORT=$binding.HostPort; DB_DATABASE=$databaseName; DB_USERNAME=$databaseName; DB_PASSWORD=$passwordValue; DB_URL=''
        LARAVEL_STORAGE_PATH="$runtimeRoot/storage"; MEDIA_DISK='local'; FILESYSTEM_DISK='local'; MEDIA_STORAGE_QUOTA_BYTES='1000000000'
        APP_CONFIG_CACHE="$relativeRoot/bootstrap/cache/config.php"; APP_PACKAGES_CACHE="$relativeRoot/bootstrap/cache/packages.php"; APP_SERVICES_CACHE="$relativeRoot/bootstrap/cache/services.php"; APP_EVENTS_CACHE="$relativeRoot/bootstrap/cache/events.php"; APP_ROUTES_CACHE="$relativeRoot/bootstrap/cache/routes.php"
        VIEW_COMPILED_PATH="$runtimeRoot/storage/framework/views"; LOG_CHANNEL='stderr'; TMP="$runtimeRoot/php-temp"; TEMP="$runtimeRoot/php-temp"; TMPDIR="$runtimeRoot/php-temp"
        GITHUB_ACTIONS=$null; MOELLER_LARS_DISPOSABLE_TEST_DATABASE=$null; MOELLER_LARS_PERSISTENT_PREVIEW=$null
        MOELLER_LARS_QUALIFICATION_RUNTIME=$null
        CONCURRENCY_RUNTIME=$null; CONCURRENCY_DATABASE=$null; CONCURRENCY_USER=$null; CONCURRENCY_PORT=$null; CONCURRENCY_CLUSTER=$null
    }
    foreach ($entry in $values.GetEnumerator()) {
        $oldEnvironment[$entry.Key] = [Environment]::GetEnvironmentVariable($entry.Key, 'Process')
        [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process')
    }
    foreach ($directory in @('storage/app/private','storage/app/public','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap/cache','php-temp','php-upload','phpunit-cache')) {
        New-Item -ItemType Directory -Force (Join-Path $runtimeRoot $directory) | Out-Null
    }
    New-Item -ItemType File "$runtimeRoot/.env.testing" | Out-Null
    # Each worker independently checks Laravel/PDO, PHPUnit and paths before
    # enabling disposable flags. The controller itself never boots Laravel.
    $prepareErrors = Join-Path $runtimeRoot 'prepare-stderr.log'
    php -d variables_order=EGPCS -d "sys_temp_dir=$runtimeRoot/php-temp" -d "upload_tmp_dir=$runtimeRoot/php-upload" tests/Support/PublicSessionHttpWorker.php prepare 2> $prepareErrors | Set-Content "$runtimeRoot/verified.json"
    $prepareExit = $LASTEXITCODE
    Add-Content -LiteralPath $reportPath -Encoding utf8 -Value (Get-Content -LiteralPath "$runtimeRoot/verified.json")
    if (Test-Path -LiteralPath $prepareErrors -PathType Leaf) {
        Get-Content -LiteralPath $prepareErrors | Out-File -LiteralPath $reportPath -Append -Encoding utf8
    }
    Add-Content -LiteralPath $reportPath -Encoding utf8 -Value "Prepare exit code: $prepareExit"
    if ($prepareExit -ne 0) { throw 'Positive Laravel/PDO/path verification or fixture preparation failed.' }
    if (-not (Test-Path "$runtimeRoot/fixture.json")) {
        Get-Content "$runtimeRoot/verified.json" -Tail 12
        throw 'Fixture preparation did not complete; no HTTP tests may start.'
    }
    $verified = Get-Content "$runtimeRoot/verified.json" -Raw | ConvertFrom-Json
    if ($verified.identity[0] -ne $databaseName -or $verified.identity[4] -ne $clusterIdentity) {
        throw 'Missing positive verification/fixture evidence; no HTTP tests may start.'
    }
    Get-Content "$runtimeRoot/verified.json"
    php -d variables_order=EGPCS -d "sys_temp_dir=$runtimeRoot/php-temp" -d "upload_tmp_dir=$runtimeRoot/php-upload" vendor/bin/pest tests/Integration/Publication/PublicSessionConcurrencyTest.php --cache-directory "$runtimeRoot/phpunit-cache" --log-junit "$runtimeRoot/pest-results.xml" @args 2>&1 |
        ForEach-Object { [string]$_ } | Out-File -LiteralPath $reportPath -Append -Encoding utf8
    $testExit = $LASTEXITCODE
    $junit = Join-Path $runtimeRoot 'pest-results.xml'
    if (Test-Path -LiteralPath $junit -PathType Leaf) {
        Copy-Item -LiteralPath $junit -Destination $reportDirectory
    } elseif ($testExit -eq 0) { throw 'Missing structured Public Session result.' }
    Add-Content -LiteralPath $reportPath -Encoding utf8 -Value "Test exit code: $testExit"
} finally {
    foreach ($entry in $oldEnvironment.GetEnumerator()) { [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process') }
    if ($createdContainer) {
        docker rm -f $containerId | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'Owned container cleanup failed; runtime preserved for inspection.' }
    }
    $resolvedRoot = (Resolve-Path -LiteralPath $runtimeRoot).Path
    $allowedRoot = (Resolve-Path -LiteralPath (Join-Path $repoPath 'storage/framework/testing')).Path + '\'
    if (-not $resolvedRoot.StartsWith($allowedRoot, [StringComparison]::OrdinalIgnoreCase) -or (Get-ChildItem -LiteralPath $resolvedRoot -Recurse -Force | Where-Object { $_.Attributes -band [IO.FileAttributes]::ReparsePoint })) {
        throw 'Cleanup target failed containment/reparse verification; preserved for inspection.'
    }
    # Preserve real HTTP worker diagnostics before removing the runtime.
    Get-ChildItem -LiteralPath $resolvedRoot -Filter 'http-*.log' -File | ForEach-Object {
        Add-Content -LiteralPath $reportPath -Encoding utf8 -Value "HTTP worker log: $($_.Name)"
        Get-Content -LiteralPath $_.FullName | Out-File -LiteralPath $reportPath -Append -Encoding utf8
    }
    Remove-Item -LiteralPath $resolvedRoot -Recurse -Force
    Add-Content -LiteralPath $reportPath -Encoding utf8 -Value 'Cleanup: owned container and runtime removed.'
}
Get-Content -LiteralPath $reportPath -Tail 16 | ForEach-Object {
    if ($_.Length -gt 500) { Write-Output ($_.Substring(0, 500) + ' ... (see log)') }
    else { Write-Output $_ }
}
Write-Host "Qualification log: $reportPath"
Write-Host "Test exit code: $testExit"
exit $testExit
