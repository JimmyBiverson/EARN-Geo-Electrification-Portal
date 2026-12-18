$ErrorActionPreference='Stop'
Set-Location (Join-Path $PSScriptRoot '../..')
$root=(Resolve-Path storage/spatial).Path
$env:PROJ_DATA="$root/pgsql/share/contrib/postgis-3.7/proj"
$ctl="$root/pgsql/bin/pg_ctl.exe"
& $ctl -D "$root/data" status
if ($LASTEXITCODE -eq 3) {
    & $ctl -D "$root/data" -l "$root/server.log" -o "-h 127.0.0.1 -p 55436" -w start
}
if ($LASTEXITCODE) {throw 'Postgres unavailable'}
if (!(Get-NetTCPConnection -LocalPort 18086 -State Listen -ErrorAction SilentlyContinue)) {
    php artisan reverb:start --host=127.0.0.1 --port=18086
}
