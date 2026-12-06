# Measures deployments from Windows with the deployment.phar built in WSL by speed.sh, see readme.md.
# Usage: powershell -ExecutionPolicy Bypass -File speed.ps1 [-Php path\to\php.exe] [run.php options]
param(
	[string]$Php = 'php',
	[Parameter(ValueFromRemainingArguments = $true)][string[]]$Options = @()
)
$ErrorActionPreference = 'Stop'

if (-not (Test-Path (Join-Path $PSScriptRoot 'deployment.phar'))) {
	throw "Missing deployment.phar, build it in WSL: tests/speed/speed.sh --build-only"
}
& $Php (Join-Path $PSScriptRoot 'run.php') @Options
exit $LASTEXITCODE
