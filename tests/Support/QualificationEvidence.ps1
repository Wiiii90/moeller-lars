# Canonical ignored local evidence root; disposable application runtime remains separate.
function New-QualificationEvidenceDirectory {
    param(
        [Parameter(Mandatory)][string]$RepoPath,
        [Parameter(Mandatory)][ValidatePattern('^(campaign|qualification|public-session)-[0-9a-f]{32}$')][string]$Name,
        [switch]$UseCampaignStage
    )

    $artifacts = Join-Path $RepoPath 'artifacts'
    $root = Join-Path $artifacts 'qualification'
    foreach ($directory in @($artifacts, $root)) {
        if (-not (Test-Path -LiteralPath $directory)) {
            New-Item -ItemType Directory -Path $directory -Force | Out-Null
        }
        $item = Get-Item -LiteralPath $directory -Force
        if (-not $item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
            throw 'Qualification evidence must use ordinary directories, not files or junctions.'
        }
    }

    if ($UseCampaignStage -and $env:MOELLER_LARS_QUALIFICATION_REPORT_DIRECTORY) {
        $stage = [IO.Path]::GetFullPath($env:MOELLER_LARS_QUALIFICATION_REPORT_DIRECTORY)
        $campaign = Split-Path -Parent $stage
        if ((Split-Path -Parent $campaign) -ne $root -or
            (Split-Path -Leaf $campaign) -cnotmatch '^campaign-[0-9a-f]{32}$' -or
            (Split-Path -Leaf $stage) -cnotmatch '^[a-z][a-z0-9-]*$') {
            throw 'Qualification evidence stage is outside the canonical campaign root.'
        }
        foreach ($directory in @($campaign, $stage)) {
            $item = Get-Item -LiteralPath $directory -Force
            if (-not $item.PSIsContainer -or ($item.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
                throw 'Qualification evidence stage must be an existing ordinary directory.'
            }
        }
        return $stage
    }

    $directory = Join-Path $root $Name
    # Never reuse, overwrite or purge an earlier run.
    New-Item -ItemType Directory -Path $directory | Out-Null
    return $directory
}
