param(
    [Parameter(Mandatory = $true)]
    [string] $TenantId,

    [Parameter(Mandatory = $true)]
    [string] $ClientId,

    [Parameter(Mandatory = $true)]
    [string] $Scope,

    [switch] $UseClientSecret,

    [string] $ApiBaseUrl = "http://localhost:48080/api",

    [ValidateSet("id_token", "access_token")]
    [string] $AssertionTokenType = "access_token",

    [switch] $ExchangeForOperationalToken,

    [ValidateSet("home_office", "calendar_global")]
    [string] $SourceSystem = "calendar_global",

    [string] $CredentialId,

    [switch] $CopyAssertionTokenToClipboard,

    [switch] $CopyOperationalTokenToClipboard
)

$ErrorActionPreference = "Stop"

function ConvertFrom-Base64UrlJson {
    param([Parameter(Mandatory = $true)][string] $Segment)

    $padded = $Segment.Replace("-", "+").Replace("_", "/")
    switch ($padded.Length % 4) {
        2 { $padded += "==" }
        3 { $padded += "=" }
        1 { throw "Invalid base64url segment length." }
    }

    $json = [Text.Encoding]::UTF8.GetString([Convert]::FromBase64String($padded))
    return $json | ConvertFrom-Json
}

function Get-JwtPayload {
    param([Parameter(Mandatory = $true)][string] $Token)

    $parts = $Token.Split(".")
    if ($parts.Count -ne 3) {
        throw "Token is not a JWT."
    }

    return ConvertFrom-Base64UrlJson -Segment $parts[1]
}

function ConvertTo-FormUrlEncoded {
    param([Parameter(Mandatory = $true)][hashtable] $Values)

    $parts = foreach ($key in $Values.Keys) {
        "{0}={1}" -f [System.Net.WebUtility]::UrlEncode([string] $key), [System.Net.WebUtility]::UrlEncode([string] $Values[$key])
    }

    return ($parts -join "&")
}

function ConvertFrom-SecureStringToPlainText {
    param([Parameter(Mandatory = $true)][securestring] $Secret)

    $bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($Secret)
    try {
        return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
    } finally {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
    }
}

$deviceCodeUrl = "https://login.microsoftonline.com/$TenantId/oauth2/v2.0/devicecode"
$tokenUrl = "https://login.microsoftonline.com/$TenantId/oauth2/v2.0/token"

$deviceCodeResponse = Invoke-RestMethod `
    -Method Post `
    -Uri $deviceCodeUrl `
    -ContentType "application/x-www-form-urlencoded" `
    -Body @{
        client_id = $ClientId
        scope = $Scope
    }

Write-Host ""
Write-Host $deviceCodeResponse.message
Write-Host ""

$entraClientSecret = $null
if ($UseClientSecret) {
    $entraClientSecretSecure = Read-Host "Microsoft Entra client_secret for $ClientId" -AsSecureString
    $entraClientSecret = ConvertFrom-SecureStringToPlainText -Secret $entraClientSecretSecure
}

$deadline = (Get-Date).AddSeconds([int] $deviceCodeResponse.expires_in)
$entraTokenResponse = $null

while ((Get-Date) -lt $deadline) {
    Start-Sleep -Seconds ([int] $deviceCodeResponse.interval)

    try {
        $tokenBody = @{
            grant_type = "urn:ietf:params:oauth:grant-type:device_code"
            client_id = $ClientId
            device_code = $deviceCodeResponse.device_code
        }

        if (-not [string]::IsNullOrWhiteSpace($entraClientSecret)) {
            $tokenBody["client_secret"] = $entraClientSecret
        }

        $tokenBodyEncoded = ConvertTo-FormUrlEncoded -Values $tokenBody

        $entraTokenResponse = Invoke-RestMethod `
            -Method Post `
            -Uri $tokenUrl `
            -ContentType "application/x-www-form-urlencoded" `
            -Body $tokenBodyEncoded
        break
    } catch {
        $responseText = $_.ErrorDetails.Message
        if ([string]::IsNullOrWhiteSpace($responseText)) {
            throw
        }

        $errorPayload = $responseText | ConvertFrom-Json
        if ($errorPayload.error -in @("authorization_pending", "slow_down")) {
            continue
        }

        throw "Entra token request failed: $($errorPayload.error) - $($errorPayload.error_description)"
    }
}

if ($entraTokenResponse -eq $null) {
    throw "Device code expired before login completed."
}

$entraClientSecret = $null

$assertionToken = if ($AssertionTokenType -eq "id_token") {
    if ([string]::IsNullOrWhiteSpace($entraTokenResponse.id_token)) {
        throw "The token response did not include id_token. Include openid profile email in -Scope or use -AssertionTokenType access_token."
    }
    [string] $entraTokenResponse.id_token
} else {
    [string] $entraTokenResponse.access_token
}

$claims = Get-JwtPayload -Token $assertionToken
$sanitizedClaims = [ordered]@{
    token_type = $AssertionTokenType
    aud = $claims.aud
    tid = $claims.tid
    oid = $claims.oid
    preferred_username = $claims.preferred_username
    email = $claims.email
    upn = $claims.upn
    idtyp = $claims.idtyp
    exp_utc = if ($claims.exp) { ([DateTimeOffset]::FromUnixTimeSeconds([int64] $claims.exp)).UtcDateTime.ToString("o") } else { $null }
}

Write-Host "User assertion token acquired. Sanitized claims:"
$sanitizedClaims | ConvertTo-Json -Depth 4

if ($CopyAssertionTokenToClipboard) {
    Set-Clipboard -Value $assertionToken
    Write-Host "Assertion token copied to clipboard."
}

if (-not $ExchangeForOperationalToken) {
    Write-Host "Done. Use -ExchangeForOperationalToken to also call POST /api/auth/token."
    exit 0
}

if ([string]::IsNullOrWhiteSpace($CredentialId)) {
    throw "-CredentialId is required with -ExchangeForOperationalToken."
}

$secret = Read-Host "client_secret for $CredentialId" -AsSecureString
$plainSecret = ConvertFrom-SecureStringToPlainText -Secret $secret

try {
    $body = @{
        grant_type = "trusted_application_user"
        credential_id = $CredentialId
        client_secret = $plainSecret
        source_system = $SourceSystem
        user_assertion = @{
            provider = "microsoft_entra"
            token_type = $AssertionTokenType
            token = $assertionToken
        }
    } | ConvertTo-Json -Depth 6

    $operationalTokenResponse = Invoke-RestMethod `
        -Method Post `
        -Uri "$ApiBaseUrl/auth/token" `
        -ContentType "application/json" `
        -Body $body

    Write-Host "Operational token issued."
    [ordered]@{
        auth_mode = $operationalTokenResponse.data.auth_mode
        token_type = $operationalTokenResponse.data.token_type
        expires_at = $operationalTokenResponse.data.expires_at
        source_system = $operationalTokenResponse.data.consumer.source_system
        consumer_id = $operationalTokenResponse.data.consumer.consumer_id
        user_email = $operationalTokenResponse.data.user.email
        calendar_account_id = $operationalTokenResponse.data.user.calendar_account_id
        operations = $operationalTokenResponse.data.operations
    } | ConvertTo-Json -Depth 5

    if ($CopyOperationalTokenToClipboard) {
        Set-Clipboard -Value ([string] $operationalTokenResponse.data.token)
        Write-Host "Operational token copied to clipboard."
    }
} finally {
    $plainSecret = $null
}
