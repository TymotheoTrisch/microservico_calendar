[CmdletBinding()]
param(
    [string]$IpAddress = '10.1.2.23'
)

$ErrorActionPreference = 'Stop'

$mkcertDirectory = Join-Path $env:LOCALAPPDATA 'mkcert'
$mkcertPath = Join-Path $mkcertDirectory 'mkcert.exe'
$certificateDirectory = Join-Path $PSScriptRoot '..\frontend\admin\certs'

if (-not (Test-Path -LiteralPath $mkcertPath)) {
    $release = Invoke-RestMethod `
        -Uri 'https://api.github.com/repos/FiloSottile/mkcert/releases/latest' `
        -Headers @{ Accept = 'application/vnd.github+json'; 'User-Agent' = 'calendar-admin-https-setup' }
    $asset = $release.assets |
        Where-Object { $_.name -match 'windows-amd64\.exe$' } |
        Select-Object -First 1

    if (-not $asset) {
        throw 'Nao foi encontrado um executavel mkcert para Windows amd64.'
    }

    New-Item -ItemType Directory -Force -Path $mkcertDirectory | Out-Null
    Invoke-WebRequest -Uri $asset.browser_download_url -OutFile $mkcertPath
}

& $mkcertPath -install
New-Item -ItemType Directory -Force -Path $certificateDirectory | Out-Null
& $mkcertPath `
    -cert-file (Join-Path $certificateDirectory "$IpAddress.pem") `
    -key-file (Join-Path $certificateDirectory "$IpAddress-key.pem") `
    $IpAddress localhost 127.0.0.1 '::1'

Write-Host "Certificado gerado em $certificateDirectory"
Write-Host "Configure no Entra ID: https://$IpAddress`:5173/admin/login"
