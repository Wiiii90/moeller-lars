# Explicitly authorized local qualification orchestration. Database ownership and
# cleanup remain exclusively with the existing isolated runners.
[CmdletBinding()]
param(
    [Parameter(Mandatory)][ValidatePattern('^[0-9a-f]{40}$')][string]$Candidate,
    [Parameter(Mandatory)][ValidateSet('Full')][string]$Scope
)

$ErrorActionPreference = 'Stop'
trap {
    Write-Error -ErrorRecord $_ -ErrorAction Continue
    exit 1
}
$repoPath = (Get-Location).Path
$runner = Join-Path $repoPath 'tests/Support/RunPublicationConcurrency.ps1'
$sessionRunner = Join-Path $repoPath 'tests/Support/RunPublicSessionConcurrency.ps1'
$pwsh = (Get-Process -Id $PID).Path
$script:sourceEvidence = $null
$script:frontendEvidence = $null
if (-not $IsWindows) { throw 'The full campaign requires the existing Windows host Public Session runner.' }

function Assert-Candidate {
    $branch = git branch --show-current
    if ($LASTEXITCODE -ne 0 -or $branch -notin @('dev', 'testing')) { throw 'Use the approved dev or testing worktree.' }
    $root = git rev-parse --show-toplevel
    if ($LASTEXITCODE -ne 0 -or [IO.Path]::GetFullPath($root) -ne $repoPath) {
        throw 'Run from the root of the approved worktree.'
    }
    $head = git rev-parse HEAD
    if ($LASTEXITCODE -ne 0 -or $head -ne $Candidate) { throw 'The local HEAD differs from the explicitly approved candidate.' }
    $source = node tests/Support/qualification-source.mjs $Candidate
    if ($LASTEXITCODE -ne 0 -or -not $source) { throw 'Prepared source verification failed.' }
    if ($null -eq $script:sourceEvidence) { $script:sourceEvidence = $source }
    elseif ($source -cne $script:sourceEvidence) { throw 'Prepared source or locked/generated Filament assets changed.' }
    if ($null -ne $script:frontendEvidence) {
        $frontend = node scripts/check-vite-manifest.mjs --json
        if ($LASTEXITCODE -ne 0 -or $frontend -cne $script:frontendEvidence) { throw 'Prepared frontend outputs changed.' }
    }
}

Assert-Candidate
if (-not (Test-Path -LiteralPath 'vendor/autoload.php')) { throw 'Locked PHP dependencies must be prepared before qualification.' }
if (-not (Test-Path -LiteralPath 'node_modules/@playwright/test/package.json')) {
    throw 'Locked JavaScript dependencies and configured browser binaries must be prepared before qualification.'
}

. (Join-Path $PSScriptRoot 'QualificationEvidence.ps1')
$campaignRoot = New-QualificationEvidenceDirectory -RepoPath $repoPath -Name "campaign-$([guid]::NewGuid().ToString('N'))"
$script:sourceEvidence | Set-Content -LiteralPath (Join-Path $campaignRoot 'source-evidence.json') -Encoding utf8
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
    param([string]$Name, [string]$Executable, [string[]]$Arguments, [string]$BrowserProject = '', [switch]$Isolated, [switch]$Pest, [switch]$Schema)
    Assert-Candidate
    $stageRoot = Join-Path $campaignRoot $Name
    New-Item -ItemType Directory -Path $stageRoot | Out-Null
    $log = Join-Path $stageRoot 'console.log'
    $started = [DateTime]::UtcNow
    # Retained evidence is not a general-purpose temporary-file directory.
    $overrides = @{ MOELLER_LARS_QUALIFICATION_REPORT_DIRECTORY = $stageRoot }
    if ($BrowserProject) {
        $Arguments += '--retries=0'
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
            # The child runner already limits its visible Browser/PHP progress.
            # Forward those lines instead of hiding them in the stage log.
            if ($line -match '^\[php-progress\] ' -and $line.Length -le 260) {
                Write-Host "[$Name] $line"
            } elseif ($BrowserProject -and $line -match '^\s*(?:Running \d+ tests? using \d+ workers?|\[\d+/\d+\]|\d+\) \[|\d+ (?:failed|passed|skipped|flaky)\b)') {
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
    if ($BrowserProject -and $code -eq 0 -and -not (Test-Path -LiteralPath (Join-Path $stageRoot 'playwright-results.json'))) {
        Add-Content -LiteralPath $log -Value 'Missing fresh structured Playwright result.'
        $code = 1
    }
    if ($Isolated -and $code -eq 0) {
        $qualification = Join-Path $stageRoot 'qualification.log'
        if (-not (Test-Path -LiteralPath $qualification -PathType Leaf) -or
            -not (Select-String -LiteralPath $qualification -Pattern '^Cleanup: owned containers? and runtime removed\.$' -Quiet)) {
            Add-Content -LiteralPath $log -Value 'Missing positive owned-runtime cleanup evidence.'
            $code = 1
        }
    }
    if ($Pest -and $code -eq 0 -and -not (Test-Path -LiteralPath (Join-Path $stageRoot 'pest-results.xml') -PathType Leaf)) {
        Add-Content -LiteralPath $log -Value 'Missing structured Pest result.'
        $code = 1
    }
    if ($Schema -and $code -eq 0 -and -not (Test-Path -LiteralPath (Join-Path $stageRoot 'postgresql-catalog.json') -PathType Leaf)) {
        Add-Content -LiteralPath $log -Value 'Missing retained physical PostgreSQL catalog.'
        $code = 1
    }
    if ($BrowserProject -eq 'profiling-chromium') {
        $profile = Get-Item -LiteralPath (Join-Path $stageRoot 'admin-interactions.json') -ErrorAction SilentlyContinue
        if ($code -eq 0 -and (-not $profile -or $profile.LastWriteTimeUtc -lt $started)) {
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
    ) -Isolated -Pest:($Suite -in @('Unit', 'Integration', 'Migration', 'Feature')) -Schema:($Suite -eq 'Schema')
}

# This pure source regression invokes no native PHP, database or container.
# Failure blocks only checks that use the shared PHP/Browser runner.
$argumentCheck = Invoke-Stage -Name 'php-runner-arguments' -Executable $pwsh -Arguments @(
    '-NoProfile', '-File', (Join-Path $repoPath 'tests/Support/TestQualificationPhpArguments.ps1')
)

# Complete locked audits are independent of one another. An unavailable
# registry is not a pass and no dependency-executing stage follows a failed audit.
$phpAudit = Invoke-Stage -Name 'audit-php' -Executable 'composer' -Arguments @('audit', '--locked', '--no-interaction', '--format=json')
$jsAudit = Invoke-Stage -Name 'audit-frontend' -Executable 'npm.cmd' -Arguments @('audit', '--package-lock-only', '--include=dev', '--audit-level=info', '--json')
if ($phpAudit -ne 0 -or $jsAudit -ne 0) {
    $manifest.blocked_reason = 'Locked dependency audit failed or was unavailable; resolve and review the exact locks before qualification.'
} else {
    $strictPest = @('--compact', '--fail-on-warning', '--fail-on-empty-test-suite', '--fail-on-skipped', '--fail-on-risky', '--fail-on-incomplete')
    $null = Invoke-Stage -Name 'javascript' -Executable 'npm.cmd' -Arguments @('run', 'test:js')
    $build = Invoke-Stage -Name 'build' -Executable 'npm.cmd' -Arguments @('run', 'build')
    if ($build -eq 0) {
        $build = Invoke-Stage -Name 'frontend-manifest' -Executable 'node' -Arguments @('scripts/check-vite-manifest.mjs')
        if ($build -eq 0) {
            $script:frontendEvidence = node scripts/check-vite-manifest.mjs --json
            if ($LASTEXITCODE -ne 0 -or -not $script:frontendEvidence) { throw 'Cannot retain generated frontend evidence.' }
            $script:frontendEvidence | Set-Content -LiteralPath (Join-Path $campaignRoot 'frontend-evidence.json') -Encoding utf8
        }
    }
    $base = Invoke-Stage -Name 'canonical-media-base' -Executable 'docker' -Arguments @('build', '--target', 'php-base-build', '--tag', 'moeller-lars-local-preview:latest', '.')
    if ($base -eq 0 -and $argumentCheck -eq 0) {
        $null = Invoke-IsolatedSuite -Name 'unit' -Suite Unit -Targets $strictPest
        $null = Invoke-IsolatedSuite -Name 'integration' -Suite Integration -Targets (@('--exclude-group=concurrency') + $strictPest)
        $null = Invoke-IsolatedSuite -Name 'migration' -Suite Migration -Targets $strictPest
        $null = Invoke-IsolatedSuite -Name 'schema' -Suite Schema
        $null = Invoke-IsolatedSuite -Name 'feature' -Suite Feature -Targets $strictPest
        $null = Invoke-Stage -Name 'publication-concurrency' -Executable $pwsh -Arguments (@('-NoProfile', '-File', $runner, '-Linux') + $strictPest) -Isolated -Pest
        $null = Invoke-IsolatedSuite -Name 'phpstan' -Suite Analyse
    } else {
        foreach ($stage in @('unit', 'integration', 'migration', 'schema', 'feature', 'publication-concurrency', 'phpstan')) {
            $results.Add([pscustomobject]@{ stage = $stage; exit_code = $null; status = 'blocked'; reason = 'Canonical PHP/media base build or PHP runner argument regression failed' })
        }
        Save-Manifest
    }
    $null = Invoke-Stage -Name 'public-session-concurrency' -Executable $pwsh -Arguments (@('-NoProfile', '-File', $sessionRunner) + $strictPest) -Isolated -Pest
    $null = Invoke-Stage -Name 'pint' -Executable 'php' -Arguments @('vendor/bin/pint', '--test')
    foreach ($project in @('component-chromium', 'e2e-chromium', 'e2e-webkit-desktop', 'e2e-webkit-mobile', 'e2e-chromium-mobile', 'profiling-chromium', 'e2e-chromium-publication')) {
        if ($build -ne 0 -or $base -ne 0 -or $argumentCheck -ne 0) {
            $results.Add([pscustomobject]@{ stage = $project; exit_code = $null; status = 'blocked'; reason = 'Frontend, canonical PHP/media base build or PHP runner argument regression failed' })
            Save-Manifest
            continue
        }
        $null = Invoke-Stage -Name $project -Executable $pwsh -Arguments @(
            '-NoProfile', '-File', $runner, '-QualificationSuite', 'Browser', "--project=$project"
        ) -BrowserProject $project -Isolated
    }
}
# Source-only Docs checks are independent of database and dependency audit results.
$null = Invoke-Stage -Name 'documentation-links' -Executable 'php' -Arguments @('scripts/check-documentation-links.php', '--check')
$null = Invoke-Stage -Name 'architecture-routes' -Executable 'php' -Arguments @('scripts/check-architecture-routes.php', '--check')
# All existing source-derived generators support a non-mutating --check.
# Docs owners regenerate and review stale artifacts before candidate freeze.
foreach ($generator in @('inventory', 'relations', 'eloquent', 'import-diagrams', 'call-graph', 'lifecycles', 'ui-surfaces', 'working-operations')) {
    $null = Invoke-Stage -Name "architecture-$generator" -Executable 'php' -Arguments @("scripts/generate-architecture-$generator.php", '--check')
}
$manifest.finished_utc = [DateTime]::UtcNow.ToString('o')
Save-Manifest
$results | Format-Table stage, status, exit_code, seconds -AutoSize
Write-Host "Campaign manifest and diagnostics: $campaignRoot"
if ($results | Where-Object { $_.status -ne 'passed' }) { exit 1 }
exit 0
