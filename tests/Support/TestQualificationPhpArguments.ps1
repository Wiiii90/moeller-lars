# Pure regression of the real runner's argument builders and invocation.
# No database, Docker, PHP or other external process is started.
$ErrorActionPreference = 'Stop'
$tokens = $null
$errors = $null
$ast = [System.Management.Automation.Language.Parser]::ParseFile(
    (Join-Path $PSScriptRoot 'RunPublicationConcurrency.ps1'), [ref]$tokens, [ref]$errors)
if ($errors.Count -ne 0) { throw ($errors | Out-String) }
foreach ($name in @('Get-QualificationPestArguments', 'Invoke-QualificationPhp', 'Get-IsolatedContainerArguments')) {
    $definition = $ast.FindAll({
        param($node)
        $node -is [System.Management.Automation.Language.FunctionDefinitionAst] -and $node.Name -ceq $name
    }, $true)
    if ($definition.Count -ne 1) { throw "Expected one function: $name" }
    . ([scriptblock]::Create($definition[0].Extent.Text))
}
function Assert-Arguments {
    param([string[]]$Actual, [string[]]$Expected)
    if ($Actual.Count -ne $Expected.Count) { throw "Argument count mismatch: $($Actual -join '|')" }
    for ($i = 0; $i -lt $Expected.Count; $i++) {
        if ($Actual[$i] -cne $Expected[$i]) { throw "Argument mismatch at index $i" }
    }
}
$runtimeRoot = 'C:/owned runtime'
$containerRoot = '/var/www/html/storage/framework/testing/owned'
$phpOptions = @('-d', 'memory_limit=512M')
$strict = @('--compact', '--fail-on-warning', '--fail-on-empty-test-suite', '--fail-on-skipped', '--fail-on-risky', '--fail-on-incomplete')
$tail = @('--cache-directory', "$runtimeRoot/phpunit-cache", '--log-junit', "$runtimeRoot/pest-results.xml")
foreach ($suite in @('Unit', 'Feature', 'Migration', 'Integration')) {
    Assert-Arguments -Actual @(Get-QualificationPestArguments -Suite $suite -Runtime $runtimeRoot -Additional $strict) `
        -Expected (@('vendor/bin/pest', "--testsuite=$suite") + $tail + $strict)
}
Assert-Arguments -Actual @(Get-QualificationPestArguments -Suite Coverage -Runtime $runtimeRoot -Additional $strict) `
    -Expected (@('vendor/bin/pest', '--coverage', '--only-summary-for-coverage-text', "--coverage-clover=$runtimeRoot/coverage.xml", '--exclude-group=concurrency') + $tail + $strict)
Assert-Arguments -Actual @(Get-QualificationPestArguments -Suite Integration -Runtime $runtimeRoot -Additional (@('--exclude-group=concurrency') + $strict)) `
    -Expected (@('vendor/bin/pest', '--testsuite=Integration') + $tail + @('--exclude-group=concurrency') + $strict)
Assert-Arguments -Actual @(Get-QualificationPestArguments -Runtime $runtimeRoot) `
    -Expected (@('vendor/bin/pest', 'tests/Integration/Publication/PublicationConcurrencyTest.php') + $tail)

$repoPath = 'C:/owned checkout'
$containerApp = '/var/www/html'
$containerId = 'owned'
$rootEnvironmentFiles = @()
$values = @{}
$sourceVolume = 'owned-navigation-source'
$sourceVolumeOwned = $false
$navigationComparison = $false
$bindArguments = @('--network', 'container:owned', '--workdir', $containerApp,
    '--mount', "type=bind,source=$repoPath,target=$containerApp,readonly",
    '--mount', "type=bind,source=$runtimeRoot,target=$containerRoot")
Assert-Arguments -Actual @(Get-IsolatedContainerArguments) -Expected $bindArguments
$sourceVolumeOwned = $true
$volumeArguments = @('--network', 'container:owned', '--workdir', $containerApp,
    '--mount', "type=volume,source=$sourceVolume,target=$containerApp,readonly,volume-nocopy",
    '--mount', "type=bind,source=$runtimeRoot,target=$containerRoot")
Assert-Arguments -Actual @(Get-IsolatedContainerArguments) -Expected $volumeArguments
$sourceVolumeOwned = $false

function php { $script:captured = @($args); $global:LASTEXITCODE = 17 }
function docker { $script:captured = @($args); $global:LASTEXITCODE = 23 }
function Get-IsolatedContainerArguments { @('--network', 'container:owned') }
$linux = $false
Invoke-QualificationPhp -PhpArguments @('artisan')
if ($LASTEXITCODE -ne 17) { throw 'Native failure was swallowed' }
Assert-Arguments -Actual $captured -Expected ($phpOptions + @('artisan'))
Invoke-QualificationPhp -PhpArguments @('artisan', 'migrate', '--force')
if ($LASTEXITCODE -ne 17) { throw 'Native failure was swallowed' }
Assert-Arguments -Actual $captured -Expected ($phpOptions + @('artisan', 'migrate', '--force'))

# Browser selects the explicit container user regardless of the host OS.
# Non-Pest arguments avoid filesystem/cache mount setup in this pure test.
$linux = $true
$QualificationSuite = 'Browser'
Invoke-QualificationPhp -PhpArguments @("$runtimeRoot/script.php", '--strict', "$runtimeRoot/a b.xml")
if ($LASTEXITCODE -ne 23) { throw 'Container failure was swallowed' }
Assert-Arguments -Actual $captured -Expected @(
    'run', '--rm', '--entrypoint', 'php', '--network', 'container:owned', '--user', 'www-data',
    'moeller-lars-local-preview:latest', '-d', 'memory_limit=512M', '-d', 'variables_order=EGPCS',
    '-d', "sys_temp_dir=$containerRoot/php-temp", '-d', "upload_tmp_dir=$containerRoot/php-upload",
    "$containerRoot/script.php", '--strict', "$containerRoot/a b.xml"
)
$navigationComparison = $true
$probeExpectedImage = 'sha256:' + ('a' * 64)
Invoke-QualificationPhp -PhpArguments @('artisan', 'migrate', '--force')
if ($LASTEXITCODE -ne 23) { throw 'Comparison container failure was swallowed' }
Assert-Arguments -Actual $captured -Expected @(
    'run', '--rm', '--entrypoint', 'php', '--network', 'container:owned', '--user', 'www-data',
    $probeExpectedImage, '-d', 'memory_limit=512M', '-d', 'variables_order=EGPCS',
    '-d', "sys_temp_dir=$containerRoot/php-temp", '-d', "upload_tmp_dir=$containerRoot/php-upload",
    'artisan', 'migrate', '--force'
)
Write-Host 'Qualification PHP argument regression passed.'
exit 0
