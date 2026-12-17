# Dedicated disposable PostgreSQL runner; never uses the persistent preview.
$ErrorActionPreference = 'Stop'
trap {
    Write-Error -ErrorRecord $_ -ErrorAction Continue
    exit 1
}
$QualificationSuite = $null
if ($args.Count -gt 0 -and $args[0] -eq '-QualificationSuite') {
    if ($args.Count -lt 2 -or $args[1] -notin @('Schema', 'Unit', 'Migration', 'Integration', 'Feature', 'Browser', 'Analyse', 'Coverage')) {
        throw 'Specify Schema, Unit, Migration, Integration, Feature, Browser, Analyse, or Coverage after -QualificationSuite.'
    }
    $QualificationSuite = $args[1]
    $args = @($args | Select-Object -Skip 2)
}

$linux = $args.Count -gt 0 -and $args[0] -eq '-Linux'
if ($linux) { $args = @($args | Select-Object -Skip 1) }
$linux = $linux -or $QualificationSuite -in @('Browser', 'Analyse')
$preflightOnly = $QualificationSuite -and $args.Count -eq 1 -and $args[0] -eq '-PreflightOnly'
if ($preflightOnly) { $args = @() }
# Explicit standalone diagnostic on the same isolated Browser server.
# This mode does not execute or qualify any Playwright test cases.
$navigationComparison = $QualificationSuite -eq 'Browser' -and $args.Count -eq 6 -and
    $args[0] -ceq '-NavigationProbe' -and $args[2] -ceq '-SourceMount' -and
    $args[3] -cin @('Bind', 'Volume') -and $args[4] -ceq '-Image' -and
    $args[5] -cmatch '^sha256:[0-9a-f]{64}$'
$navigationProbe = $QualificationSuite -eq 'Browser' -and $args[0] -ceq '-NavigationProbe' -and
    ($args.Count -eq 2 -or $navigationComparison)
if ($args -contains '-NavigationProbe' -and -not $navigationProbe) {
    throw 'NavigationProbe requires Browser and one exact candidate SHA; comparison additionally requires -SourceMount Bind|Volume -Image sha256:<id>.'
}
if ($navigationProbe -and ($args[1] -cnotmatch '^[0-9a-f]{40}$' -or $env:MOELLER_LARS_QUALIFICATION_REPORT_DIRECTORY)) {
    throw 'NavigationProbe requires a standalone explicitly approved candidate.'
}
# Opt-in actual Browser qualification using the proven native source mount.
# Parse only this prefix, then retain the canonical project and CLI guards.
function Get-NativeSourceVolumeOptions {
    param([string]$Suite, [string[]]$Arguments, [bool]$WindowsClient, [bool]$CampaignStage)
    if ($Arguments -notcontains '-NativeSourceVolume') { return $null }
    if ($Suite -cne 'Browser' -or -not $WindowsClient -or $CampaignStage -or $Arguments.Count -lt 5 -or
        $Arguments[0] -cne '-NativeSourceVolume' -or $Arguments[1] -cnotmatch '^[0-9a-f]{40}$' -or
        $Arguments[2] -cne '-Image' -or $Arguments[3] -cnotmatch '^sha256:[0-9a-f]{64}$') {
        throw 'NativeSourceVolume requires a standalone Windows Browser run, exact candidate SHA, -Image sha256:<id>, and one project.'
    }
    [string[]]$remaining = @($Arguments | Select-Object -Skip 4)
    # The focused native mode accepts only project/case selection, never
    # replacement config, timeouts, worker counts or execution overrides.
    if ($remaining | Where-Object { $_ -match '^-' -and $_ -cnotmatch '^--(?:project|grep)=[^-].+$' -and $_ -cnotin @('--retries=0', '--forbid-only') }) {
        throw 'NativeSourceVolume accepts only explicit project, file and grep selectors; execution settings remain canonical.'
    }
    return [pscustomobject]@{ Candidate = $Arguments[1]; Image = $Arguments[3]; Arguments = $remaining }
}
$nativeSourceOptions = Get-NativeSourceVolumeOptions -Suite $QualificationSuite -Arguments @($args) -WindowsClient $IsWindows -CampaignStage ([bool]$env:MOELLER_LARS_QUALIFICATION_REPORT_DIRECTORY)
$nativeSourceVolume = $null -ne $nativeSourceOptions
if ($nativeSourceVolume) { $args = @($nativeSourceOptions.Arguments) }
if (($args -contains '-SourceMount' -or $args -contains '-Image') -and -not $navigationComparison) {
    throw 'Mount/image options require an explicit standalone Browser source mode.'
}
if ($navigationComparison -and -not $IsWindows) {
    throw 'The controlled source-mount comparison requires the same Windows client for both arms.'
}
$pinnedBrowserInputs = $navigationComparison -or $nativeSourceVolume
$probeExpectedImage = if ($nativeSourceVolume) { $nativeSourceOptions.Image } elseif ($navigationComparison) { $args[5] } else { $null }
$probeSourceMount = if ($nativeSourceVolume) { 'Volume' } elseif ($navigationComparison) { $args[3] } else { 'Bind' }
if ($QualificationSuite -eq 'Browser' -and -not $preflightOnly -and -not $navigationProbe) {
    # A real UI Commit publishes the entire snapshot. Never run multiple
    # projects (or a wildcard/all-project invocation) on one disposable seed.
    $projectOptions = @($args | Where-Object { $_ -eq '--project' -or $_ -like '--project=*' })
    $allowedProjects = @(
        '--project=component-chromium', '--project=e2e-chromium',
        '--project=e2e-chromium-publication', '--project=e2e-webkit-desktop',
        '--project=e2e-webkit-mobile', '--project=e2e-chromium-mobile',
        '--project=profiling-chromium'
    )
    if ($projectOptions.Count -ne 1 -or $projectOptions[0] -cnotin $allowedProjects) {
        throw 'Browser qualification requires exactly one explicit --project=<configured-project>; use the campaign for independent seeds.'
    }
    if ($args | Where-Object { $_ -match '^--(?:reporter|output|list|repeat-each|shard|last-failed)(?:=|$)' -or ($_ -match '^--retries(?:=|$)' -and $_ -cne '--retries=0') }) {
        throw 'Browser qualification owns discovery, one-attempt execution, evidence and reporters.'
    }
    $args = @($args | Where-Object { $_ -cne '--retries=0' -and $_ -cne '--forbid-only' }) + @('--retries=0', '--forbid-only')
}
if ($QualificationSuite -eq 'Analyse' -and $args.Count -gt 0) {
    throw 'Analyse uses the canonical PHPStan configuration with an isolated cache; extra arguments are not accepted.'
}
$repoPath = (Get-Location).Path
$gitRoot = git rev-parse --show-toplevel
if ($LASTEXITCODE -ne 0 -or [IO.Path]::GetFullPath($gitRoot) -ne $repoPath) {
    throw 'Run from the root of the explicitly approved checkout.'
}
$branch = git branch --show-current
$sourceSha = git rev-parse HEAD
if ($LASTEXITCODE -ne 0 -or $sourceSha -notmatch '^[0-9a-f]{40}$') { throw 'Cannot identify qualification source.' }
if ($navigationProbe -and $sourceSha -cne $args[1]) { throw 'NavigationProbe candidate does not match local HEAD.' }
if ($nativeSourceVolume -and $sourceSha -cne $nativeSourceOptions.Candidate) { throw 'NativeSourceVolume candidate does not match local HEAD.' }
# The permanent release gate verifies explicit branch dispatches and the
# detached synthetic merge checkout for pull requests targeting protected main.
# A generic CI flag does not authorize an arbitrary ref or destructive test.
$releaseDispatch = $env:GITHUB_EVENT_NAME -eq 'workflow_dispatch' -and
    -not [string]::IsNullOrEmpty($branch) -and $env:GITHUB_REF -eq "refs/heads/$branch"
$releasePullRequest = $env:GITHUB_EVENT_NAME -eq 'pull_request' -and
    $env:GITHUB_BASE_REF -eq 'main' -and $env:GITHUB_REF -cmatch '^refs/pull/[1-9][0-9]*/merge$' -and
    [string]::IsNullOrEmpty($branch) -and $QualificationSuite -ne 'Coverage'
$releaseVerify = $env:GITHUB_ACTIONS -eq 'true' -and ($releaseDispatch -or $releasePullRequest) -and
    $env:GITHUB_SHA -eq $sourceSha -and
    $env:GITHUB_WORKFLOW_REF -eq "$($env:GITHUB_REPOSITORY)/.github/workflows/release.yml@$($env:GITHUB_REF)" -and
    $QualificationSuite -in @('Unit', 'Integration', 'Migration', 'Feature', 'Analyse', 'Coverage')
if ($branch -notin @('dev', 'testing') -and -not $releaseVerify) {
    throw 'Use dev/testing or the exact approved permanent release workflow checkout.'
}
if ($releaseVerify -and ((Test-Path -LiteralPath '.env') -or (Test-Path -LiteralPath '.env.testing'))) {
    throw 'Release verification requires the exact approved checkout without application environment files.'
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
    $appMount = if ($sourceVolumeOwned) {
        "type=volume,source=$sourceVolume,target=$containerApp,readonly,volume-nocopy"
    } else {
        "type=bind,source=$repoPath,target=$containerApp,readonly"
    }
    $options = @('--network', "container:$containerId", '--workdir', $containerApp,
        '--mount', $appMount,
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

# Mirror only bounded, recognizable progress; the complete diagnostic output
# still goes to the existing log. No native command is run by this filter.
function Write-QualificationPhpProgress {
    process {
        $line = [string]$_
        $line
        $plain = $line -replace '\x1b\[[0-?]*[ -/]*[@-~]', ''
        if ($plain -match '^\s*(?:Tests:|Assertions:|Duration:|Time:|Memory:|\d+\s*/\s*\d+\s*\()' -and $plain.Length -le 240) {
            Write-Host "[php-progress] $($plain.Trim())"
        }
    }
}

# Build an explicit list, including every strict caller switch. Array
# subexpression at the call site preserves the single ordinary suite value.
function Get-QualificationPestArguments {
    param([string]$Suite, [string]$Runtime, [string[]]$Additional = @())

    [string[]]$suiteArgs = @(if ($Suite -eq 'Coverage') {
        # PHPUnit's Clover option enables collection directly. Pest's --coverage
        # additionally serializes a large report into vendor/pestphp/pest/.temp.
        "--coverage-clover=$Runtime/coverage.xml", '--exclude-group=concurrency'
    } elseif ($Suite) {
        "--testsuite=$Suite"
    } else {
        'tests/Integration/Publication/PublicationConcurrencyTest.php'
    })
    return @('vendor/bin/pest') + $suiteArgs + @('--cache-directory', "$Runtime/phpunit-cache", '--log-junit', "$Runtime/pest-results.xml") + $Additional
}

# Pass a complete explicit array across this boundary. In PowerShell, an
# if-expression with one output collapses to a scalar; splatting that value
# can expose individual System.Char values to the Linux path mapper.
function Invoke-QualificationPhp {
    param([Parameter(Mandatory)][string[]]$PhpArguments)

    if (-not $linux) {
        php @phpOptions @PhpArguments
        return
    }

    [string[]]$containerArgs = @(Get-IsolatedContainerArguments)
    if ($PhpArguments[0] -ceq 'vendor/bin/pest') {
        # The locked Pest mutate plugin constructs FileStore at
        # vendor/pestphp/pest-plugin-mutate/.temp/pest-mutate-cache even for
        # ordinary Pest invocations. Its package .temp directory is included
        # in the distribution; overlay only that disposable cache workspace.
        $mutateTemp = Join-Path $repoPath 'vendor/pestphp/pest-plugin-mutate/.temp'
        foreach ($directory in @((Join-Path $repoPath 'vendor'), (Join-Path $repoPath 'vendor/pestphp'), (Split-Path -Parent $mutateTemp), $mutateTemp)) {
            $item = Get-Item -LiteralPath $directory -Force
            if (-not $item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
                throw 'Pest mutation cache mount requires the ordinary locked package directory.'
            }
        }
        $containerArgs += @('--mount', "type=bind,source=$runtimeRoot/pest-mutate-temp,target=$containerApp/vendor/pestphp/pest-plugin-mutate/.temp")
    }
    if ($QualificationSuite -eq 'Browser') {
        $containerArgs += @('--user', 'www-data')
    } elseif ($IsLinux) {
        # Linux PHP actors use the host identity, so their isolated
        # runtime and reports remain readable and removable by the runner.
        $uid = id -u
        if ($LASTEXITCODE -ne 0 -or $uid -notmatch '^\d+$') { throw 'Cannot identify qualification host user.' }
        $gid = id -g
        if ($LASTEXITCODE -ne 0 -or $gid -notmatch '^\d+$') { throw 'Cannot identify qualification host group.' }
        $containerArgs += @('--user', "${uid}:${gid}")
    }
    [string[]]$linuxArgs = @($PhpArguments | ForEach-Object { $_.Replace($runtimeRoot, $containerRoot) })
    $image = if ($QualificationSuite -eq 'Coverage') { 'moeller-lars-coverage:local' } elseif ($pinnedBrowserInputs) { $probeExpectedImage } else { 'moeller-lars-local-preview:latest' }
    $memoryLimit = if ($QualificationSuite -eq 'Coverage') { '2G' } else { '512M' }
    docker run --rm --entrypoint php @containerArgs $image `
        -d "memory_limit=$memoryLimit" -d variables_order=EGPCS `
        -d "sys_temp_dir=$containerRoot/php-temp" -d "upload_tmp_dir=$containerRoot/php-upload" @linuxArgs
}

$token = [guid]::NewGuid().ToString('N')
. (Join-Path $PSScriptRoot 'QualificationEvidence.ps1')
$reportDirectory = New-QualificationEvidenceDirectory -RepoPath $repoPath -Name "qualification-$token" -UseCampaignStage
$reportPath = Join-Path $reportDirectory 'qualification.log'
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
$sourceVolume = "moeller-navigation-source-$token"
$sourceVolumeOwned = $false
$runtimeIdentity = $null
function Assert-NavigationVolume {
    $volumeJson = docker volume inspect $sourceVolume
    if ($LASTEXITCODE -ne 0) { throw 'Cannot inspect owned navigation source volume.' }
    $volume = @($volumeJson | ConvertFrom-Json)[0]
    if ($volume.Name -cne $sourceVolume -or $volume.Driver -cne 'local' -or $volume.Scope -cne 'local' -or
        $volume.Labels.'org.moeller-lars.qualification' -cne $token -or
        ($volume.Options -and @($volume.Options.PSObject.Properties).Count -ne 0)) {
        throw 'Navigation source volume identity mismatch.'
    }
}
function Invoke-NavigationStage {
    param([ValidateSet('copy', 'verify')][string]$Mode)
    Assert-NavigationVolume
    $stageMount = "type=volume,source=$sourceVolume,target=/qualification-stage,volume-nocopy"
    if ($Mode -eq 'verify') { $stageMount += ',readonly' }
    $result = docker run --rm --network none --read-only --cap-drop ALL --security-opt no-new-privileges `
        --entrypoint php `
        --mount "type=bind,source=$repoPath,target=/qualification-source,readonly" `
        --mount "type=bind,source=$runtimeRoot,target=/qualification-inputs,readonly" `
        --mount $stageMount $probeExpectedImage `
        /qualification-source/tests/Support/NavigationSourceStage.php $Mode $relativeRoot
    if ($LASTEXITCODE -ne 0) { throw 'Offline navigation staging failed.' }
    $stageEvidence = $result | ConvertFrom-Json
    if ($stageEvidence.candidate -cne $sourceSha -or $stageEvidence.manifest_sha256 -cne $probeInputHash -or
        $stageEvidence.files -ne $probeInputCount) { throw 'Navigation staging evidence differs from host inputs.' }
}

$hostUid = $null
$apacheUid = $null
# Reject redirected ancestors before creating or mounting anything.
$canonicalParent = Join-Path $repoPath 'storage/framework/testing'
foreach ($directory in @($repoPath, (Join-Path $repoPath 'storage'), (Join-Path $repoPath 'storage/framework'), $canonicalParent)) {
    $item = Get-Item -LiteralPath $directory -Force
    if (-not $item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
        throw 'Qualification runtime ancestor must be an ordinary directory.'
    }
}
New-Item -ItemType Directory -Path $runtimeRoot | Out-Null
try {
    if ($IsLinux -and $QualificationSuite -eq 'Browser') {
        $hostUid = id -u
        if ($LASTEXITCODE -ne 0 -or $hostUid -notmatch '^\d+$') { throw 'Cannot identify qualification host user.' }
        $runtimeIdentity = stat -c '%d:%i:%u' -- $runtimeRoot
        if ($LASTEXITCODE -ne 0 -or $runtimeIdentity -notmatch "^\d+:\d+:${hostUid}$") {
            throw 'Cannot establish owned browser runtime identity.'
        }
    }
    if ($navigationProbe -or $nativeSourceVolume) {
        Write-Host 'Verifying prepared Browser source and generated frontend.'
        $probeSource = node tests/Support/qualification-source.mjs $sourceSha
        if ($LASTEXITCODE -ne 0 -or -not $probeSource) { throw 'Prepared Browser source verification failed.' }
        $probeFrontend = node scripts/check-vite-manifest.mjs --json
        if ($LASTEXITCODE -ne 0 -or -not $probeFrontend) { throw 'Prepared Browser frontend verification failed.' }
        $probeSource | Set-Content -LiteralPath (Join-Path $reportDirectory 'source-evidence.json') -Encoding utf8
        $probeFrontend | Set-Content -LiteralPath (Join-Path $reportDirectory 'frontend-evidence.json') -Encoding utf8
        if ($navigationProbe) {
            Add-Content -LiteralPath $reportPath -Value 'Diagnostic only: no Playwright qualification or performance verdict.'
        } else {
            Add-Content -LiteralPath $reportPath -Value 'Actual isolated Browser qualification: immutable native source volume; unchanged Playwright budgets.'
        }
    }
    if ($QualificationSuite -eq 'Browser' -and -not $preflightOnly -and -not $navigationProbe) {
        # Discover the actual locked CLI selection before allocating a database.
        # Compare stable test IDs, not short titles or a historical expected file.
        $expectedProject = $projectOptions[0].Substring('--project='.Length)
        $oldEnvironment['PLAYWRIGHT_JSON_OUTPUT_FILE'] = [Environment]::GetEnvironmentVariable('PLAYWRIGHT_JSON_OUTPUT_FILE', 'Process')
        $env:PLAYWRIGHT_JSON_OUTPUT_FILE = Join-Path $reportDirectory 'playwright-discovery.json'
        Add-Content -LiteralPath $reportPath -Encoding utf8 -Value 'Browser discovery: starting locked Playwright CLI --list.'
        node node_modules/@playwright/test/cli.js test --config=playwright.config.mjs @args --list --reporter=json --output (Join-Path $reportDirectory 'discovery-output') 2>&1 |
            ForEach-Object { [string]$_ } | Out-File -LiteralPath $reportPath -Append -Encoding utf8
        $discoveryExit = $LASTEXITCODE
        Add-Content -LiteralPath $reportPath -Encoding utf8 -Value "Browser discovery exit code: $discoveryExit"
        if ($discoveryExit -ne 0 -or -not (Test-Path -LiteralPath $env:PLAYWRIGHT_JSON_OUTPUT_FILE -PathType Leaf)) {
            throw 'Playwright CLI discovery failed; no database or tests started.'
        }
        function Get-QualificationBrowserCases($suites) {
            foreach ($suite in $suites) {
                foreach ($spec in $suite.specs) {
                    foreach ($test in $spec.tests) {
                        [pscustomobject]@{
                            id = $spec.id; title = $spec.title; file = $spec.file
                            project = $test.projectName; expectedStatus = $test.expectedStatus
                            status = $test.status; attempts = @($test.results)
                        }
                    }
                }
                if ($suite.suites) { Get-QualificationBrowserCases $suite.suites }
            }
        }
        $discovery = Get-Content -LiteralPath $env:PLAYWRIGHT_JSON_OUTPUT_FILE -Raw | ConvertFrom-Json
        $discovered = @(Get-QualificationBrowserCases $discovery.suites)
        $discoveredIds = @($discovered | ForEach-Object { $_.id })
        if ($discovery.errors.Count -ne 0 -or $discovered.Count -eq 0 -or
            @($discovered | Where-Object { -not $_.id -or $_.project -cne $expectedProject -or $_.expectedStatus -cne 'passed' }).Count -ne 0 -or
            @($discoveredIds | Sort-Object -CaseSensitive -Unique).Count -ne $discovered.Count) {
            throw 'Playwright discovery contains no tests, unexpected project/status, duplicate ID or global error.'
        }
        Add-Content -LiteralPath $reportPath -Encoding utf8 -Value "Browser discovery: $($discovered.Count) distinct expected cases for $expectedProject."
    }
    if ($pinnedBrowserInputs) {
        $localImage = docker image inspect --format '{{.Id}}' moeller-lars-local-preview:latest
        if ($LASTEXITCODE -ne 0 -or $localImage -cne $probeExpectedImage) { throw 'Pinned Browser mode requires the exact prepared canonical image.' }
        $probeDatabaseImage = docker image inspect --format '{{.Id}}' postgres:17
        if ($LASTEXITCODE -ne 0 -or $probeDatabaseImage -cnotmatch '^sha256:[0-9a-f]{64}$') { throw 'Pinned Browser mode requires the existing prepared PostgreSQL image.' }
        Write-Host 'Hashing complete prepared Browser application/vendor/build inputs.'
        $probeInputJson = node tests/Support/qualification-source.mjs $sourceSha --navigation-inputs
        if ($LASTEXITCODE -ne 0 -or -not $probeInputJson) { throw 'Pinned Browser input verification failed.' }
        $probeInputs = $probeInputJson | ConvertFrom-Json
        if ($probeInputs.format -cne 'navigation-inputs-v1' -or $probeInputs.candidate -cne $sourceSha -or $probeInputs.files.Count -lt 1) {
            throw 'Invalid comparison input manifest.'
        }
        $probeInputCount = $probeInputs.files.Count
        $probeInputPath = Join-Path $runtimeRoot 'navigation-inputs.json'
        [IO.File]::WriteAllText($probeInputPath, [string]$probeInputJson)
        $probeInputHash = (Get-FileHash -LiteralPath $probeInputPath -Algorithm SHA256).Hash.ToLowerInvariant()
        if ($probeSourceMount -eq 'Volume') {
            $existingVolumes = @(docker volume ls --format '{{.Name}}' --filter "name=$sourceVolume")
            if ($LASTEXITCODE -ne 0 -or $sourceVolume -cin $existingVolumes) { throw 'Unexpected pre-existing navigation volume.' }
            $createdVolume = docker volume create --driver local --label "org.moeller-lars.qualification=$token" $sourceVolume
            if ($LASTEXITCODE -ne 0 -or $createdVolume -cne $sourceVolume) { throw 'Cannot create unique navigation source volume.' }
            Assert-NavigationVolume
            $sourceVolumeOwned = $true
            Write-Host 'Staging verified immutable Browser source (one volume for this project).'
            Invoke-NavigationStage -Mode copy
            # Copy validates every staged hash and the complete file/directory
            # set. A second identical pre-read is redundant for real tests;
            # retain the measured comparison's original preparation unchanged.
            if ($navigationComparison) { Invoke-NavigationStage -Mode verify }
        }
        Add-Content -LiteralPath $reportPath -Value "Verified Browser inputs: $probeInputCount files; manifest $probeInputHash; source $probeSourceMount; runtime host bind unchanged."
    }
    $ports = @('--publish', '127.0.0.1::5432')
    if ($QualificationSuite -eq 'Browser') { $ports += @('--publish', '127.0.0.1::8080') }
    $databaseImage = if ($pinnedBrowserInputs) { $probeDatabaseImage } else { 'postgres:17' }
    $containerId = docker run -d --name $containerName @ports --tmpfs '/var/lib/postgresql/data:rw,noexec,nosuid,size=1073741824' --env "POSTGRES_DB=$databaseName" --env "POSTGRES_USER=$databaseName" --env "POSTGRES_PASSWORD=$passwordValue" $databaseImage
    if ($LASTEXITCODE -ne 0) { throw 'Disposable PostgreSQL launch failed.' }
    $createdContainer = $true
    $details = (docker inspect $containerId | ConvertFrom-Json)[0]
    if ($pinnedBrowserInputs -and $details.Image -cne $probeDatabaseImage) { throw 'Pinned Browser PostgreSQL image changed.' }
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
    foreach ($directory in @('storage/app/private','storage/app/public','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap/cache','php-temp','php-upload','phpunit-cache','pest-mutate-temp')) {
        New-Item -ItemType Directory -Force (Join-Path $runtimeRoot $directory) | Out-Null
    }
    New-Item -ItemType File "$runtimeRoot/.env.testing" | Out-Null
    if ($IsLinux -and $QualificationSuite -eq 'Browser') {
        # Linux bind mounts retain real ownership and permissions.
        # Grant only the isolated runtime, never the source checkout.
        $apacheUid = docker run --rm --entrypoint id moeller-lars-local-preview:latest -u www-data
        if ($LASTEXITCODE -ne 0 -or $apacheUid -notmatch '^\d+$') { throw 'Cannot identify Apache runtime user.' }
        foreach ($directory in @((Get-Item -LiteralPath $runtimeRoot)) + @(Get-ChildItem -LiteralPath $runtimeRoot -Directory -Recurse)) {
            setfacl -m "u:${apacheUid}:rwx,d:u:${apacheUid}:rwx,d:u:${hostUid}:rwx" $directory.FullName
            if ($LASTEXITCODE -ne 0) { throw 'Unable to grant isolated runtime access to Apache and host cleanup.' }
        }
    }
    $memoryLimit = if ($QualificationSuite -eq 'Coverage') { '2G' } else { '512M' }
    $phpOptions = @('-d', "memory_limit=$memoryLimit", '-d', 'variables_order=EGPCS', '-d', "sys_temp_dir=$runtimeRoot/php-temp", '-d', "upload_tmp_dir=$runtimeRoot/php-upload")
    if ($QualificationSuite) {
        $response = Invoke-QualificationPhp -PhpArguments @('tests/Support/PublicationConcurrencyWorker.php', '{"operation":"verify-qualification"}')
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
                $schemaSource = node tests/Support/qualification-source.mjs $sourceSha
                if ($LASTEXITCODE -ne 0) { throw 'Schema qualification source verification failed.' }
                $schemaSource | Set-Content -LiteralPath (Join-Path $reportDirectory 'source-evidence.json') -Encoding utf8
                Invoke-QualificationPhp -PhpArguments @('artisan', 'migrate', '--force')
                if ($LASTEXITCODE -ne 0) { throw 'Clean forward migration chain failed; catalog verification blocked.' }
                Invoke-QualificationPhp -PhpArguments @('artisan', 'migrate:status', '--pending=1')
                if ($LASTEXITCODE -ne 0) { throw 'Migration status verification failed or migrations remain pending.' }
                # Run the Docs-owned exporter in the disposable runtime so the
                # checkout stays read-only and the physical catalog is retained.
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
                $exporter = Join-Path $runtimeRoot 'scripts/export-architecture-postgres.php'
                New-Item -ItemType Directory -Path (Split-Path -Parent $exporter) | Out-Null
                Copy-Item -LiteralPath 'scripts/export-architecture-postgres.php' -Destination $exporter
                Invoke-QualificationPhp -PhpArguments @("$runtimeRoot/scripts/export-architecture-postgres.php", '--write')
                if ($LASTEXITCODE -ne 0) { throw 'Read-only PostgreSQL catalog export failed.' }
                $catalog = Join-Path $runtimeRoot 'docs/architecture/generated/postgresql-catalog.json'
                Copy-Item -LiteralPath $catalog -Destination $reportDirectory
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
                Invoke-QualificationPhp -PhpArguments @('vendor/bin/phpstan', 'analyse', '--memory-limit=1G', '--configuration', $analysisConfig) 2>&1 |
                    Write-QualificationPhpProgress | Out-File -LiteralPath $reportPath -Append -Encoding utf8
            } elseif ($QualificationSuite -eq 'Browser') {
                Invoke-QualificationPhp -PhpArguments @('artisan', 'migrate', '--force')
                if ($LASTEXITCODE -ne 0) { throw 'Browser database migration failed.' }
                Invoke-QualificationPhp -PhpArguments @('artisan', 'db:seed', '--class=Database\Seeders\BrowserProfilingSeeder', '--force')
                if ($LASTEXITCODE -ne 0 -or -not (Test-Path -LiteralPath $env:PLAYWRIGHT_PUBLIC_MEDIA_FIXTURE_FILE)) {
                    throw 'Browser fixture preparation failed.'
                }
                $vhost = (Get-Content -LiteralPath 'docker/apache-vhost.conf' -Raw).Replace(
                    'XSendFilePath /var/www/html/storage/app/private',
                    "XSendFilePath $containerRoot/storage/app/private"
                )
                if ($navigationProbe) {
                    # Precreate host-owned files so the Linux owned-runtime cleanup
                    # still recognizes the files opened by Apache and mod_php.
                    foreach ($name in @('navigation-apache.log', 'navigation-php.jsonl')) {
                        New-Item -ItemType File -Path (Join-Path $runtimeRoot $name) | Out-Null
                    }
                    $diagnosticVhost = @"
    CustomLog "$containerRoot/navigation-apache.log" "%{X-Qualification-Probe}i %>s %D" "expr=%{HTTP:X-Qualification-Probe} =~ /^(pages|general|artwork)-(first|repeat)$/"
    php_admin_value auto_prepend_file "$containerApp/tests/Support/NavigationTimingProbe.php"
"@
                    $vhost = $vhost.Replace('</VirtualHost>', "$diagnosticVhost`n</VirtualHost>")
                }
                Set-Content -LiteralPath "$runtimeRoot/browser-vhost.conf" -Value $vhost -Encoding ascii
                $containerArgs = Get-IsolatedContainerArguments
                $browserImage = if ($pinnedBrowserInputs) { $probeExpectedImage } else { 'moeller-lars-local-preview:latest' }
                $browserServer = docker run -d --entrypoint apache2-foreground @containerArgs `
                    --mount "type=bind,source=$runtimeRoot/browser-vhost.conf,target=/etc/apache2/sites-available/000-default.conf,readonly" `
                    $browserImage
                if ($LASTEXITCODE -ne 0) { throw 'Unable to start isolated Apache.' }
                if ($pinnedBrowserInputs) {
                    $server = (docker inspect $browserServer | ConvertFrom-Json)[0]
                    if ($LASTEXITCODE -ne 0 -or $server.Image -cne $probeExpectedImage) { throw 'Comparison Apache image changed.' }
                    $appMounts = @($server.Mounts | Where-Object { $_.Destination -ceq $containerApp })
                    $runtimeMounts = @($server.Mounts | Where-Object { $_.Destination -ceq $containerRoot })
                    $expectedType = if ($sourceVolumeOwned) { 'volume' } else { 'bind' }
                    $vhostMounts = @($server.Mounts | Where-Object { $_.Destination -ceq '/etc/apache2/sites-available/000-default.conf' })
                    if ($server.Mounts.Count -ne 3 -or
                        $appMounts.Count -ne 1 -or $appMounts[0].Type -cne $expectedType -or $appMounts[0].RW -ne $false -or
                        ($sourceVolumeOwned -and $appMounts[0].Name -cne $sourceVolume) -or
                        $runtimeMounts.Count -ne 1 -or $runtimeMounts[0].Type -cne 'bind' -or $runtimeMounts[0].RW -ne $true -or
                        $vhostMounts.Count -ne 1 -or $vhostMounts[0].Type -cne 'bind' -or $vhostMounts[0].RW -ne $false) {
                        throw 'Comparison server mount contract mismatch.'
                    }
                    # Inspect actual Linux filesystem types, without retaining
                    # mount source paths or the container inspection document.
                    $filesystemTypes = @(docker exec $browserServer stat -f -c '%T' $containerApp $containerRoot)
                    if ($LASTEXITCODE -ne 0 -or $filesystemTypes.Count -ne 2 -or
                        @($filesystemTypes | Where-Object { $_ -cnotmatch '^[A-Za-z0-9._/-]{1,48}$' }).Count -ne 0) {
                        throw 'Cannot identify comparison filesystem types.'
                    }
                    $mountEvidenceName = if ($nativeSourceVolume) { 'browser-source.json' } else { 'navigation-comparison.json' }
                    $mountEvidencePath = Join-Path $reportDirectory $mountEvidenceName
                    $mountEvidenceFormat = if ($nativeSourceVolume) { 'browser-native-source-v1' } else { 'navigation-source-comparison-v1' }
                    $comparisonEvidence = [ordered]@{
                        format = $mountEvidenceFormat; candidate = $sourceSha
                        app_image = $probeExpectedImage; database_image = $probeDatabaseImage
                        inputs_sha256 = $probeInputHash; input_files = $probeInputCount
                        app_mount = $expectedType; app_read_only = $true; runtime_mount = 'bind'
                        runtime_writable = $true; client = 'Windows'; verified_after = $false
                        app_filesystem = $filesystemTypes[0]; runtime_filesystem = $filesystemTypes[1]
                    }
                    if ($nativeSourceVolume) { $comparisonEvidence.project = $expectedProject }
                    $comparisonEvidence | ConvertTo-Json | Set-Content -LiteralPath $mountEvidencePath -Encoding utf8
                }
                $ready = $false
                for ($attempt = 0; $attempt -lt 30; $attempt++) {

                    try {
                        $ready = (Invoke-WebRequest "$browserUrl/up" -TimeoutSec 2).StatusCode -eq 200
                        if ($ready) { break }
                    } catch { Start-Sleep -Seconds 1 }
                }
                if (-not $ready) {
                    if (-not $navigationProbe) { docker logs --tail 15 $browserServer }
                    throw 'The isolated browser server did not become ready.'
                }
                $login = Invoke-WebRequest "$browserUrl/admin/login" -TimeoutSec 60
                if ($login.StatusCode -ne 200 -or $login.Content -notmatch 'type="password"') {
                    throw 'The isolated Admin login form did not become ready.'
                }
                if ($navigationProbe) {
                    $probeImage = docker inspect --format '{{.Image}}' $browserServer
                    if ($LASTEXITCODE -ne 0 -or $probeImage -cnotmatch '^sha256:[0-9a-f]{64}$') { throw 'Cannot identify probe image.' }
                    Add-Content -LiteralPath $reportPath -Value "Navigation probe image: $probeImage; read-only checkout bind; independent runtime bind."
                    $browserExit = 1
                    try {
                        node tests/Support/navigation-timing-probe.mjs (Join-Path $reportDirectory 'navigation-client.json') 2>&1 |
                            ForEach-Object { [string]$_ } | Out-File -LiteralPath $reportPath -Append -Encoding utf8
                        $browserExit = $LASTEXITCODE
                    } finally {
                        # Only purpose-written bounded scalar timing files.
                        # Retain partial evidence even if the client timed out.
                        $expectedTags = @('pages-first', 'pages-repeat', 'general-first', 'general-repeat', 'artwork-first', 'artwork-repeat')
                        $clientFile = Get-Item -LiteralPath (Join-Path $reportDirectory 'navigation-client.json') -Force -ErrorAction SilentlyContinue
                        $clientTags = @()
                        if ($clientFile) {
                            if ($clientFile.PSIsContainer -or ($clientFile.Attributes -band [IO.FileAttributes]::ReparsePoint) -or $clientFile.Length -gt 16384) {
                                throw 'Unexpected navigation client evidence file.'
                            }
                            $client = Get-Content -LiteralPath $clientFile.FullName -Raw | ConvertFrom-Json
                            $clientTags = @($client.requests | ForEach-Object { $_.tag })
                            if ($client.kind -cne 'isolated-navigation-diagnostic-v1' -or $clientTags.Count -gt 6 -or
                                @($clientTags | Where-Object { $_ -cnotin $expectedTags }).Count -ne 0 -or
                                @($clientTags | Sort-Object -Unique).Count -ne $clientTags.Count) {
                                throw 'Unexpected navigation client evidence.'
                            }
                            if ($browserExit -eq 0 -and ($client.complete -ne $true -or $clientTags.Count -ne 6 -or
                                @($client.requests | Where-Object { $_.status -ne 200 -or $_.outcome -cne 'complete' }).Count -ne 0)) {
                                $browserExit = 1
                            }
                        } else { $browserExit = 1 }
                        # Give the already-issued requests a short final evidence
                        # window, even on a client deadline. Never send another.
                        $flushDeadline = [DateTime]::UtcNow.AddSeconds(5)
                        do {
                            foreach ($name in @('navigation-apache.log', 'navigation-php.jsonl')) {
                                $file = Get-Item -LiteralPath (Join-Path $runtimeRoot $name) -Force
                                if ($file.PSIsContainer -or ($file.Attributes -band [IO.FileAttributes]::ReparsePoint) -or $file.Length -gt 16384) {
                                    throw 'Unexpected navigation evidence file.'
                                }
                            }
                            $apacheLines = @(Get-Content -LiteralPath (Join-Path $runtimeRoot 'navigation-apache.log'))
                            $phpLines = @(Get-Content -LiteralPath (Join-Path $runtimeRoot 'navigation-php.jsonl'))
                            if ($apacheLines.Count -ge $clientTags.Count -and $phpLines.Count -ge $clientTags.Count) { break }
                            Start-Sleep -Milliseconds 100
                        } while ([DateTime]::UtcNow -lt $flushDeadline)
                        if ($apacheLines.Count -gt 6 -or $phpLines.Count -gt 6 -or
                            @($apacheLines | Where-Object { $_ -cnotmatch '^(pages|general|artwork)-(first|repeat) [1-5][0-9]{2} [0-9]+$' }).Count -ne 0) {
                            throw 'Unexpected navigation timing record.'
                        }
                        $phpPattern = '^\{"tag":"(pages|general|artwork)-(first|repeat)","status":(?:[1-5][0-9]{2}|false),"php_ms":[0-9.eE+-]+,"php_before_prepend_ms":(?:[0-9.eE+-]+|null),"cpu_ms":(?:[0-9.eE+-]+|null),"included_files":[0-9]+,"included_compiled_views":[0-9]+,"middleware_ms":(?:[0-9.eE+-]+|null),"sql_ms":(?:[0-9.eE+-]+|null),"phase_error":(?:true|false)\}$'
                        if (@($phpLines | Where-Object { $_ -cnotmatch $phpPattern }).Count -ne 0) {
                            throw 'Unexpected PHP navigation timing record.'
                        }
                        # Write validated snapshots, not arbitrary logs or files.
                        [IO.File]::WriteAllLines((Join-Path $reportDirectory 'navigation-apache.log'), [string[]]$apacheLines)
                        [IO.File]::WriteAllLines((Join-Path $reportDirectory 'navigation-php.jsonl'), [string[]]$phpLines)
                        $phpRows = @($phpLines | ForEach-Object { ConvertFrom-Json -InputObject $_ })
                        $apacheTags = @($apacheLines | ForEach-Object { ($_ -split ' ')[0] })
                        $phpTags = @($phpRows | ForEach-Object { $_.tag })
                        if ($browserExit -eq 0 -and (
                            $apacheTags.Count -ne 6 -or $phpTags.Count -ne 6 -or
                            @($apacheTags | Sort-Object -Unique).Count -ne 6 -or
                            @($phpTags | Sort-Object -Unique).Count -ne 6 -or
                            @($expectedTags | Where-Object { $_ -cnotin $apacheTags -or $_ -cnotin $phpTags }).Count -ne 0 -or
                            @($phpRows | Where-Object { $_.status -ne 200 -or $_.phase_error -or $null -eq $_.middleware_ms -or $null -eq $_.sql_ms }).Count -ne 0 -or
                            @($apacheLines | Where-Object { $_ -cnotmatch ' 200 ' }).Count -ne 0
                        )) {
                            $browserExit = 1
                            Add-Content -LiteralPath $reportPath -Value 'Navigation diagnostic incomplete: missing or unsuccessful server phase evidence.'
                        }
                    }
                    Add-Content -LiteralPath $reportPath -Value "Diagnostic client/server evidence exit code: $browserExit (not a browser test verdict)."
                } else {
                    if (-not $oldEnvironment.ContainsKey('PLAYWRIGHT_JSON_OUTPUT_FILE')) {
                        $oldEnvironment['PLAYWRIGHT_JSON_OUTPUT_FILE'] = [Environment]::GetEnvironmentVariable('PLAYWRIGHT_JSON_OUTPUT_FILE', 'Process')
                    }
                    $env:PLAYWRIGHT_JSON_OUTPUT_FILE = Join-Path $reportDirectory 'playwright-results.json'
                    $browserOutput = Join-Path $reportDirectory 'test-results'
                    $browserStarted = [DateTime]::UtcNow
                    Write-Host "Running Browser checks; output is being written to $reportPath"
                    Add-Content -LiteralPath $reportPath -Encoding utf8 -Value 'Browser launch: starting Playwright CLI.'
                    # Retain discovery/global errors independently from test exit
                    # and resource cleanup. Pass filters directly without cmd.exe.
                    node node_modules/@playwright/test/cli.js test --config=playwright.config.mjs @args --reporter=line,json --output $browserOutput 2>&1 | ForEach-Object {
                        $line = [string]$_
                        $line
                        # Keep full failure diagnostics in the file; mirror only
                        # the line reporter's progress and failure headings.
                        $plain = $line -replace '\x1b\[[0-?]*[ -/]*[@-~]', ''
                        if ($plain -match '^\s*(?:Running \d+ tests? using \d+ workers?|\[\d+/\d+\]|\d+\) \[|\d+ (?:failed|passed|skipped|flaky)\b)') {
                            Write-Host $plain.Trim()
                        }
                    } | Out-File -LiteralPath $reportPath -Append -Encoding utf8
                    $browserExit = $LASTEXITCODE
                    Add-Content -LiteralPath $reportPath -Encoding utf8 -Value "Browser CLI exit code: $browserExit"
                    if (-not (Test-Path -LiteralPath $env:PLAYWRIGHT_JSON_OUTPUT_FILE -PathType Leaf)) {
                        throw 'Missing structured browser result; inspect browser startup diagnostics.'
                    }
                    $result = Get-Content -LiteralPath $env:PLAYWRIGHT_JSON_OUTPUT_FILE -Raw | ConvertFrom-Json
                    $actual = @(Get-QualificationBrowserCases $result.suites)
                    $actualIds = @($actual | ForEach-Object { $_.id })
                    if ($browserExit -eq 0 -and (
                        $result.errors.Count -ne 0 -or $actual.Count -ne $discovered.Count -or
                        @($actual | Where-Object { $_.project -cne $expectedProject -or $_.expectedStatus -cne 'passed' -or
                            $_.status -cne 'expected' -or $_.attempts.Count -ne 1 -or $_.attempts[0].status -cne 'passed' }).Count -ne 0 -or
                        @(Compare-Object -ReferenceObject $discoveredIds -DifferenceObject $actualIds -CaseSensitive).Count -ne 0
                    )) { throw 'Browser success does not match the discovered single-attempt passing case set.' }
                    if ($browserExit -eq 0) {
                        Add-Content -LiteralPath $reportPath -Encoding utf8 -Value "Browser result: all $($actual.Count) discovered cases passed exactly once."
                    }
                    if ($projectOptions[0] -eq '--project=profiling-chromium') {
                        # Retain this run's fresh generated profiling report once.
                        $profile = Get-Item -LiteralPath (Join-Path $repoPath 'artifacts/performance/admin-interactions.json') -ErrorAction SilentlyContinue
                        if ($profile -and $profile.LastWriteTimeUtc -ge $browserStarted -and
                            -not $profile.PSIsContainer -and -not ($profile.Attributes -band [IO.FileAttributes]::ReparsePoint) -and
                            -not ((Get-Item -LiteralPath $profile.DirectoryName -Force).Attributes -band [IO.FileAttributes]::ReparsePoint)) {
                            Move-Item -LiteralPath $profile.FullName -Destination (Join-Path $reportDirectory 'admin-interactions.json')
                        } elseif ($browserExit -eq 0) {
                            throw 'Missing fresh Admin profiling measurements.'
                        }
                    }
                }
                if ($navigationProbe -or $nativeSourceVolume) {
                    $afterSource = node tests/Support/qualification-source.mjs $sourceSha
                    if ($LASTEXITCODE -ne 0 -or $afterSource -cne $probeSource) { throw 'Prepared Browser source identity changed.' }
                    $afterFrontend = node scripts/check-vite-manifest.mjs --json
                    if ($LASTEXITCODE -ne 0 -or $afterFrontend -cne $probeFrontend) { throw 'Prepared Browser frontend identity changed.' }
                    if ($pinnedBrowserInputs) {
                        Write-Host 'Rechecking host and staged Browser input identity before cleanup.'
                        $afterInputs = node tests/Support/qualification-source.mjs $sourceSha --navigation-inputs
                        if ($LASTEXITCODE -ne 0 -or $afterInputs -cne $probeInputJson) { throw 'Pinned Browser input identity changed.' }
                        if ($sourceVolumeOwned) { Invoke-NavigationStage -Mode verify }
                        $comparisonEvidence.verified_after = $true
                        $comparisonEvidence | ConvertTo-Json | Set-Content -LiteralPath $mountEvidencePath -Encoding utf8
                    }
                }
            } else {
                Write-Host "Running $QualificationSuite checks; output is being written to $reportPath"
                [string[]]$pestArguments = @(Get-QualificationPestArguments -Suite $QualificationSuite -Runtime $runtimeRoot -Additional @($args))
                Invoke-QualificationPhp -PhpArguments $pestArguments 2>&1 |
                    Write-QualificationPhpProgress | Out-File -LiteralPath $reportPath -Append -Encoding utf8
                $pestExit = $LASTEXITCODE
                $junit = Join-Path $runtimeRoot 'pest-results.xml'
                if (Test-Path -LiteralPath $junit -PathType Leaf) {
                    Copy-Item -LiteralPath $junit -Destination $reportDirectory
                } elseif ($pestExit -eq 0) { throw 'Missing structured Pest result.' }
                if ($QualificationSuite -eq 'Coverage') {
                    $coverage = Join-Path $runtimeRoot 'coverage.xml'
                    if (Test-Path -LiteralPath $coverage -PathType Leaf) {
                        Copy-Item -LiteralPath $coverage -Destination $reportDirectory
                    } elseif ($pestExit -eq 0) { throw 'Missing measured Clover coverage.' }
                }
            }
        }
    } else {
        # Each worker verifies its own connection before enabling disposable flags.
        Write-Host "Running Publication concurrency checks; output is being written to $reportPath"
        [string[]]$pestArguments = @(Get-QualificationPestArguments -Runtime $runtimeRoot -Additional @($args))
        Invoke-QualificationPhp -PhpArguments $pestArguments 2>&1 |
            Write-QualificationPhpProgress | Out-File -LiteralPath $reportPath -Append -Encoding utf8
        $concurrencyExit = $LASTEXITCODE
        $junit = Join-Path $runtimeRoot 'pest-results.xml'
        if (Test-Path -LiteralPath $junit -PathType Leaf) {
            Copy-Item -LiteralPath $junit -Destination $reportDirectory
        } elseif ($concurrencyExit -eq 0) { throw 'Missing structured Publication concurrency result.' }
    }
    $testExit = if ($preflightOnly) { 0 } elseif ($QualificationSuite -eq 'Browser') { $browserExit } elseif ($QualificationSuite -in @('Unit', 'Feature', 'Integration', 'Migration', 'Coverage')) { $pestExit } elseif (-not $QualificationSuite) { $concurrencyExit } else { $LASTEXITCODE }
    if ($navigationProbe) {
        Add-Content -LiteralPath $reportPath -Encoding utf8 -Value "Diagnostic exit code: $testExit; no test verdict."
    } else {
        Add-Content -LiteralPath $reportPath -Encoding utf8 -Value "Test exit code: $testExit"
    }
} catch {
    Add-Content -LiteralPath $reportPath -Encoding utf8 -Value @(
        ('Qualification aborted: '+$_.Exception.Message)
        ('Exception type: '+$_.Exception.GetType().FullName)
        ('Script stack: '+$_.ScriptStackTrace)
        ('Source line: '+$_.InvocationInfo.ScriptLineNumber)
    )
    throw
} finally {
    try {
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
        if ($sourceVolumeOwned) {
            Assert-NavigationVolume
            docker volume rm $sourceVolume | Out-Null
            if ($LASTEXITCODE -ne 0) { throw 'Owned navigation source volume cleanup failed; runtime preserved for inspection.' }
            $remainingVolumes = @(docker volume ls --format '{{.Name}}' --filter "name=$sourceVolume")
            if ($LASTEXITCODE -ne 0 -or $sourceVolume -cin $remainingVolumes) {
                throw 'Cannot confirm owned navigation source volume removal; runtime preserved for inspection.'
            }
            $sourceVolumeOwned = $false
            Add-Content -LiteralPath $reportPath -Value 'Cleanup: owned navigation source volume removed.'
        }
        $resolvedRoot = (Resolve-Path -LiteralPath $runtimeRoot).Path
        $allowedRoot = (Resolve-Path -LiteralPath $canonicalParent).Path
        $comparison = if ($IsLinux) { [StringComparison]::Ordinal } else { [StringComparison]::OrdinalIgnoreCase }
        $expectedRoot = Join-Path $allowedRoot "concurrency-$token"
        foreach ($directory in @($repoPath, (Join-Path $repoPath 'storage'), (Join-Path $repoPath 'storage/framework'), $canonicalParent, $resolvedRoot)) {
            $item = Get-Item -LiteralPath $directory -Force
            if (-not $item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
                throw 'Cleanup target or ancestor is not an ordinary directory.'
            }
        }
        if (-not [string]::Equals($resolvedRoot, $expectedRoot, $comparison)) {
            throw 'Cleanup target is not the exact owned runtime.'
        }
        if ($IsLinux -and $QualificationSuite -eq 'Browser' -and $runtimeIdentity -and $apacheUid) {
            # Flysystem intentionally creates private media directories with
            # mode 0700, masking inherited host ACL rights. Do not chmod them
            # or broaden media access. Once all actors have stopped, mount
            # ONLY this invocation's runtime into an offline cleanup process.
            $currentIdentity = stat -c '%d:%i:%u' -- $resolvedRoot
            if ($LASTEXITCODE -ne 0 -or $currentIdentity -cne $runtimeIdentity) {
                throw 'Browser runtime identity changed; refusing cleanup.'
            }
            $cleanupScript = @'
set -eu
root=/qualification-runtime
[ "$(stat -c '%d:%i:%u' -- "$root")" = "$1" ] || exit 21
# The bind excludes submounts. Reject links, special files, hardlinked
# regular files and unexpected owners before removing any descendant.
unexpected=$(find "$root" -xdev -mindepth 1 \( ! -type d ! -type f -o -type f -links +1 -o ! -uid "$2" ! -uid "$3" \) -print -quit)
[ -z "$unexpected" ] || exit 22
find "$root" -xdev -mindepth 1 -depth -delete
[ -z "$(find "$root" -xdev -mindepth 1 -print -quit)" ] || exit 23
'@
            $cleanupScript = $cleanupScript -replace '\r\n', [string][char]10
            $cleanupArgs = @('run', '--rm', '--network', 'none', '--read-only', '--user', '0:0',
                '--cap-drop', 'ALL', '--cap-add', 'DAC_OVERRIDE', '--cap-add', 'FOWNER',
                '--security-opt', 'no-new-privileges', '--entrypoint', 'sh',
                '--mount', "type=bind,source=$resolvedRoot,target=/qualification-runtime,bind-recursive=disabled",
                'moeller-lars-local-preview:latest', '-ec', $cleanupScript, 'cleanup', $runtimeIdentity, $hostUid, $apacheUid)
            docker @cleanupArgs
            if ($LASTEXITCODE -ne 0) { throw "Owned browser runtime cleanup rejected (exit $LASTEXITCODE); preserved for inspection." }
            $currentIdentity = stat -c '%d:%i:%u' -- $resolvedRoot
            if ($LASTEXITCODE -ne 0 -or $currentIdentity -cne $runtimeIdentity) { throw 'Cleanup runtime identity changed.' }
            [IO.Directory]::Delete($resolvedRoot, $false)
        } else {
            if (Get-ChildItem -LiteralPath $resolvedRoot -Recurse -Force | Where-Object { $_.Attributes -band [IO.FileAttributes]::ReparsePoint }) {
                throw 'Cleanup target failed reparse verification; preserved for inspection.'
            }
            Remove-Item -LiteralPath $resolvedRoot -Recurse -Force
        }
        Add-Content -LiteralPath $reportPath -Encoding utf8 -Value 'Cleanup: owned containers and runtime removed.'
    } catch {
        Add-Content -LiteralPath $reportPath -Encoding utf8 -Value ('Cleanup failed: '+$_.Exception.Message)
        throw
    } finally {
        # Retain local structured diagnostics, but redact generated credentials.
        # No retired workflow-specific review-safe marker or upload contract.
        $secrets = @($passwordValue, $values.PLAYWRIGHT_ADMIN_PASSWORD) | Where-Object { $_ }
        foreach ($name in @('qualification.log', 'playwright-results.json', 'playwright-discovery.json', 'pest-results.xml')) {
            $file = Join-Path $reportDirectory $name
            if (Test-Path -LiteralPath $file -PathType Leaf) {
                $content = Get-Content -LiteralPath $file -Raw
                if ($null -ne $content) {
                    foreach ($secret in $secrets) { $content = $content.Replace([string]$secret, '[redacted]') }
                    Set-Content -LiteralPath $file -Encoding utf8 -Value $content
                }
            }
        }
    }
}
# A failing suite may have many more failures than the log tail can show.
# List only bounded test identifiers from the already-redacted JUnit report.
$junitReport = Join-Path $reportDirectory 'pest-results.xml'
if ($testExit -ne 0 -and (Test-Path -LiteralPath $junitReport -PathType Leaf)) {
    try {
        $testReport = New-Object System.Xml.XmlDocument
        $readerSettings = New-Object System.Xml.XmlReaderSettings
        $readerSettings.DtdProcessing = [System.Xml.DtdProcessing]::Prohibit
        $reader = [System.Xml.XmlReader]::Create($junitReport, $readerSettings)
        try { $testReport.Load($reader) } finally { $reader.Dispose() }
        $cases = $testReport.SelectNodes('//testcase[failure or error or warning or skipped]')
        foreach ($case in ($cases | Select-Object -First 30)) {
            $name = ($case.GetAttribute('name') -replace '[\p{Cc}\p{Cf}]', ' ').Trim()
            if ($name.Length -gt 240) { $name = $name.Substring(0, 240) }
            $file = [IO.Path]::GetFileName($case.GetAttribute('file'))
            $line = $case.GetAttribute('line')
            $kind = $case.SelectSingleNode('failure | error | warning | skipped').LocalName
            Write-Output ("[php-result] {0}: {1}:{2} {3}" -f $kind, $file, $line, $name)
        }
        if ($cases.Count -gt 30) { Write-Output "[php-result] $($cases.Count - 30) more cases in the report." }
    } catch {
        Write-Output '[php-result] Could not summarize the JUnit report; see the qualification log.'
    }
}
# Never stream an entire failure report into the terminal scrollback.
Get-Content -LiteralPath $reportPath -Tail 16 | ForEach-Object {
    if ($_.Length -gt 500) { Write-Output ($_.Substring(0, 500) + ' ... (see log)') }
    else { Write-Output $_ }
}
Write-Host "Qualification log: $reportPath"
exit $testExit
