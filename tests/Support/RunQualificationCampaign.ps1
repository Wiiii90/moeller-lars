# Explicitly authorized local qualification orchestration. Database ownership and
# cleanup remain exclusively with the existing isolated runners.
[CmdletBinding()]
param(
    [Parameter(Mandatory)][ValidatePattern('^[0-9a-f]{40}$')][string]$Candidate,
    [Parameter(Mandatory)][ValidateSet('FeatureRepair', 'Full')][string]$Scope
)

$ErrorActionPreference = 'Stop'
trap {
    Write-Error -ErrorRecord $_ -ErrorAction Continue
    exit 1
}
$repoPath = (Get-Location).Path
$runner = Join-Path $repoPath 'tests/Support/RunPublicationConcurrency.ps1'
$sessionRunner = Join-Path $repoPath 'tests/Support/RunPublicSessionConcurrency.ps1'
$pwsh = (Get-Command pwsh -CommandType Application).Source

function Assert-Candidate {
    $branch = git branch --show-current
    if ($LASTEXITCODE -ne 0 -or $branch -ne 'testing') { throw 'Use the existing testing worktree.' }
    $root = git rev-parse --show-toplevel
    if ($LASTEXITCODE -ne 0 -or [IO.Path]::GetFullPath($root) -ne $repoPath) {
        throw 'Run from the root of the testing worktree.'
    }
    $head = git rev-parse HEAD
    if ($LASTEXITCODE -ne 0 -or $head -ne $Candidate) { throw 'The local HEAD differs from the explicitly approved candidate.' }
    $dirty = git status --porcelain --untracked-files=no
    if ($LASTEXITCODE -ne 0 -or $dirty) { throw 'The candidate has tracked changes; do not reset or overwrite them.' }
}

Assert-Candidate
if (-not (Test-Path -LiteralPath 'vendor/autoload.php')) { throw 'Locked PHP dependencies must be prepared before qualification.' }
if ($Scope -eq 'Full' -and -not (Test-Path -LiteralPath 'node_modules/@playwright/test/package.json')) {
    throw 'Locked JavaScript dependencies and configured browser binaries must be prepared before qualification.'
}

$campaignRoot = Join-Path ([IO.Path]::GetTempPath()) "moeller-campaign-$([guid]::NewGuid().ToString('N'))"
New-Item -ItemType Directory -Path $campaignRoot | Out-Null
$results = [Collections.Generic.List[object]]::new()
$manifest = @{
    candidate = $Candidate
    scope = $Scope
    started_utc = [DateTime]::UtcNow.ToString('o')
    composer_lock_sha256 = (Get-FileHash composer.lock -Algorithm SHA256).Hash
    package_lock_sha256 = (Get-FileHash package-lock.json -Algorithm SHA256).Hash
    results = $results
}
function Save-Manifest {
    $manifest | ConvertTo-Json -Depth 6 | Set-Content -LiteralPath (Join-Path $campaignRoot 'manifest.json') -Encoding utf8
}
Save-Manifest
Write-Host "Candidate: $Candidate"
Write-Host "Campaign evidence: $campaignRoot"

function Invoke-Stage {
    param([string]$Name, [string]$Executable, [string[]]$Arguments, [string]$BrowserProject = '')
    Assert-Candidate
    $stageRoot = Join-Path $campaignRoot $Name
    New-Item -ItemType Directory -Path $stageRoot | Out-Null
    $log = Join-Path $stageRoot 'console.log'
    $started = [DateTime]::UtcNow
    $overrides = @{ TMP = $stageRoot; TEMP = $stageRoot }
    if ($BrowserProject) {
        $overrides.PLAYWRIGHT_HTML_OUTPUT_DIR = Join-Path $stageRoot 'playwright-report'
        $overrides.PLAYWRIGHT_HTML_OPEN = 'never'
        $overrides.PLAYWRIGHT_JSON_OUTPUT_FILE = Join-Path $stageRoot 'playwright-results.json'
        $Arguments += @('--reporter=line,html,json', '--retries=0', '--output', (Join-Path $stageRoot 'test-results'))
    }
    $previous = @{}
    $code = 1
    try {
        foreach ($entry in $overrides.GetEnumerator()) {
            $previous[$entry.Key] = [Environment]::GetEnvironmentVariable($entry.Key, 'Process')
            [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process')
        }
        Write-Host "Running $Name; evidence: $stageRoot"
        & $Executable @Arguments 2>&1 | ForEach-Object {
            $line = [string]$_
            $line
            # The child runner already limits its visible Browser progress.
            # Forward those lines instead of hiding them in the stage log.
            if ($BrowserProject -and $line -match '^\s*(?:Running \d+ tests? using \d+ workers?|\[\d+/\d+\]|\d+\) \[|\d+ (?:failed|passed|skipped|flaky)\b)') {
                Write-Host "[$Name] $line"
            }
        } | Out-File -LiteralPath $log -Encoding utf8
        $code = $LASTEXITCODE
    } catch {
        Add-Content -LiteralPath $log -Encoding utf8 -Value ($_ | Out-String)
        $code = 1
    } finally {
        foreach ($entry in $previous.GetEnumerator()) {
            [Environment]::SetEnvironmentVariable($entry.Key, $entry.Value, 'Process')
        }
    }
    if ($BrowserProject -and $code -eq 0 -and -not (Test-Path -LiteralPath $overrides.PLAYWRIGHT_JSON_OUTPUT_FILE)) {
        Add-Content -LiteralPath $log -Value 'Missing fresh structured Playwright result.'
        $code = 1
    }
    if ($BrowserProject -eq 'profiling-chromium') {
        $profile = Get-Item -LiteralPath 'artifacts/performance/admin-interactions.json' -ErrorAction SilentlyContinue
        if ($profile -and $profile.LastWriteTimeUtc -ge $started) {
            Copy-Item -LiteralPath $profile.FullName -Destination (Join-Path $stageRoot 'admin-interactions.json')
        } elseif ($code -eq 0) {
            Add-Content -LiteralPath $log -Value 'Missing fresh Admin profiling measurements.'
            $code = 1
        }
    }
    $results.Add([pscustomobject]@{
        stage = $Name
        exit_code = $code
        status = if ($code -eq 0) { 'passed' } else { 'failed' }
        seconds = [Math]::Round(([DateTime]::UtcNow - $started).TotalSeconds, 1)
        evidence = $stageRoot
    })
    Save-Manifest
    Get-Content -LiteralPath $log -Tail 10 | ForEach-Object {
        if ($_.Length -gt 500) { Write-Host ($_.Substring(0, 500) + ' ... (see log)') }
        else { Write-Host $_ }
    }
    Write-Host "$Name exit code: $code"
    Assert-Candidate
    return $code
}

function Invoke-IsolatedSuite {
    param([string]$Name, [string]$Suite, [string[]]$Targets = @())
    return Invoke-Stage -Name $Name -Executable $pwsh -Arguments (
        @('-NoProfile', '-File', $runner, '-QualificationSuite', $Suite, '-Linux') + $Targets
    )
}

if ($Scope -eq 'FeatureRepair') {
    $targets = @(
        'tests/Feature/Public/Media/OriginalAccessTest.php'
        'tests/Feature/Public/Seo/SeoRoutesTest.php'
        'tests/Feature/Admin/ContactEditingTest.php'
        'tests/Feature/Admin/Journal/JournalSettingsAutosaveTest.php'
        'tests/Feature/Public/Contact/ContactWorkflowTest.php'
        'tests/Feature/Public/SitePageHeadingTest.php'
        'tests/Feature/Public/Publication/CommittedPublicReadTest.php'
        'tests/Feature/Admin/Gallery'
        'tests/Feature/Admin/General'
        'tests/Feature/Admin/Pages'
        '--compact'
        '--fail-on-warning'
    )
    $null = Invoke-IsolatedSuite -Name 'feature-repair' -Suite Feature -Targets $targets
} else {
    $null = Invoke-Stage -Name 'javascript' -Executable 'npm.cmd' -Arguments @('run', 'test:js')
    $build = Invoke-Stage -Name 'build' -Executable 'npm.cmd' -Arguments @('run', 'build')
    $null = Invoke-IsolatedSuite -Name 'unit' -Suite Unit -Targets @('--compact', '--fail-on-warning')
    $null = Invoke-IsolatedSuite -Name 'integration' -Suite Integration -Targets @('--exclude-group=concurrency', '--compact', '--fail-on-warning')
    $null = Invoke-IsolatedSuite -Name 'migration' -Suite Migration -Targets @('--compact', '--fail-on-warning')
    $null = Invoke-IsolatedSuite -Name 'schema' -Suite Schema
    $null = Invoke-IsolatedSuite -Name 'feature' -Suite Feature -Targets @('--compact', '--fail-on-warning')
    $null = Invoke-Stage -Name 'publication-concurrency' -Executable $pwsh -Arguments @('-NoProfile', '-File', $runner, '-Linux', '--compact', '--fail-on-warning')
    $null = Invoke-Stage -Name 'public-session-concurrency' -Executable $pwsh -Arguments @('-NoProfile', '-File', $sessionRunner, '--compact', '--fail-on-warning')
    $null = Invoke-IsolatedSuite -Name 'phpstan' -Suite Analyse
    $null = Invoke-Stage -Name 'pint' -Executable 'php' -Arguments @('vendor/bin/pint', '--test')
    foreach ($project in @('component-chromium', 'e2e-chromium', 'e2e-webkit-desktop', 'e2e-webkit-mobile', 'e2e-chromium-mobile', 'profiling-chromium', 'e2e-chromium-publication')) {
        if ($build -ne 0) {
            $results.Add([pscustomobject]@{ stage = $project; exit_code = $null; status = 'blocked'; reason = 'Build failed' })
            Save-Manifest
            continue
        }
        $null = Invoke-Stage -Name $project -Executable $pwsh -Arguments @(
            '-NoProfile', '-File', $runner, '-QualificationSuite', 'Browser', "--project=$project"
        ) -BrowserProject $project
    }
}
$manifest.finished_utc = [DateTime]::UtcNow.ToString('o')
Save-Manifest
$results | Format-Table stage, status, exit_code, seconds -AutoSize
Write-Host "Campaign manifest and diagnostics: $campaignRoot"
if ($results | Where-Object { $_.status -ne 'passed' }) { exit 1 }
exit 0
