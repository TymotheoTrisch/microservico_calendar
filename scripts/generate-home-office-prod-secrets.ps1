param(
    [string]$ConsumerId = 'home_office',
    [string]$AccessTokenId = 'home-office-access-current',
    [string]$SigningSecretId = 'home-office-signing-current'
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

function New-Base64UrlSecret {
    param(
        [int]$ByteLength
    )

    $buffer = [byte[]]::new($ByteLength)
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()

    try {
        $rng.GetBytes($buffer)
    }
    finally {
        $rng.Dispose()
    }

    return [Convert]::ToBase64String($buffer).TrimEnd('=').Replace('+', '-').Replace('/', '_')
}

$accessToken = New-Base64UrlSecret -ByteLength 48
$signingSecret = New-Base64UrlSecret -ByteLength 64

$consumerConfig = [ordered]@{
    $ConsumerId = [ordered]@{
        consumer_id = $ConsumerId
        source_system = $ConsumerId
        enabled = $true
        scopes = @('events.read', 'events.write')
        capabilities = [ordered]@{
            organization_override = $true
        }
        allowed_ips = @()
        allowed_cidrs = @()
        access_tokens = @(
            [ordered]@{
                id = $AccessTokenId
                value = $accessToken
                enabled = $true
            }
        )
        signing_secrets = @(
            [ordered]@{
                id = $SigningSecretId
                value = $signingSecret
                enabled = $true
            }
        )
    }
}

$consumerJson = $consumerConfig | ConvertTo-Json -Depth 10 -Compress

Write-Output "HOME_OFFICE_ACCESS_TOKEN=$accessToken"
Write-Output "HOME_OFFICE_SIGNING_SECRET=$signingSecret"
Write-Output "INTERNAL_AUTH_CONSUMERS_JSON=$consumerJson"
