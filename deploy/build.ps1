# Builds the Exabytes upload package: deploy\out\roadsafe-exabytes.zip
#
#   Run from the repo folder in PowerShell:   powershell -ExecutionPolicy Bypass -File deploy\build.ps1
#
# The zip holds two folders that match the cPanel home folder:
#   roadsafe\      the Laravel app (code, vendor, storage). Goes NEXT TO public_html, never inside it.
#   public_html\   the public files (index.php, .htaccess, built CSS/JS, images). Their contents go INTO public_html.
# No passwords are in the zip. The settings file is made separately as deploy\out\roadsafe.env.

$ErrorActionPreference = 'Stop'
$repo  = Split-Path -Parent $PSScriptRoot
$web   = Join-Path $repo 'web'
$out   = Join-Path $PSScriptRoot 'out'
$stage = Join-Path $out 'stage'

Write-Host '1/5 Building CSS and JavaScript...'
Push-Location $web
npm run build
if ($LASTEXITCODE) { throw 'npm run build failed' }
Pop-Location

Write-Host '2/5 Copying the app (no .env, tests, node_modules or local files)...'
if (Test-Path $stage) { Remove-Item -Recurse -Force $stage }
New-Item -ItemType Directory -Force (Join-Path $stage 'roadsafe') | Out-Null
robocopy $web (Join-Path $stage 'roadsafe') /E /NFL /NDL /NJH /NJS /NP `
    /XD node_modules tests vendor .git .idea .vscode `
    /XF .env .env.backup .env.production *.log .phpunit.result.cache hot | Out-Null
if ($LASTEXITCODE -ge 8) { throw "robocopy failed ($LASTEXITCODE)" }
# Start the server with empty logs, caches, sessions and uploads.
$app = Join-Path $stage 'roadsafe'
foreach ($d in 'storage\logs', 'storage\framework\cache\data', 'storage\framework\sessions', 'storage\framework\views', 'storage\app\private', 'bootstrap\cache') {
    $p = Join-Path $app $d
    if (Test-Path $p) { Get-ChildItem $p -Force | Where-Object { $_.Name -ne '.gitignore' } | Remove-Item -Recurse -Force }
    New-Item -ItemType Directory -Force $p | Out-Null
}

Write-Host '3/5 Installing PHP packages for PHP 8.3 (no dev tools)...'
Push-Location $app
composer install --no-dev --optimize-autoloader --no-interaction --no-progress
if ($LASTEXITCODE) { throw 'composer install failed' }
Remove-Item -Force -ErrorAction SilentlyContinue (Join-Path $app 'bootstrap\cache\*.php')
Pop-Location

Write-Host '4/5 Moving the public files to public_html...'
$public = Join-Path $stage 'public_html'
Move-Item (Join-Path $app 'public') $public
Copy-Item (Join-Path $PSScriptRoot 'index.php') (Join-Path $public 'index.php') -Force

Write-Host '5/5 Zipping...'
$zip = Join-Path $out 'roadsafe-exabytes.zip'
if (Test-Path $zip) { Remove-Item -Force $zip }
# Windows' tar writes forward slashes in the zip (Compress-Archive in PowerShell 5 writes backslashes,
# which the Linux extractor on Exabytes would turn into file names like "roadsafe\app\...").
Push-Location $stage
tar.exe -a -c -f $zip roadsafe public_html
if ($LASTEXITCODE) { throw 'tar failed' }
Pop-Location
Write-Host "Done: $zip ($([math]::Round((Get-Item $zip).Length / 1MB, 1)) MB)"
Write-Host 'Next: upload it with cPanel File Manager, see docs\DEPLOY-EXABYTES.md'
