$ErrorActionPreference = 'Stop'

# Fixed maintenance entry point. The shared build helper enforces exclusive
# Hotfix ownership of the persistent preview during v0.4.1.
& (Join-Path $PSScriptRoot 'local-preview.ps1') -PreviewBranch 'hotfix/v0.4.1'
