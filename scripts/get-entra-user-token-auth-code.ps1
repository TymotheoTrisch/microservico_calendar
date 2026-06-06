param(
    [Parameter(Mandatory = $true)]
    [string] $TenantId,

    [Parameter(Mandatory = $true)]
    [string] $ClientId,

    [Parameter(Mandatory = $true)]
    [string] $Scope,

    [string] $EntraClientSecret,

    [string] $EntraClientSecretEnvKey = "MICROSOFT_GRAPH_CLIENT_SECRET",

    [string] $DotEnvPath = ".env",

    [int] $Port = 8400,

    [string] $ApiBaseUrl = "http://localhost:48080/api",

    [ValidateSet("id_token", "access_token")]
    [string] $AssertionTokenType = "id_token",

    [switch] $ExchangeForOperationalToken,

    [ValidateSet("home_office", "calendar_global")]
    [string] $SourceSystem = "calendar_global",

    [string] $CredentialId,

    [string] $LocalClientSecret,

    [switch] $CopyAssertionTokenToClipboard,

    [switch] $CopyOperationalTokenToClipboard
)

$ErrorActionPreference = "Stop"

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

function Get-DotEnvValue {
    param(
        [Parameter(Mandatory = $true)][string] $Path,
        [Parameter(Mandatory = $true)][string] $Key
    )

    if (-not (Test-Path -LiteralPath $Path)) {
        return $null
    }

    $escapedKey = [Regex]::Escape($Key)
    $line = Get-Content -LiteralPath $Path | Where-Object { $_ -match "^\s*$escapedKey\s*=" } | Select-Object -First 1
    if ([string]::IsNullOrWhiteSpace($line)) {
        return $null
    }

    $value = $line -replace "^\s*$escapedKey\s*=\s*", ""
    $value = $value.Trim()

    if (($value.StartsWith('"') -and $value.EndsWith('"')) -or ($value.StartsWith("'") -and $value.EndsWith("'"))) {
        $value = $value.Substring(1, $value.Length - 2)
    }

    return $value
}

function ConvertFrom-Base64UrlJson {
    param([Parameter(Mandatory = $true)][string] $Segment)

    $padded = $Segment.Replace("-", "+").Replace("_", "/")
    switch ($padded.Length % 4) {
        2 { $padded += "==" }
        3 { $padded += "=" }
        1 { throw "Invalid base64url segment length." }
    }

    return ([Text.Encoding]::UTF8.GetString([Convert]::FromBase64String($padded)) | ConvertFrom-Json)
}

function Get-JwtPayload {
    param([Parameter(Mandatory = $true)][string] $Token)

    $parts = $Token.Split(".")
    if ($parts.Count -ne 3) {
        throw "Token is not a JWT."
    }

    return ConvertFrom-Base64UrlJson -Segment $parts[1]
}

$redirectUri = "http://localhost:$Port/callback/"
$state = [Guid]::NewGuid().ToString("N")
$authorizeQuery = ConvertTo-FormUrlEncoded -Values @{
    client_id = $ClientId
    response_type = "code"
    redirect_uri = $redirectUri
    response_mode = "query"
    scope = $Scope
    state = $state
    prompt = "select_account"
}
$authorizeUrl = "https://login.microsoftonline.com/$TenantId/oauth2/v2.0/authorize?$authorizeQuery"

$listener = [System.Net.HttpListener]::new()
$listener.Prefixes.Add($redirectUri)

try {
    $listener.Start()
} catch {
    throw "Could not start local listener at $redirectUri. Make sure the redirect URI is registered in Entra and port $Port is free. Original error: $($_.Exception.Message)"
}

Write-Host ""
Write-Host "Opening browser for Microsoft login..."
Write-Host "Redirect URI: $redirectUri"
Write-Host ""
Start-Process $authorizeUrl

$context = $listener.GetContext()
$request = $context.Request
$query = [System.Web.HttpUtility]::ParseQueryString($request.Url.Query)
$code = $query["code"]
$returnedState = $query["state"]
$errorCode = $query["error"]
$errorDescription = $query["error_description"]

$responseHtml = "<html><body><h2>Login recebido.</h2><p>Voce pode fechar esta janela.</p></body></html>"
$buffer = [Text.Encoding]::UTF8.GetBytes($responseHtml)
$context.Response.ContentType = "text/html; charset=utf-8"
$context.Response.ContentLength64 = $buffer.Length
$context.Response.OutputStream.Write($buffer, 0, $buffer.Length)
$context.Response.OutputStream.Close()
$listener.Stop()

if (-not [string]::IsNullOrWhiteSpace($errorCode)) {
    throw "Authorize failed: $errorCode - $errorDescription"
}

if ($returnedState -ne $state) {
    throw "Invalid state returned by Entra."
}

if ([string]::IsNullOrWhiteSpace($code)) {
    throw "No authorization code returned by Entra."
}

$entraSecretPlain = $EntraClientSecret
$entraSecretSource = "-EntraClientSecret"

if ([string]::IsNullOrWhiteSpace($entraSecretPlain)) {
    $entraSecretPlain = Get-DotEnvValue -Path $DotEnvPath -Key $EntraClientSecretEnvKey
    $entraSecretSource = "$DotEnvPath key $EntraClientSecretEnvKey"
}

if ([string]::IsNullOrWhiteSpace($entraSecretPlain)) {
    $entraSecret = Read-Host "Microsoft Entra client_secret for $ClientId" -AsSecureString
    $entraSecretPlain = ConvertFrom-SecureStringToPlainText -Secret $entraSecret
    $entraSecretSource = "prompt"
}

if ([string]::IsNullOrWhiteSpace($entraSecretPlain)) {
    throw "Microsoft Entra client_secret is empty. Pass -EntraClientSecret, set $EntraClientSecretEnvKey in $DotEnvPath, or paste a value at the prompt."
}

Write-Host "Using Microsoft Entra client_secret from $entraSecretSource."

try {
    $tokenBody = ConvertTo-FormUrlEncoded -Values @{
        grant_type = "authorization_code"
        client_id = $ClientId
        client_secret = $entraSecretPlain
        code = $code
        redirect_uri = $redirectUri
        scope = $Scope
    }

    $entraTokenResponse = Invoke-RestMethod `
        -Method Post `
        -Uri "https://login.microsoftonline.com/$TenantId/oauth2/v2.0/token" `
        -ContentType "application/x-www-form-urlencoded" `
        -Body $tokenBody
} finally {
    $entraSecretPlain = $null
}

$assertionToken = if ($AssertionTokenType -eq "id_token") {
    if ([string]::IsNullOrWhiteSpace($entraTokenResponse.id_token)) {
        throw "The token response did not include id_token. Include openid profile email in -Scope or use -AssertionTokenType access_token."
    }
    [string] $entraTokenResponse.id_token
} else {
    [string] $entraTokenResponse.access_token
}

$claims = Get-JwtPayload -Token $assertionToken
Write-Host "User assertion token acquired. Sanitized claims:"
[ordered]@{
    token_type = $AssertionTokenType
    aud = $claims.aud
    tid = $claims.tid
    oid = $claims.oid
    preferred_username = $claims.preferred_username
    email = $claims.email
    upn = $claims.upn
    idtyp = $claims.idtyp
    exp_utc = if ($claims.exp) { ([DateTimeOffset]::FromUnixTimeSeconds([int64] $claims.exp)).UtcDateTime.ToString("o") } else { $null }
} | ConvertTo-Json -Depth 4

if ($CopyAssertionTokenToClipboard) {
    Set-Clipboard -Value $assertionToken
    Write-Host "Assertion token copied to clipboard."
}

if (-not $ExchangeForOperationalToken) {
    exit 0
}

if ([string]::IsNullOrWhiteSpace($CredentialId)) {
    throw "-CredentialId is required with -ExchangeForOperationalToken."
}

$localSecretPlain = $LocalClientSecret

if ([string]::IsNullOrWhiteSpace($localSecretPlain)) {
    $localSecret = Read-Host "Local microservice client_secret for $CredentialId" -AsSecureString
    $localSecretPlain = ConvertFrom-SecureStringToPlainText -Secret $localSecret
}

if ([string]::IsNullOrWhiteSpace($localSecretPlain)) {
    throw "Local microservice client_secret is empty. Pass -LocalClientSecret or paste a value at the prompt."
}

try {
    $body = @{
        grant_type = "trusted_application_user"
        credential_id = $CredentialId
        client_secret = $localSecretPlain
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
        consumer_id = $operationalTokenResponse.data.consumer.consumer_id
        source_system = $operationalTokenResponse.data.consumer.source_system
        user_email = $operationalTokenResponse.data.user.email
        calendar_account_id = $operationalTokenResponse.data.user.calendar_account_id
        operations = $operationalTokenResponse.data.operations
    } | ConvertTo-Json -Depth 5

    if ($CopyOperationalTokenToClipboard) {
        Set-Clipboard -Value ([string] $operationalTokenResponse.data.token)
        Write-Host "Operational token copied to clipboard."
    }
} finally {
    $localSecretPlain = $null
}
