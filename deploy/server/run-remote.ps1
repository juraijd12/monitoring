# Runs one of the scripts in this folder on the server over SSH, with sudo.
# You type the SSH password and the sudo password yourself; nothing is stored.
# Usage: .\deploy\server\run-remote.ps1 inspect.sh
param(
    [Parameter(Mandatory = $true)][string]$Script,
    [string]$ServerHost = '192.168.254.200'
)

$path = Join-Path $PSScriptRoot $Script
if (-not (Test-Path $path)) { Write-Error "No such script: $path"; exit 1 }

$user = Read-Host "SSH username for $ServerHost"
$text = (Get-Content -Raw $path) -replace "`r`n", "`n"
$b64 = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($text))

# Script travels base64-encoded inside the command, runs from a private temp file, then is removed.
$remote = "f=`$(mktemp) && echo $b64 | base64 -d > `$f && sudo bash `$f; rc=`$?; rm -f `$f; exit `$rc"
ssh -t "$user@$ServerHost" $remote
Write-Host "`nFinished (exit $LASTEXITCODE)."
