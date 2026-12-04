$ErrorActionPreference = 'Stop'

# Fixed maintenance entry point. The normal preview entry continues to select
# dev by default; the actual build and safety checks remain in one owner.
& (Join-Path $PSScriptRoot 'local-preview.ps1') -PreviewBranch 'hotfix/v0.4.1'
