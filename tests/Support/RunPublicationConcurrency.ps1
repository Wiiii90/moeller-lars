# Dedicated disposable PostgreSQL runner; never uses the persistent preview.
$ErrorActionPreference = 'Stop'
trap {
    Write-Error -ErrorRecord $_ -ErrorAction Continue
    exit 1
}
$QualificationSuite = $null
if ($args.Count -gt 0 -and $args[0] -eq '-QualificationSuite') {
    if ($args.Count -lt 2 -or $args[1] -notin @('Schema', 'Unit', 'Migration', 'Integration', 'Feature', 'Browser', 'Analyse')) {
        throw 'Specify Schema, Unit, Migration, Integration, Feature, Browser, or Analyse after -QualificationSuite.'
    }
    $QualificationSuite = $args[1]
    $args = @($args | Select-Object -Skip 2)
}

$linux = $args.Count -gt 0 -and $args[0] -eq '-Linux'
if ($linux) { $args = @($args | Select-Object -Skip 1) }
$linux = $linux -or $QualificationSuite -in @('Browser', 'Analyse')
$preflightOnly = $QualificationSuite -and $args.Count -eq 1 -and $args[0] -eq '-PreflightOnly'
if ($preflightOnly) { $args = @() }
if ($QualificationSuite -eq 'Browser' -and -not $preflightOnly) {
    # A real UI Commit publishes the entire snapshot. Never run multiple
    # projects (or a wildcard/all-project invocation) on one disposable seed.
    $projectOptions = @($args | Where-Object { $_ -eq '--project' -or $_ -like '--project=*' })
    if ($projectOptions.Count -ne 1 -or $projectOptions[0] -notmatch '^--project=(component-chromium|e2e-chromium|e2e-chromium-publication|e2e-webkit-desktop|e2e-webkit-mobile|e2e-chromium-mobile|profiling-chromium)if ($QualificationSuite -eq 'Analyse' -and $args.Count -gt 0) {
    throw 'Analyse uses the canonical PHPStan configuration with an isolated cache; extra arguments are not accepted.'
}
$repoPath = (Get-Location).Path
if ((git branch --show-current) -notin @('dev', 'testing') -or (git rev-parse --show-toplevel).Replace('/', '\') -ne $repoPath) {
    throw 'Run from the root of the dev or testing checkout; only disposable PostgreSQL and isolated runtime paths are permitted.'
}
$rootEnvironmentFiles = @()
if ($QualificationSuite) {
    $rootEnvironmentFiles = @(Get-ChildItem -LiteralPath $repoPath -Force | Where-Object { $_.Name -in @('.env', '.env.testing') })
    if ($rootEnvironmentFiles.Count -gt 0 -and -not $linux) {
        throw 'Native qualification requires a checkout without application environment files. Use the isolated Linux mode; do not move or delete the files.'
    }
    foreach ($file in $rootEnvironmentFiles) {
        if ($file.PSIsContainer -or ($file.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
            throw 'Qualification cannot safely mask a non-regular application environment file.'
        }
    }
}
function Get-IsolatedContainerArguments {
    $options = @('--network', "container:$containerId", '--workdir', $containerApp,
        '--mount', "type=bind,source=$repoPath,target=$containerApp,readonly",
        '--mount', "type=bind,source=$runtimeRoot,target=$containerRoot")
    # Hide existing application environment files inside the disposable Linux
    # container only. The checkout and its original files remain untouched.
    foreach ($file in $rootEnvironmentFiles) {
        $options += @('--mount', "type=bind,source=$runtimeRoot/.env.testing,target=$containerApp/$($file.Name),readonly")
    }
    foreach ($entry in $values.GetEnumerator()) {
        $value = [Environment]::GetEnvironmentVariable($entry.Key, 'Process')
        if ($null -eq $value) { continue }
        $value = $value.Replace($runtimeRoot, $containerRoot)
        if ($entry.Key -in @('DB_PORT', 'CONCURRENCY_PORT')) { $value = '5432' }
        if ($entry.Key -in @('CONCURRENCY_RUNTIME', 'MOELLER_LARS_QUALIFICATION_RUNTIME') -and $value -ne '') {
            if ($value -ne $containerRoot) { throw 'Qualification runtime was not mapped to the exact container path.' }
        }
        $options += @('--env', "$($entry.Key)=$value")
    }
    return $options
}

function Invoke-QualificationPhp {
    if (-not $linux) {
        php @phpOptions @args
        return
    }

    $containerArgs = Get-IsolatedContainerArguments
    if ($QualificationSuite -eq 'Browser') { $containerArgs += @('--user', 'www-data') }
    $linuxArgs = @($args | ForEach-Object { $_.Replace($runtimeRoot, $containerRoot) })
    docker run --rm --entrypoint php @containerArgs moeller-lars-local-preview:latest `
        -d memory_limit=512M -d variables_order=EGPCS `
        -d "sys_temp_dir=$containerRoot/php-temp" -d "upload_tmp_dir=$containerRoot/php-upload" @linuxArgs
}

$token = [guid]::NewGuid().ToString('N')
# Keep diagnostics outside the disposable runtime and checkout. Capture the host
# temp path before the runner replaces TMP/TEMP for application isolation.
$reportPath = Join-Path ([IO.Path]::GetTempPath()) "moeller-qualification-$token.log"
$sourceSha = git rev-parse HEAD
if ($LASTEXITCODE -ne 0) { throw 'Cannot identify qualification source.' }
New-Item -ItemType File -Path $reportPath | Out-Null
Set-Content -LiteralPath $reportPath -Encoding utf8 -Value @(
    "Source: $sourceSha"
    "Suite: $QualificationSuite"
    "Arguments: $($args -join ' ')"
)
Write-Host "Qualification source: $sourceSha"
Write-Host "Qualification log: $reportPath"
$relativeRoot = "storage/framework/testing/concurrency-$token"
$runtimeRoot = Join-Path $repoPath $relativeRoot
$containerApp = '/var/www/html'
$containerRoot = "$containerApp/$relativeRoot"
$containerName = "moeller-concurrency-$token"
$databaseName = "concurrency_$token"
$passwordValue = [guid]::NewGuid().ToString('N')
$oldEnvironment = @{}
$createdContainer = $false
$browserServer = $null
New-Item -ItemType Directory -Path $runtimeRoot | Out-Null
try {
    $ports = @('--publish', '127.0.0.1::5432')
    if ($QualificationSuite -eq 'Browser') { $ports += @('--publish', '127.0.0.1::8080') }
    $containerId = docker run -d --name $containerName @ports --tmpfs '/var/lib/postgresql/data:rw,noexec,nosuid,size=1073741824' --env "POSTGRES_DB=$databaseName" --env "POSTGRES_USER=$databaseName" --env "POSTGRES_PASSWORD=$passwordValue" postgres:17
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
    $clusterIdentity = docker exec --env "PGPASSWORD=$passwordValue" $containerId psql -h 127.0.0.1 -U $databaseName -d $databaseName -Atc 'select system_identifier::text from pg_control_system();'
    if ($LASTEXITCODE -ne 0 -or $clusterIdentity -notmatch '^[0-9]+$') { throw 'Cluster identity verification failed.' }
    $databaseEvidence = "Verified PostgreSQL: $identity; loopback port $($binding.HostPort); tmpfs; no persistent mounts."
    Add-Content -LiteralPath $reportPath -Encoding utf8 -Value $databaseEvidence
    Write-Output $databaseEvidence
    $values = @{
        CONCURRENCY_CLUSTER=$clusterIdentity; CONCURRENCY_RUNTIME=$runtimeRoot; CONCURRENCY_DATABASE=$databaseName; CONCURRENCY_USER=$databaseName; CONCURRENCY_PORT=$binding.HostPort
        APP_ENV='testing'; CACHE_STORE='array'; SESSION_DRIVER='array'; APP_KEY='base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8='
        DB_CONNECTION='pgsql'; DB_HOST='127.0.0.1'; DB_PORT=$binding.HostPort; DB_DATABASE=$databaseName; DB_USERNAME=$databaseName; DB_PASSWORD=$passwordValue; DB_URL=''
        LARAVEL_STORAGE_PATH="$runtimeRoot/storage"; MEDIA_DISK='local'; FILESYSTEM_DISK='local'; MEDIA_STORAGE_QUOTA_BYTES='1000000000'
        APP_CONFIG_CACHE="$relativeRoot/bootstrap/cache/config.php"; APP_PACKAGES_CACHE="$relativeRoot/bootstrap/cache/packages.php"; APP_SERVICES_CACHE="$relativeRoot/bootstrap/cache/services.php"; APP_EVENTS_CACHE="$relativeRoot/bootstrap/cache/events.php"; APP_ROUTES_CACHE="$relativeRoot/bootstrap/cache/routes.php"
        VIEW_COMPILED_PATH="$runtimeRoot/storage/framework/views"; LOG_CHANNEL='stderr'; TMP="$runtimeRoot/php-temp"; TEMP="$runtimeRoot/php-temp"; TMPDIR="$runtimeRoot/php-temp"
        # Explicit values override ENV inherited from the local-preview image.
        # Destructive flags are enabled only after verified preflight (or by
        # independently verified dedicated actor processes).
        GITHUB_ACTIONS='false'; MOELLER_LARS_DISPOSABLE_TEST_DATABASE='0'; MOELLER_LARS_PERSISTENT_PREVIEW='0'
        MOELLER_LARS_QUALIFICATION_RUNTIME=$null
        PUBLIC_SESSION_RUNTIME=$null; PUBLIC_SESSION_DATABASE=$null; PUBLIC_SESSION_USER=$null; PUBLIC_SESSION_PORT=$null; PUBLIC_SESSION_CLUSTER=$null
    }
    if ($QualificationSuite) {
        # All qualification modes, including Browser's www-data preflight,
        # must receive the same explicit verified runtime marker.
        $values.MOELLER_LARS_QUALIFICATION_RUNTIME = $runtimeRoot
    }
    if ($QualificationSuite -eq 'Browser') {
        $browserBinding = $details.NetworkSettings.Ports.'8080/tcp'[0]
        if ($browserBinding.HostIp -ne '127.0.0.1') { throw 'Browser binding is not loopback.' }
        $browserUrl = "http://127.0.0.1:$($browserBinding.HostPort)"
        $values.APP_URL = $browserUrl
        $values.PLAYWRIGHT_BASE_URL = $browserUrl
        $values.SESSION_DRIVER = 'file'
        $values.BCRYPT_ROUNDS = '4'
        $values.MOELLER_LARS_BROWSER_PROFILE = '1'
        $values.PLAYWRIGHT_ADMIN_EMAIL = 'playwright-admin@example.test'
        $values.PLAYWRIGHT_ADMIN_PASSWORD = [guid]::NewGuid().ToString('N') + '!Aa7'
        $values.PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE = "$runtimeRoot/storage/app/private/browser-public-media.json"
        $values.PLAYWRIGHT_DATABASE_CONTAINER = $containerId
        $values.PLAYWRIGHT_DATABASE_NAME = $databaseName
        $values.PLAYWRIGHT_DATABASE_USER = $databaseName
        $values.MATOMO_TRACKING_ENABLED = 'false'
        $values.MATOMO_REPORTING_ENABLED = 'false'
    }
    if ($QualificationSuite -eq 'Analyse') {
        $values.MAIL_MAILER = 'array'
        $values.QUEUE_CONNECTION = 'sync'
        $values.PULSE_ENABLED = 'false'
        $values.TELESCOPE_ENABLED = 'false'
        $values.NIGHTWATCH_ENABLED = 'false'
        $values.MATOMO_TRACKING_ENABLED = 'false'
        $values.MATOMO_REPORTING_ENABLED = 'false'
    }
    foreach ($entry in $values.GetEnumerator()) {
        $oldEnvironment[$entry.Key] = [Environment]::GetEnvironmentVariable($entry.Key, 'Process')
        [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process')
    }
    foreach ($directory in @('storage/app/private','storage/app/public','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap/cache','php-temp','php-upload','phpunit-cache')) {
        New-Item -ItemType Directory -Force (Join-Path $runtimeRoot $directory) | Out-Null
    }
    New-Item -ItemType File "$runtimeRoot/.env.testing" | Out-Null
    $phpOptions = @('-d', 'memory_limit=512M', '-d', 'variables_order=EGPCS', '-d', "sys_temp_dir=$runtimeRoot/php-temp", '-d', "upload_tmp_dir=$runtimeRoot/php-upload")
    if ($QualificationSuite) {
        $response = Invoke-QualificationPhp tests/Support/PublicationConcurrencyWorker.php '{"operation":"verify-qualification"}'
        $preflightExit = $LASTEXITCODE
        Add-Content -LiteralPath $reportPath -Encoding utf8 -Value $response
        if ($preflightExit -ne 0) { Write-Output $response; throw 'Effective isolation verification failed.' }
        $evidence = @($response | ForEach-Object { ConvertFrom-Json -InputObject $_ })
        if ($evidence.Count -ne 2 -or $evidence[0].phase -ne 'verified' -or $evidence[1].phase -ne 'result' -or
            $evidence[1].ok -ne $true -or $evidence[1].cluster -ne $clusterIdentity -or
            $evidence[1].root_environment_isolated -ne $true -or
            $evidence[1].preview_disabled -ne $true -or $evidence[1].destructive_flags_disabled -ne $true) {
            throw 'Missing positive effective isolation evidence; Pest will not start.'
        }
        Write-Host "Effective Laravel/cluster/runtime isolation verified. Full evidence: $reportPath"
        if ($preflightOnly) {
            # No migrations, seeding or tests: short end-to-end safety proof.
            Add-Content -LiteralPath $reportPath -Encoding utf8 -Value 'Preflight-only: passed; no tests executed.'
        } else {
            # Dedicated concurrency cases retain their own setup and isolation.
            foreach ($key in @('CONCURRENCY_CLUSTER', 'CONCURRENCY_RUNTIME', 'CONCURRENCY_DATABASE', 'CONCURRENCY_USER', 'CONCURRENCY_PORT')) {
                [Environment]::SetEnvironmentVariable($key, $null, 'Process')
            }
            $env:GITHUB_ACTIONS = 'true'
            $env:MOELLER_LARS_DISPOSABLE_TEST_DATABASE = '1'
            if ($QualificationSuite -eq 'Schema') {
                # Explicit clean forward chain on this proven empty cluster.
                # Do not bypass historical migrations or seed over their failures.
                Write-Output "Schema qualification source: $(git rev-parse HEAD)"
                if (git status --porcelain --untracked-files=no) { throw 'Schema qualification requires a clean tracked checkout.' }
                Invoke-QualificationPhp artisan migrate --force
                if ($LASTEXITCODE -ne 0) { throw 'Clean forward migration chain failed; catalog verification blocked.' }
                Invoke-QualificationPhp artisan migrate:status
                if ($LASTEXITCODE -ne 0) { throw 'Migration status verification failed.' }
                # The existing Docs exporter is read-only. Reuse it for catalog
                # counts; full catalog/ER publication remains Docs-owned.
                $catalogPort = if ($linux) { '5432' } else { $binding.HostPort }
                $catalogValues = @{
                    ARCH_DOC_DB_DSN="pgsql:host=127.0.0.1;port=$catalogPort;dbname=$databaseName"
                    ARCH_DOC_DB_USER=$databaseName; ARCH_DOC_DB_PASSWORD=$passwordValue
                    ARCH_DOC_DB_DISPOSABLE='1'
                }
                foreach ($entry in $catalogValues.GetEnumerator()) {
                    $oldEnvironment[$entry.Key] = [Environment]::GetEnvironmentVariable($entry.Key, 'Process')
                    [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process')
                    $values[$entry.Key] = $entry.Value
                }
                Invoke-QualificationPhp scripts/export-architecture-postgres.php --summary
                if ($LASTEXITCODE -ne 0) { throw 'Read-only PostgreSQL catalog summary failed.' }
            } elseif ($QualificationSuite -eq 'Analyse') {
                # Larastan boots the real application. The same verified, masked
                # read-only checkout and disposable DB are used for that boot.
                # Include the canonical config, overriding only the cache path.
                New-Item -ItemType Directory -Path "$runtimeRoot/phpstan-cache" | Out-Null
                $analysisConfig = "$runtimeRoot/phpstan-qualification.neon"
                Set-Content -LiteralPath $analysisConfig -Encoding ascii -Value @(
                    'includes:'
                    "    - $containerApp/phpstan.neon"
                    'parameters:'
                    "    tmpDir: $containerRoot/phpstan-cache"
                )
                Invoke-QualificationPhp vendor/bin/phpstan analyse --memory-limit=1G --configuration $analysisConfig 2>&1 |
                    ForEach-Object { [string]$_ } | Out-File -LiteralPath $reportPath -Append -Encoding utf8
            } elseif ($QualificationSuite -eq 'Browser') {
                Invoke-QualificationPhp artisan migrate --force
                if ($LASTEXITCODE -ne 0) { throw 'Browser database migration failed.' }
                Invoke-QualificationPhp artisan db:seed '--class=Database\Seeders\BrowserProfilingSeeder' --force
                if ($LASTEXITCODE -ne 0 -or -not (Test-Path -LiteralPath $env:PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE)) {
                    throw 'Browser fixture preparation failed.'
                }
                $vhost = (Get-Content -LiteralPath 'docker/apache-vhost.conf' -Raw).Replace(
                    'XSendFilePath /var/www/html/storage/app/private',
                    "XSendFilePath $containerRoot/storage/app/private"
                )
                Set-Content -LiteralPath "$runtimeRoot/browser-vhost.conf" -Value $vhost -Encoding ascii
                $containerArgs = Get-IsolatedContainerArguments
                $browserServer = docker run -d --entrypoint apache2-foreground @containerArgs `
                    --mount "type=bind,source=$runtimeRoot/browser-vhost.conf,target=/etc/apache2/sites-available/000-default.conf,readonly" `
                    moeller-lars-local-preview:latest
                if ($LASTEXITCODE -ne 0) { throw 'Unable to start isolated Apache.' }
                $ready = $false
                for ($attempt = 0; $attempt -lt 30; $attempt++) {

                    try {
                        $ready = (Invoke-WebRequest "$browserUrl/up" -TimeoutSec 2).StatusCode -eq 200
                        if ($ready) { break }
                    } catch { Start-Sleep -Seconds 1 }
                }
                if (-not $ready) {
                    docker logs --tail 15 $browserServer
                    throw 'The isolated browser server did not become ready.'
                }
                $login = Invoke-WebRequest "$browserUrl/admin/login" -TimeoutSec 60
                if ($login.StatusCode -ne 200 -or $login.Content -notmatch 'type="password"') {
                    throw 'The isolated Admin login form did not become ready.'
                }
                Write-Host "Running Browser checks; output is being written to $reportPath"
                npm.cmd run test:browser -- @args 2>&1 | ForEach-Object {
                    $line = [string]$_
                    $line
                    # Keep full failure diagnostics in the file; mirror only
                    # the line reporter's progress and failure headings.
                    $plain = $line -replace '\x1b\[[0-?]*[ -/]*[@-~]', ''
                    if ($plain -match '^\s*(?:Running \d+ tests? using \d+ workers?|\[\d+/\d+\]|\d+\) \[|\d+ (?:failed|passed|skipped|flaky)\b)') {
                        Write-Host $plain.Trim()
                    }
                } | Out-File -LiteralPath $reportPath -Append -Encoding utf8
            } else {
                Write-Host "Running $QualificationSuite checks; output is being written to $reportPath"
                Invoke-QualificationPhp vendor/bin/pest "--testsuite=$QualificationSuite" --cache-directory "$runtimeRoot/phpunit-cache" @args 2>&1 |
                    ForEach-Object { [string]$_ } | Out-File -LiteralPath $reportPath -Append -Encoding utf8
            }
        }
    } else {
        # Each worker verifies its own connection before enabling disposable flags.
        Write-Host "Running Publication concurrency checks; output is being written to $reportPath"
        Invoke-QualificationPhp vendor/bin/pest tests/Integration/Publication/PublicationConcurrencyTest.php --cache-directory "$runtimeRoot/phpunit-cache" @args 2>&1 |
            ForEach-Object { [string]$_ } | Out-File -LiteralPath $reportPath -Append -Encoding utf8
    }
    $testExit = if ($preflightOnly) { 0 } else { $LASTEXITCODE }
    Add-Content -LiteralPath $reportPath -Encoding utf8 -Value "Test exit code: $testExit"
} finally {
    $cleanupFailed = $false
    if ($browserServer) {
        docker rm -f $browserServer | Out-Null
        if ($LASTEXITCODE -ne 0) { $cleanupFailed = $true }
    }
    foreach ($entry in $oldEnvironment.GetEnumerator()) { [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process') }
    if ($createdContainer) {
        docker rm -f $containerId | Out-Null
        if ($LASTEXITCODE -ne 0) { $cleanupFailed = $true }
    }
    if ($cleanupFailed) { throw 'Owned container cleanup failed; runtime preserved for inspection.' }
    $resolvedRoot = (Resolve-Path -LiteralPath $runtimeRoot).Path
    $allowedRoot = (Resolve-Path -LiteralPath (Join-Path $repoPath 'storage/framework/testing')).Path + '\'
    if (-not $resolvedRoot.StartsWith($allowedRoot, [StringComparison]::OrdinalIgnoreCase) -or (Get-ChildItem -LiteralPath $resolvedRoot -Recurse -Force | Where-Object { $_.Attributes -band [IO.FileAttributes]::ReparsePoint })) {
        throw 'Cleanup target failed containment/reparse verification; preserved for inspection.'
    }
    Remove-Item -LiteralPath $resolvedRoot -Recurse -Force
}
# Never stream an entire failure report into the terminal scrollback.
Get-Content -LiteralPath $reportPath -Tail 16 | ForEach-Object {
    if ($_.Length -gt 500) { Write-Output ($_.Substring(0, 500) + ' ... (see log)') }
    else { Write-Output $_ }
}
Write-Host "Qualification log: $reportPath"
exit $testExit
) {
        throw 'Browser qualification requires exactly one explicit --project=<configured-project>; use the campaign for independent seeds.'
    }
}
if ($QualificationSuite -eq 'Analyse' -and $args.Count -gt 0) {
    throw 'Analyse uses the canonical PHPStan configuration with an isolated cache; extra arguments are not accepted.'
}
$repoPath = (Get-Location).Path
if ((git branch --show-current) -notin @('dev', 'testing') -or (git rev-parse --show-toplevel).Replace('/', '\') -ne $repoPath) {
    throw 'Run from the root of the dev or testing checkout; only disposable PostgreSQL and isolated runtime paths are permitted.'
}
$rootEnvironmentFiles = @()
if ($QualificationSuite) {
    $rootEnvironmentFiles = @(Get-ChildItem -LiteralPath $repoPath -Force | Where-Object { $_.Name -in @('.env', '.env.testing') })
    if ($rootEnvironmentFiles.Count -gt 0 -and -not $linux) {
        throw 'Native qualification requires a checkout without application environment files. Use the isolated Linux mode; do not move or delete the files.'
    }
    foreach ($file in $rootEnvironmentFiles) {
        if ($file.PSIsContainer -or ($file.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
            throw 'Qualification cannot safely mask a non-regular application environment file.'
        }
    }
}
function Get-IsolatedContainerArguments {
    $options = @('--network', "container:$containerId", '--workdir', $containerApp,
        '--mount', "type=bind,source=$repoPath,target=$containerApp,readonly",
        '--mount', "type=bind,source=$runtimeRoot,target=$containerRoot")
    # Hide existing application environment files inside the disposable Linux
    # container only. The checkout and its original files remain untouched.
    foreach ($file in $rootEnvironmentFiles) {
        $options += @('--mount', "type=bind,source=$runtimeRoot/.env.testing,target=$containerApp/$($file.Name),readonly")
    }
    foreach ($entry in $values.GetEnumerator()) {
        $value = [Environment]::GetEnvironmentVariable($entry.Key, 'Process')
        if ($null -eq $value) { continue }
        $value = $value.Replace($runtimeRoot, $containerRoot)
        if ($entry.Key -in @('DB_PORT', 'CONCURRENCY_PORT')) { $value = '5432' }
        if ($entry.Key -in @('CONCURRENCY_RUNTIME', 'MOELLER_LARS_QUALIFICATION_RUNTIME') -and $value -ne '') {
            if ($value -ne $containerRoot) { throw 'Qualification runtime was not mapped to the exact container path.' }
        }
        $options += @('--env', "$($entry.Key)=$value")
    }
    return $options
}

function Invoke-QualificationPhp {
    if (-not $linux) {
        php @phpOptions @args
        return
    }

    $containerArgs = Get-IsolatedContainerArguments
    if ($QualificationSuite -eq 'Browser') { $containerArgs += @('--user', 'www-data') }
    $linuxArgs = @($args | ForEach-Object { $_.Replace($runtimeRoot, $containerRoot) })
    docker run --rm --entrypoint php @containerArgs moeller-lars-local-preview:latest `
        -d memory_limit=512M -d variables_order=EGPCS `
        -d "sys_temp_dir=$containerRoot/php-temp" -d "upload_tmp_dir=$containerRoot/php-upload" @linuxArgs
}

$token = [guid]::NewGuid().ToString('N')
# Keep diagnostics outside the disposable runtime and checkout. Capture the host
# temp path before the runner replaces TMP/TEMP for application isolation.
$reportPath = Join-Path ([IO.Path]::GetTempPath()) "moeller-qualification-$token.log"
$sourceSha = git rev-parse HEAD
if ($LASTEXITCODE -ne 0) { throw 'Cannot identify qualification source.' }
New-Item -ItemType File -Path $reportPath | Out-Null
Set-Content -LiteralPath $reportPath -Encoding utf8 -Value @(
    "Source: $sourceSha"
    "Suite: $QualificationSuite"
    "Arguments: $($args -join ' ')"
)
Write-Host "Qualification source: $sourceSha"
Write-Host "Qualification log: $reportPath"
$relativeRoot = "storage/framework/testing/concurrency-$token"
$runtimeRoot = Join-Path $repoPath $relativeRoot
$containerApp = '/var/www/html'
$containerRoot = "$containerApp/$relativeRoot"
$containerName = "moeller-concurrency-$token"
$databaseName = "concurrency_$token"
$passwordValue = [guid]::NewGuid().ToString('N')
$oldEnvironment = @{}
$createdContainer = $false
$browserServer = $null
New-Item -ItemType Directory -Path $runtimeRoot | Out-Null
try {
    $ports = @('--publish', '127.0.0.1::5432')
    if ($QualificationSuite -eq 'Browser') { $ports += @('--publish', '127.0.0.1::8080') }
    $containerId = docker run -d --name $containerName @ports --tmpfs '/var/lib/postgresql/data:rw,noexec,nosuid,size=1073741824' --env "POSTGRES_DB=$databaseName" --env "POSTGRES_USER=$databaseName" --env "POSTGRES_PASSWORD=$passwordValue" postgres:17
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
    $clusterIdentity = docker exec --env "PGPASSWORD=$passwordValue" $containerId psql -h 127.0.0.1 -U $databaseName -d $databaseName -Atc 'select system_identifier::text from pg_control_system();'
    if ($LASTEXITCODE -ne 0 -or $clusterIdentity -notmatch '^[0-9]+$') { throw 'Cluster identity verification failed.' }
    $databaseEvidence = "Verified PostgreSQL: $identity; loopback port $($binding.HostPort); tmpfs; no persistent mounts."
    Add-Content -LiteralPath $reportPath -Encoding utf8 -Value $databaseEvidence
    Write-Output $databaseEvidence
    $values = @{
        CONCURRENCY_CLUSTER=$clusterIdentity; CONCURRENCY_RUNTIME=$runtimeRoot; CONCURRENCY_DATABASE=$databaseName; CONCURRENCY_USER=$databaseName; CONCURRENCY_PORT=$binding.HostPort
        APP_ENV='testing'; CACHE_STORE='array'; SESSION_DRIVER='array'; APP_KEY='base64:AAECAwQFBgcICQoLDA0ODxAREhMUFRYXGBkaGxwdHh8='
        DB_CONNECTION='pgsql'; DB_HOST='127.0.0.1'; DB_PORT=$binding.HostPort; DB_DATABASE=$databaseName; DB_USERNAME=$databaseName; DB_PASSWORD=$passwordValue; DB_URL=''
        LARAVEL_STORAGE_PATH="$runtimeRoot/storage"; MEDIA_DISK='local'; FILESYSTEM_DISK='local'; MEDIA_STORAGE_QUOTA_BYTES='1000000000'
        APP_CONFIG_CACHE="$relativeRoot/bootstrap/cache/config.php"; APP_PACKAGES_CACHE="$relativeRoot/bootstrap/cache/packages.php"; APP_SERVICES_CACHE="$relativeRoot/bootstrap/cache/services.php"; APP_EVENTS_CACHE="$relativeRoot/bootstrap/cache/events.php"; APP_ROUTES_CACHE="$relativeRoot/bootstrap/cache/routes.php"
        VIEW_COMPILED_PATH="$runtimeRoot/storage/framework/views"; LOG_CHANNEL='stderr'; TMP="$runtimeRoot/php-temp"; TEMP="$runtimeRoot/php-temp"; TMPDIR="$runtimeRoot/php-temp"
        # Explicit values override ENV inherited from the local-preview image.
        # Destructive flags are enabled only after verified preflight (or by
        # independently verified dedicated actor processes).
        GITHUB_ACTIONS='false'; MOELLER_LARS_DISPOSABLE_TEST_DATABASE='0'; MOELLER_LARS_PERSISTENT_PREVIEW='0'
        MOELLER_LARS_QUALIFICATION_RUNTIME=$null
        PUBLIC_SESSION_RUNTIME=$null; PUBLIC_SESSION_DATABASE=$null; PUBLIC_SESSION_USER=$null; PUBLIC_SESSION_PORT=$null; PUBLIC_SESSION_CLUSTER=$null
    }
    if ($QualificationSuite) {
        # All qualification modes, including Browser's www-data preflight,
        # must receive the same explicit verified runtime marker.
        $values.MOELLER_LARS_QUALIFICATION_RUNTIME = $runtimeRoot
    }
    if ($QualificationSuite -eq 'Browser') {
        $browserBinding = $details.NetworkSettings.Ports.'8080/tcp'[0]
        if ($browserBinding.HostIp -ne '127.0.0.1') { throw 'Browser binding is not loopback.' }
        $browserUrl = "http://127.0.0.1:$($browserBinding.HostPort)"
        $values.APP_URL = $browserUrl
        $values.PLAYWRIGHT_BASE_URL = $browserUrl
        $values.SESSION_DRIVER = 'file'
        $values.BCRYPT_ROUNDS = '4'
        $values.MOELLER_LARS_BROWSER_PROFILE = '1'
        $values.PLAYWRIGHT_ADMIN_EMAIL = 'playwright-admin@example.test'
        $values.PLAYWRIGHT_ADMIN_PASSWORD = [guid]::NewGuid().ToString('N') + '!Aa7'
        $values.PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE = "$runtimeRoot/storage/app/private/browser-public-media.json"
        $values.PLAYWRIGHT_DATABASE_CONTAINER = $containerId
        $values.PLAYWRIGHT_DATABASE_NAME = $databaseName
        $values.PLAYWRIGHT_DATABASE_USER = $databaseName
        $values.MATOMO_TRACKING_ENABLED = 'false'
        $values.MATOMO_REPORTING_ENABLED = 'false'
    }
    if ($QualificationSuite -eq 'Analyse') {
        $values.MAIL_MAILER = 'array'
        $values.QUEUE_CONNECTION = 'sync'
        $values.PULSE_ENABLED = 'false'
        $values.TELESCOPE_ENABLED = 'false'
        $values.NIGHTWATCH_ENABLED = 'false'
        $values.MATOMO_TRACKING_ENABLED = 'false'
        $values.MATOMO_REPORTING_ENABLED = 'false'
    }
    foreach ($entry in $values.GetEnumerator()) {
        $oldEnvironment[$entry.Key] = [Environment]::GetEnvironmentVariable($entry.Key, 'Process')
        [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process')
    }
    foreach ($directory in @('storage/app/private','storage/app/public','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap/cache','php-temp','php-upload','phpunit-cache')) {
        New-Item -ItemType Directory -Force (Join-Path $runtimeRoot $directory) | Out-Null
    }
    New-Item -ItemType File "$runtimeRoot/.env.testing" | Out-Null
    $phpOptions = @('-d', 'memory_limit=512M', '-d', 'variables_order=EGPCS', '-d', "sys_temp_dir=$runtimeRoot/php-temp", '-d', "upload_tmp_dir=$runtimeRoot/php-upload")
    if ($QualificationSuite) {
        $response = Invoke-QualificationPhp tests/Support/PublicationConcurrencyWorker.php '{"operation":"verify-qualification"}'
        $preflightExit = $LASTEXITCODE
        Add-Content -LiteralPath $reportPath -Encoding utf8 -Value $response
        if ($preflightExit -ne 0) { Write-Output $response; throw 'Effective isolation verification failed.' }
        $evidence = @($response | ForEach-Object { ConvertFrom-Json -InputObject $_ })
        if ($evidence.Count -ne 2 -or $evidence[0].phase -ne 'verified' -or $evidence[1].phase -ne 'result' -or
            $evidence[1].ok -ne $true -or $evidence[1].cluster -ne $clusterIdentity -or
            $evidence[1].root_environment_isolated -ne $true -or
            $evidence[1].preview_disabled -ne $true -or $evidence[1].destructive_flags_disabled -ne $true) {
            throw 'Missing positive effective isolation evidence; Pest will not start.'
        }
        Write-Host "Effective Laravel/cluster/runtime isolation verified. Full evidence: $reportPath"
        if ($preflightOnly) {
            # No migrations, seeding or tests: short end-to-end safety proof.
            Add-Content -LiteralPath $reportPath -Encoding utf8 -Value 'Preflight-only: passed; no tests executed.'
        } else {
            # Dedicated concurrency cases retain their own setup and isolation.
            foreach ($key in @('CONCURRENCY_CLUSTER', 'CONCURRENCY_RUNTIME', 'CONCURRENCY_DATABASE', 'CONCURRENCY_USER', 'CONCURRENCY_PORT')) {
                [Environment]::SetEnvironmentVariable($key, $null, 'Process')
            }
            $env:GITHUB_ACTIONS = 'true'
            $env:MOELLER_LARS_DISPOSABLE_TEST_DATABASE = '1'
            if ($QualificationSuite -eq 'Schema') {
                # Explicit clean forward chain on this proven empty cluster.
                # Do not bypass historical migrations or seed over their failures.
                Write-Output "Schema qualification source: $(git rev-parse HEAD)"
                if (git status --porcelain --untracked-files=no) { throw 'Schema qualification requires a clean tracked checkout.' }
                Invoke-QualificationPhp artisan migrate --force
                if ($LASTEXITCODE -ne 0) { throw 'Clean forward migration chain failed; catalog verification blocked.' }
                Invoke-QualificationPhp artisan migrate:status
                if ($LASTEXITCODE -ne 0) { throw 'Migration status verification failed.' }
                # The existing Docs exporter is read-only. Reuse it for catalog
                # counts; full catalog/ER publication remains Docs-owned.
                $catalogPort = if ($linux) { '5432' } else { $binding.HostPort }
                $catalogValues = @{
                    ARCH_DOC_DB_DSN="pgsql:host=127.0.0.1;port=$catalogPort;dbname=$databaseName"
                    ARCH_DOC_DB_USER=$databaseName; ARCH_DOC_DB_PASSWORD=$passwordValue
                    ARCH_DOC_DB_DISPOSABLE='1'
                }
                foreach ($entry in $catalogValues.GetEnumerator()) {
                    $oldEnvironment[$entry.Key] = [Environment]::GetEnvironmentVariable($entry.Key, 'Process')
                    [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process')
                    $values[$entry.Key] = $entry.Value
                }
                Invoke-QualificationPhp scripts/export-architecture-postgres.php --summary
                if ($LASTEXITCODE -ne 0) { throw 'Read-only PostgreSQL catalog summary failed.' }
            } elseif ($QualificationSuite -eq 'Analyse') {
                # Larastan boots the real application. The same verified, masked
                # read-only checkout and disposable DB are used for that boot.
                # Include the canonical config, overriding only the cache path.
                New-Item -ItemType Directory -Path "$runtimeRoot/phpstan-cache" | Out-Null
                $analysisConfig = "$runtimeRoot/phpstan-qualification.neon"
                Set-Content -LiteralPath $analysisConfig -Encoding ascii -Value @(
                    'includes:'
                    "    - $containerApp/phpstan.neon"
                    'parameters:'
                    "    tmpDir: $containerRoot/phpstan-cache"
                )
                Invoke-QualificationPhp vendor/bin/phpstan analyse --memory-limit=1G --configuration $analysisConfig 2>&1 |
                    ForEach-Object { [string]$_ } | Out-File -LiteralPath $reportPath -Append -Encoding utf8
            } elseif ($QualificationSuite -eq 'Browser') {
                Invoke-QualificationPhp artisan migrate --force
                if ($LASTEXITCODE -ne 0) { throw 'Browser database migration failed.' }
                Invoke-QualificationPhp artisan db:seed '--class=Database\Seeders\BrowserProfilingSeeder' --force
                if ($LASTEXITCODE -ne 0 -or -not (Test-Path -LiteralPath $env:PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE)) {
                    throw 'Browser fixture preparation failed.'
                }
                $vhost = (Get-Content -LiteralPath 'docker/apache-vhost.conf' -Raw).Replace(
                    'XSendFilePath /var/www/html/storage/app/private',
                    "XSendFilePath $containerRoot/storage/app/private"
                )
                Set-Content -LiteralPath "$runtimeRoot/browser-vhost.conf" -Value $vhost -Encoding ascii
                $containerArgs = Get-IsolatedContainerArguments
                $browserServer = docker run -d --entrypoint apache2-foreground @containerArgs `
                    --mount "type=bind,source=$runtimeRoot/browser-vhost.conf,target=/etc/apache2/sites-available/000-default.conf,readonly" `
                    moeller-lars-local-preview:latest
                if ($LASTEXITCODE -ne 0) { throw 'Unable to start isolated Apache.' }
                $ready = $false
                for ($attempt = 0; $attempt -lt 30; $attempt++) {

                    try {
                        $ready = (Invoke-WebRequest "$browserUrl/up" -TimeoutSec 2).StatusCode -eq 200
                        if ($ready) { break }
                    } catch { Start-Sleep -Seconds 1 }
                }
                if (-not $ready) {
                    docker logs --tail 15 $browserServer
                    throw 'The isolated browser server did not become ready.'
                }
                $login = Invoke-WebRequest "$browserUrl/admin/login" -TimeoutSec 60
                if ($login.StatusCode -ne 200 -or $login.Content -notmatch 'type="password"') {
                    throw 'The isolated Admin login form did not become ready.'
                }
                Write-Host "Running Browser checks; output is being written to $reportPath"
                npm.cmd run test:browser -- @args 2>&1 | ForEach-Object {
                    $line = [string]$_
                    $line
                    # Keep full failure diagnostics in the file; mirror only
                    # the line reporter's progress and failure headings.
                    $plain = $line -replace '\x1b\[[0-?]*[ -/]*[@-~]', ''
                    if ($plain -match '^\s*(?:Running \d+ tests? using \d+ workers?|\[\d+/\d+\]|\d+\) \[|\d+ (?:failed|passed|skipped|flaky)\b)') {
                        Write-Host $plain.Trim()
                    }
                } | Out-File -LiteralPath $reportPath -Append -Encoding utf8
            } else {
                Write-Host "Running $QualificationSuite checks; output is being written to $reportPath"
                Invoke-QualificationPhp vendor/bin/pest "--testsuite=$QualificationSuite" --cache-directory "$runtimeRoot/phpunit-cache" @args 2>&1 |
                    ForEach-Object { [string]$_ } | Out-File -LiteralPath $reportPath -Append -Encoding utf8
            }
        }
    } else {
        # Each worker verifies its own connection before enabling disposable flags.
        Write-Host "Running Publication concurrency checks; output is being written to $reportPath"
        Invoke-QualificationPhp vendor/bin/pest tests/Integration/Publication/PublicationConcurrencyTest.php --cache-directory "$runtimeRoot/phpunit-cache" @args 2>&1 |
            ForEach-Object { [string]$_ } | Out-File -LiteralPath $reportPath -Append -Encoding utf8
    }
    $testExit = if ($preflightOnly) { 0 } else { $LASTEXITCODE }
    Add-Content -LiteralPath $reportPath -Encoding utf8 -Value "Test exit code: $testExit"
} finally {
    $cleanupFailed = $false
    if ($browserServer) {
        docker rm -f $browserServer | Out-Null
        if ($LASTEXITCODE -ne 0) { $cleanupFailed = $true }
    }
    foreach ($entry in $oldEnvironment.GetEnumerator()) { [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process') }
    if ($createdContainer) {
        docker rm -f $containerId | Out-Null
        if ($LASTEXITCODE -ne 0) { $cleanupFailed = $true }
    }
    if ($cleanupFailed) { throw 'Owned container cleanup failed; runtime preserved for inspection.' }
    $resolvedRoot = (Resolve-Path -LiteralPath $runtimeRoot).Path
    $allowedRoot = (Resolve-Path -LiteralPath (Join-Path $repoPath 'storage/framework/testing')).Path + '\'
    if (-not $resolvedRoot.StartsWith($allowedRoot, [StringComparison]::OrdinalIgnoreCase) -or (Get-ChildItem -LiteralPath $resolvedRoot -Recurse -Force | Where-Object { $_.Attributes -band [IO.FileAttributes]::ReparsePoint })) {
        throw 'Cleanup target failed containment/reparse verification; preserved for inspection.'
    }
    Remove-Item -LiteralPath $resolvedRoot -Recurse -Force
}
# Never stream an entire failure report into the terminal scrollback.
Get-Content -LiteralPath $reportPath -Tail 16 | ForEach-Object {
    if ($_.Length -gt 500) { Write-Output ($_.Substring(0, 500) + ' ... (see log)') }
    else { Write-Output $_ }
}
Write-Host "Qualification log: $reportPath"
exit $testExit
