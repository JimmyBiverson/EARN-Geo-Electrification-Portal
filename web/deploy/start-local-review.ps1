$ErrorActionPreference = 'Stop'
$webRoot = (Resolve-Path "$PSScriptRoot/..").Path
$private = Join-Path $webRoot 'storage/app/private'
New-Item -ItemType Directory -Path $private -Force | Out-Null
$keyFile = Join-Path $private 'earn-review.key'
if (-not (Test-Path -LiteralPath $keyFile)) {
    'base64:' + [Convert]::ToBase64String([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32)) |
        Set-Content -LiteralPath $keyFile -Encoding ascii -NoNewline
}
$env:APP_KEY = Get-Content -LiteralPath $keyFile -Raw
$env:APP_ENV = 'local'
$env:APP_DEBUG = 'false'
$env:APP_URL = 'http://localhost:8000'
$env:APP_CONFIG_CACHE = Join-Path $private 'earn-review-config.php'
$env:SESSION_SECURE_COOKIE = 'false'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = Join-Path $private 'earn-review.sqlite'
$env:DB_URL = ''
$env:SESSION_DRIVER = 'database'
$env:CACHE_STORE = 'database'
$env:QUEUE_CONNECTION = 'database'
$env:POSTGIS_ENABLED = 'false'
$env:EARN_NETWORK_FILE = ''
$env:EARN_DONOR_FILE = ''
$env:EARN_STATUS_EMAIL = 'false'
$env:BROADCAST_CONNECTION = 'log'
$env:MAIL_MAILER = 'log'
$gisTools = Join-Path $private 'gis-tools'
if (Test-Path -LiteralPath $gisTools) {
    $env:PYTHONPATH = $gisTools
    $reviewPython = "$env:USERPROFILE/.cache/codex-runtimes/codex-primary-runtime/dependencies/python/python.exe"
    if (Test-Path -LiteralPath $reviewPython) {
        $env:GIS_PYTHON = $reviewPython
    }
}
if (-not (Test-Path -LiteralPath $env:DB_DATABASE)) {
    New-Item -ItemType File -Path $env:DB_DATABASE | Out-Null
}

Push-Location $webRoot
try {
    php artisan migrate --force --no-interaction
    if ($LASTEXITCODE) { throw 'Local review migrations failed.' }
    if ($env:EARN_DEMO_PASSWORD) {
        php artisan earn:demo-logins --verified-local --no-interaction
        if ($LASTEXITCODE) { throw 'Local review account creation failed.' }
    }
    php artisan serve --host=127.0.0.1 --port=8000 --no-reload
} finally {
    Pop-Location
}
