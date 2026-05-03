param(
    [string]$HomeOfficeConsumerId = 'home_office',
    [string]$CalendarGlobalConsumerId = 'calendar_global'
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

function New-AppKey {
    $buffer = [byte[]]::new(32)
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()

    try {
        $rng.GetBytes($buffer)
    }
    finally {
        $rng.Dispose()
    }

    return 'base64:' + [Convert]::ToBase64String($buffer)
}

$homeOfficeAccessToken = New-Base64UrlSecret -ByteLength 48
$homeOfficeSigningSecret = New-Base64UrlSecret -ByteLength 64
$calendarGlobalAccessToken = New-Base64UrlSecret -ByteLength 48
$calendarGlobalSigningSecret = New-Base64UrlSecret -ByteLength 64

$consumerConfig = [ordered]@{
    $HomeOfficeConsumerId = [ordered]@{
        consumer_id = $HomeOfficeConsumerId
        source_system = $HomeOfficeConsumerId
        enabled = $true
        scopes = @('events.read', 'events.write')
        capabilities = [ordered]@{
            organization_override = $true
        }
        allowed_ips = @()
        allowed_cidrs = @()
        access_tokens = @(
            [ordered]@{
                id = 'home-office-local-access'
                value = $homeOfficeAccessToken
                enabled = $true
            }
        )
        signing_secrets = @(
            [ordered]@{
                id = 'home-office-local-signing'
                value = $homeOfficeSigningSecret
                enabled = $true
            }
        )
    }
    $CalendarGlobalConsumerId = [ordered]@{
        consumer_id = $CalendarGlobalConsumerId
        source_system = $CalendarGlobalConsumerId
        enabled = $true
        scopes = @(
            'events.read',
            'events.write',
            'events.respond',
            'events.cancel',
            'events.forward',
            'sync.read',
            'sync.admin',
            'holidays.reconcile'
        )
        capabilities = [ordered]@{
            organization_override = $true
        }
        allowed_ips = @()
        allowed_cidrs = @()
        access_tokens = @(
            [ordered]@{
                id = 'calendar-global-local-access'
                value = $calendarGlobalAccessToken
                enabled = $true
            }
        )
        signing_secrets = @(
            [ordered]@{
                id = 'calendar-global-local-signing'
                value = $calendarGlobalSigningSecret
                enabled = $true
            }
        )
    }
}

$consumerJson = $consumerConfig | ConvertTo-Json -Depth 10 -Compress

Write-Output "APP_KEY=$(New-AppKey)"
Write-Output "DB_PASSWORD=$(New-Base64UrlSecret -ByteLength 32)"
Write-Output "REDIS_PASSWORD=$(New-Base64UrlSecret -ByteLength 32)"
Write-Output "HOME_OFFICE_ACCESS_TOKEN=$homeOfficeAccessToken"
Write-Output "HOME_OFFICE_SIGNING_SECRET=$homeOfficeSigningSecret"
Write-Output "CALENDAR_GLOBAL_ACCESS_TOKEN=$calendarGlobalAccessToken"
Write-Output "CALENDAR_GLOBAL_SIGNING_SECRET=$calendarGlobalSigningSecret"
Write-Output "INTERNAL_AUTH_CONSUMERS_JSON=$consumerJson"
