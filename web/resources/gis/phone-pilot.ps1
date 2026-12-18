# Use a USB-connected, authorized Android test phone. No public listener.
param([Parameter(Mandatory)][string]$Device)
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '../..')
$adb = Join-Path $env:LOCALAPPDATA 'Android/sdk/platform-tools/adb.exe'
$dir = (Resolve-Path 'storage/phone-trial-18111').Path
$env:DB_DATABASE=(Resolve-Path "$dir/test.sqlite").Path
$env:DB_CONNECTION='sqlite'
$env:APP_ENV='testing'
$env:APP_DEBUG='false'
$env:SESSION_DRIVER='database'
$env:CACHE_STORE='database'
$env:APP_URL='http://127.0.0.1:18111'
$env:MAIL_MAILER='array'
if (Test-Path bootstrap/cache/config.php) {throw 'Remove the cached deployment configuration before starting a test instance.'}
if ((& $adb -s $Device get-state) -ne 'device') {throw 'Approve USB debugging on the test phone first.'}
$mapping = & $adb -s $Device reverse --list
if ($mapping -match 'tcp:18111 ') {throw 'Phone port 18111 is already forwarded. Check the existing session.'}
$listener=Get-NetTCPConnection -LocalPort 18111 -State Listen -ErrorAction SilentlyContinue
if ($listener) {throw 'Local port 18111 is already in use. Check the existing pilot before starting another one.'}
& $adb -s $Device reverse --no-rebind tcp:18111 tcp:18111
if ($LASTEXITCODE) {throw 'USB forwarding failed'}
try {
    php -S 127.0.0.1:18111 -t public
} finally {
    & $adb -s $Device reverse --remove tcp:18111
}
