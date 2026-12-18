param([switch]$CheckOnly)
$ErrorActionPreference = 'Stop'
$relay = Resolve-Path "$PSScriptRoot/../../storage/phone-trial-18111/review"
$nginx = 'C:/laragon/bin/nginx/nginx-1.28.2/nginx.exe'
$address = '192.168.1.73'
if (-not (([Net.NetworkInformation.NetworkInterface]::GetAllNetworkInterfaces() | ForEach-Object { $_.GetIPProperties().UnicastAddresses | ForEach-Object { $_.Address.ToString() } }) -contains $address)) {
    throw 'The computer address changed. Regenerate the review certificate and rebuild the APK.'
}
Invoke-WebRequest 'http://127.0.0.1:8000/up' -UseBasicParsing -TimeoutSec 5 | Out-Null
Push-Location $relay
try {
    & $nginx -p "$pwd/" -c nginx.conf -t
    if ($LASTEXITCODE) { throw 'Review relay configuration failed validation.' }
    if (-not ([Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners() | Where-Object { $_.Port -eq 18443 -and $_.Address.ToString() -eq $address })) {
        if ($CheckOnly) { throw 'Review relay is stopped.' }
        Start-Process -FilePath $nginx -WorkingDirectory $pwd.Path -ArgumentList '-p ./ -c nginx.conf' -WindowStyle Hidden
        Start-Sleep -Seconds 2
    }
    $python = "$env:USERPROFILE/.cache/codex-runtimes/codex-primary-runtime/dependencies/python/python.exe"
    if (-not (Test-Path $python)) { $python = 'python' }
    & $python -c "import ssl, urllib.request as u; print(u.urlopen('https://${address}:18443/up',context=ssl.create_default_context(cafile='cert.pem'),timeout=6).status)"
    if ($LASTEXITCODE) { throw 'Review HTTPS check failed. Check the certificate and Laravel server.' }
    Write-Output 'Review API available. The phone must use 192.168.1.72 on this Wi-Fi network.'
} finally {
    Pop-Location
}
