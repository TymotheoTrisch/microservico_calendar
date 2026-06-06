#Requires -Version 7.0

param(
    [string] $ApiBaseUrl = "http://localhost:48080/api",
    [string] $ExpectedEmail = "tymotheo.oliveira@secullum.com.br",
    [ValidateSet("home_office", "calendar_global")]
    [string] $SourceSystem = "calendar_global",
    [switch] $CopyRefreshedTokenToClipboard
)

$ErrorActionPreference = "Stop"
$token = (Get-Clipboard -Raw).Trim()

if ([string]::IsNullOrWhiteSpace($token)) {
    throw "Clipboard does not contain an operational token."
}

$headers = @{
    Authorization = "Bearer $token"
    "X-Source-System" = $SourceSystem
    Accept = "application/json"
}

$me = Invoke-RestMethod -Method Get -Uri "$ApiBaseUrl/auth/me" -Headers $headers
$authMode = [string] $me.data.auth_mode
$subjectType = [string] $me.data.subject_type

if ($authMode -ne "trusted_application_user" -or $subjectType -ne "calendar_account") {
    throw "Token does not represent an authorized trusted_application_user calendar account."
}

$encodedEmail = [Uri]::EscapeDataString($ExpectedEmail)
$null = Invoke-RestMethod -Method Get -Uri "$ApiBaseUrl/events?owner_email=$encodedEmail&per_page=1" -Headers $headers

$stamp = (Get-Date).ToUniversalTime().ToString("yyyyMMdd-HHmmss")
$startsAt = (Get-Date).Date.AddDays(2).AddHours(14)
$endsAt = $startsAt.AddMinutes(15)
$eventId = $null

try {
    $payload = @{
        owner_email = $ExpectedEmail
        event_type = "personal_event"
        title = "[SMOKE AUTH] $stamp"
        starts_at = $startsAt.ToString("yyyy-MM-ddTHH:mm:sszzz")
        ends_at = $endsAt.ToString("yyyy-MM-ddTHH:mm:sszzz")
        timezone = "America/Sao_Paulo"
        is_all_day = $false
        external_reference = "smoke-auth-$stamp"
        idempotency_key = "smoke-auth-$stamp"
    } | ConvertTo-Json

    $created = Invoke-RestMethod -Method Post -Uri "$ApiBaseUrl/events" -Headers $headers -ContentType "application/json" -Body $payload
    $eventId = [string] $created.data.id

    if ([string]::IsNullOrWhiteSpace($eventId)) {
        throw "Smoke POST did not return an event id."
    }
} finally {
    if (-not [string]::IsNullOrWhiteSpace($eventId)) {
        Invoke-RestMethod -Method Delete -Uri "$ApiBaseUrl/events/$eventId" -Headers $headers | Out-Null
    }
}

$refreshHeaders = @{
    Authorization = "Bearer $token"
    "X-Source-System" = $SourceSystem
    Accept = "application/json"
}

$refreshJobs = 1..2 | ForEach-Object {
    Start-Job -ScriptBlock {
        param($Uri, $Headers)

        $response = Invoke-WebRequest `
            -Method Post `
            -Uri $Uri `
            -Headers $Headers `
            -SkipHttpErrorCheck

        [pscustomobject]@{
            StatusCode = [int] $response.StatusCode
            Body = [string] $response.Content
        }
    } -ArgumentList "$ApiBaseUrl/auth/refresh", $refreshHeaders
}

try {
    $refreshResults = $refreshJobs | Wait-Job | Receive-Job
} finally {
    $refreshJobs | Remove-Job -Force
}

$successfulRefreshes = @($refreshResults | Where-Object StatusCode -eq 200)
$rejectedRefreshes = @($refreshResults | Where-Object StatusCode -eq 401)

if ($successfulRefreshes.Count -ne 1 -or $rejectedRefreshes.Count -ne 1) {
    throw "Concurrent refresh did not produce exactly one success and one rejection."
}

$rejectedPayload = $rejectedRefreshes[0].Body | ConvertFrom-Json
if ([string] $rejectedPayload.error_code -ne "APP_SESSION_REVOKED") {
    throw "Concurrent refresh rejection did not return APP_SESSION_REVOKED."
}

$refreshedPayload = $successfulRefreshes[0].Body | ConvertFrom-Json
$refreshedToken = [string] $refreshedPayload.data.token

if ([string]::IsNullOrWhiteSpace($refreshedToken) -or $refreshedToken -eq $token) {
    throw "Refresh did not return a new operational token."
}

$oldTokenResponse = Invoke-WebRequest `
    -Method Get `
    -Uri "$ApiBaseUrl/auth/me" `
    -Headers $headers `
    -SkipHttpErrorCheck

if ([int] $oldTokenResponse.StatusCode -ne 401) {
    throw "Old operational token remained valid after refresh."
}

$newHeaders = @{
    Authorization = "Bearer $refreshedToken"
    "X-Source-System" = $SourceSystem
    Accept = "application/json"
}
$refreshedMe = Invoke-RestMethod -Method Get -Uri "$ApiBaseUrl/auth/me" -Headers $newHeaders

if ([string] $refreshedMe.data.auth_mode -ne "trusted_application_user") {
    throw "Refreshed token is not a trusted_application_user session."
}

if ($CopyRefreshedTokenToClipboard) {
    Set-Clipboard -Value $refreshedToken
}

$token = $null
$refreshedToken = $null

Write-Host "Smoke passed: trusted_application_user GET, POST, DELETE cleanup, concurrent refresh, old-token rejection and refreshed-token validation completed for $ExpectedEmail."
