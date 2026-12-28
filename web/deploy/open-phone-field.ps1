# Browser-only field testing on a USB-authorized Android device.
# Leaves the LAN server and its firewall rules alone.
param([string]$Serial='', [ValidateRange(1024,65535)][int]$Port=8180)
$ErrorActionPreference='Stop'
$web=(Resolve-Path "$PSScriptRoot/..").Path
$adb=Join-Path $env:LOCALAPPDATA 'Android/Sdk/platform-tools/adb.exe'
if(!(Test-Path $adb)){$adb=(Get-Command adb).Source}
$devices=@(& $adb devices | ForEach-Object {if($_ -match '^([^\s]+)\s+device$'){$Matches[1]}})
if(!$Serial -and $devices.Count -eq 1){$Serial=$devices[0]}
if(!$Serial -or $devices -notcontains $Serial){throw 'Connect and unlock exactly one phone and allow USB debugging, or specify -Serial.'}
$forwardings= & $adb -s $Serial reverse --list
if($forwardings -match "tcp:$Port\s"){throw 'This phone port is already forwarded. Select a different port.'}
Push-Location $web
try {
    if(!(Test-Path .env) -or !(Select-String -Path .env -Pattern '^APP_ENV=local\s*$' -Quiet)){
        throw 'Use only a local Laravel configuration.'
    }
    $previousUrl=$env:APP_URL
    $env:APP_URL="http://127.0.0.1:$Port"
    $php=(Get-Command php).Source
    $router=(Resolve-Path vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php).Path
    $server=Start-Process $php -ArgumentList '-S',"127.0.0.1:$Port",$router -WorkingDirectory (Join-Path $web 'public') -WindowStyle Hidden -PassThru
    try{
        Start-Sleep -Seconds 1
        if($server.HasExited){throw 'Loopback port unavailable. Choose another -Port.'}
        $check=Invoke-WebRequest "$env:APP_URL/" -UseBasicParsing -TimeoutSec 7
        if($check.StatusCode -ne 200){throw 'Check the local Laravel configuration.'}
        & $adb -s $Serial reverse "tcp:$Port" "tcp:$Port"
        if($LASTEXITCODE){throw 'Could not forward this device port.'}
        try{
            $url="$env:APP_URL/workspace?view=field"
            Write-Host "Open $url on the phone and sign in with your local test account."
            & $adb -s $Serial shell am start -a android.intent.action.VIEW -d $url | Out-Null
            Read-Host 'Keep USB connected. After uploading all queued reports and signing out, press Enter to stop' | Out-Null
        }finally{
            & $adb -s $Serial reverse --remove "tcp:$Port" | Out-Null
        }
    }finally{
        if(!$server.HasExited){$server.Kill()}
    }
}finally{
    $env:APP_URL=$previousUrl
    Pop-Location
}
