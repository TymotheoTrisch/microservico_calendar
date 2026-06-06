<?php

namespace App\Infrastructure\Security;

use App\Application\Auth\DTOs\EntraUserClaims;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;

class AppEntraUserTokenValidator
{
    /**
     * @param  array<int, string>  $allowedAudiences
     */
    public function __construct(
        private readonly bool $enabled,
        private readonly string $tenantId,
        private readonly array $allowedAudiences,
        private readonly int $jwksCacheSeconds = 3600,
    ) {}

    public function validate(string $jwt): EntraUserClaims
    {
        if (! $this->enabled) {
            throw new EntraJwtValidationException('app_user_login_disabled', 'APP_AUTH_USER_LOGIN_DISABLED', 'Operational user login is disabled.');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $this->splitJwt($jwt);
        $header = $this->decodeJsonSegment($encodedHeader, 'header');
        $payload = $this->decodeJsonSegment($encodedPayload, 'payload');

        if (($header['alg'] ?? null) !== 'RS256') {
            throw new EntraJwtValidationException('app_user_jwt_invalid_signature', 'APP_AUTH_USER_ASSERTION_INVALID', 'The user assertion signature is invalid.');
        }

        $kid = is_string($header['kid'] ?? null) ? trim($header['kid']) : '';
        if ($kid === '') {
            throw new EntraJwtValidationException('app_user_jwt_invalid_signature', 'APP_AUTH_USER_ASSERTION_INVALID', 'The user assertion signature is invalid.');
        }

        $publicKey = $this->jwkToPublicKeyPem($this->findSigningKey($kid));
        $verified = openssl_verify(
            $encodedHeader.'.'.$encodedPayload,
            $this->base64UrlDecode($encodedSignature),
            $publicKey,
            OPENSSL_ALGO_SHA256,
        );

        if ($verified !== 1) {
            throw new EntraJwtValidationException('app_user_jwt_invalid_signature', 'APP_AUTH_USER_ASSERTION_INVALID', 'The user assertion signature is invalid.');
        }

        $this->validateClaims($payload);

        $objectId = $this->claimString($payload, 'oid') ?? '';
        $tenantId = $this->claimString($payload, 'tid') ?? '';
        $email = $this->claimString($payload, 'preferred_username') ?: $this->claimString($payload, 'email') ?: $this->claimString($payload, 'upn') ?: '';
        $name = $this->claimString($payload, 'name') ?: $email;

        if ($objectId === '' || $tenantId === '' || $email === '') {
            throw new EntraJwtValidationException('app_user_jwt_missing_claims', 'APP_AUTH_USER_ASSERTION_INVALID', 'The user assertion is missing required claims.');
        }

        return new EntraUserClaims($objectId, $tenantId, mb_strtolower($email), $name, $payload);
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function splitJwt(string $jwt): array
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3 || in_array('', $parts, true)) {
            throw new EntraJwtValidationException('app_user_jwt_malformed', 'APP_AUTH_USER_ASSERTION_INVALID', 'The user assertion is malformed.');
        }

        return [$parts[0], $parts[1], $parts[2]];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonSegment(string $segment, string $name): array
    {
        $decoded = json_decode($this->base64UrlDecode($segment), true);

        if (! is_array($decoded)) {
            throw new EntraJwtValidationException('app_user_jwt_malformed', 'APP_AUTH_USER_ASSERTION_INVALID', 'The user assertion is malformed.', ['segment' => $name]);
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validateClaims(array $payload): void
    {
        $tenantId = trim($this->tenantId);
        $allowedAudiences = $this->allowedAudienceVariants();

        if ($tenantId === '' || $allowedAudiences === []) {
            throw new EntraJwtValidationException('app_user_jwt_configuration_invalid', 'APP_AUTH_USER_ASSERTION_INVALID', 'Operational user JWT configuration is invalid.');
        }

        $now = time();

        if (! $this->issuerMatches($payload['iss'] ?? null, $tenantId)) {
            throw new EntraJwtValidationException('app_user_jwt_invalid_issuer', 'APP_AUTH_USER_ASSERTION_INVALID', 'The user assertion issuer is invalid.');
        }

        if (! $this->audienceMatches($payload['aud'] ?? null, $allowedAudiences)) {
            throw new EntraJwtValidationException('app_user_jwt_invalid_audience', 'APP_AUTH_USER_AUDIENCE_INVALID', 'The user assertion audience is invalid.');
        }

        if (! is_string($payload['tid'] ?? null) || trim($payload['tid']) !== $tenantId) {
            throw new EntraJwtValidationException('app_user_jwt_invalid_tenant', 'APP_AUTH_USER_TENANT_INVALID', 'The user assertion tenant is invalid.');
        }

        if (! is_numeric($payload['exp'] ?? null) || (int) $payload['exp'] <= $now) {
            throw new EntraJwtValidationException('app_user_jwt_expired', 'APP_AUTH_USER_ASSERTION_EXPIRED', 'The user assertion is expired.');
        }

        if (is_numeric($payload['nbf'] ?? null) && (int) $payload['nbf'] > $now) {
            throw new EntraJwtValidationException('app_user_jwt_not_yet_valid', 'APP_AUTH_USER_ASSERTION_INVALID', 'The user assertion is not valid yet.');
        }
    }

    /**
     * @param  array<int, string>  $allowedAudiences
     */
    private function audienceMatches(mixed $audience, array $allowedAudiences): bool
    {
        return is_string($audience)
            ? in_array($audience, $allowedAudiences, true)
            : is_array($audience) && array_intersect($allowedAudiences, $audience) !== [];
    }

    private function issuerMatches(mixed $issuer, string $tenantId): bool
    {
        if (! is_string($issuer)) {
            return false;
        }

        $expectedIssuers = [
            sprintf('https://login.microsoftonline.com/%s/v2.0', $tenantId),
            sprintf('https://sts.windows.net/%s/', $tenantId),
        ];

        return in_array(rtrim($issuer, '/'), array_map(static fn (string $value): string => rtrim($value, '/'), $expectedIssuers), true);
    }

    /**
     * @return array<int, string>
     */
    private function allowedAudienceVariants(): array
    {
        $variants = [];

        foreach ($this->allowedAudiences as $audience) {
            $audience = trim($audience);
            if ($audience === '') {
                continue;
            }

            $variants[] = $audience;
            if (str_starts_with($audience, 'api://')) {
                $variants[] = substr($audience, 6);
            }
        }

        return array_values(array_unique($variants));
    }

    /**
     * @return array<string, mixed>
     */
    private function findSigningKey(string $kid): array
    {
        foreach (($this->jwks()['keys'] ?? []) as $key) {
            if (is_array($key) && ($key['kid'] ?? null) === $kid) {
                return $key;
            }
        }

        throw new EntraJwtValidationException('app_user_jwt_invalid_signature', 'APP_AUTH_USER_ASSERTION_INVALID', 'The user assertion signature is invalid.');
    }

    /**
     * @return array<string, mixed>
     */
    private function jwks(): array
    {
        $tenantId = trim($this->tenantId);

        return Cache::remember(
            'app_entra_user_jwks_'.$tenantId,
            max(60, $this->jwksCacheSeconds),
            static function () use ($tenantId): array {
                try {
                    $response = Http::timeout(5)->acceptJson()->get(sprintf('https://login.microsoftonline.com/%s/discovery/v2.0/keys', $tenantId));
                } catch (ConnectionException $exception) {
                    throw new EntraJwtValidationException(
                        'app_user_jwks_unavailable',
                        'APP_AUTH_ENTRA_UNAVAILABLE',
                        'Operational user identity provider is unavailable.',
                    );
                }

                if (! $response->successful()) {
                    throw new EntraJwtValidationException('app_user_jwks_unavailable', 'APP_AUTH_ENTRA_UNAVAILABLE', 'Operational user identity provider is unavailable.');
                }

                $json = $response->json();

                if (! is_array($json) || ! is_array($json['keys'] ?? null)) {
                    throw new EntraJwtValidationException('app_user_jwks_invalid', 'APP_AUTH_ENTRA_UNAVAILABLE', 'Operational user identity provider returned an invalid signing keys response.');
                }

                return $json;
            },
        );
    }

    /**
     * @param  array<string, mixed>  $jwk
     */
    private function jwkToPublicKeyPem(array $jwk): string
    {
        $modulus = $this->base64UrlDecode((string) ($jwk['n'] ?? ''));
        $exponent = $this->base64UrlDecode((string) ($jwk['e'] ?? ''));

        if ($modulus === '' || $exponent === '') {
            throw new EntraJwtValidationException('app_user_jwt_invalid_signature', 'APP_AUTH_USER_ASSERTION_INVALID', 'The user assertion signature is invalid.');
        }

        $rsaPublicKey = $this->derSequence($this->derInteger($modulus).$this->derInteger($exponent));
        $algorithmIdentifier = $this->derSequence($this->derObjectIdentifier('1.2.840.113549.1.1.1').$this->derNull());
        $subjectPublicKeyInfo = $this->derSequence($algorithmIdentifier.$this->derBitString($rsaPublicKey));

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function claimString(array $payload, string $key): ?string
    {
        return is_string($payload[$key] ?? null) && trim($payload[$key]) !== '' ? trim($payload[$key]) : null;
    }

    private function base64UrlDecode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);

        if ($decoded === false) {
            throw new EntraJwtValidationException('app_user_jwt_malformed', 'APP_AUTH_USER_ASSERTION_INVALID', 'The user assertion is malformed.');
        }

        return $decoded;
    }

    private function derSequence(string $value): string
    {
        return "\x30".$this->derLength(strlen($value)).$value;
    }

    private function derInteger(string $value): string
    {
        $value = ltrim($value, "\x00") ?: "\x00";
        $normalized = ((ord($value[0]) & 0x80) === 0x80) ? "\x00".$value : $value;

        return "\x02".$this->derLength(strlen($normalized)).$normalized;
    }

    private function derObjectIdentifier(string $oid): string
    {
        $parts = array_map('intval', explode('.', $oid));
        $encoded = chr((40 * $parts[0]) + $parts[1]);

        foreach (array_slice($parts, 2) as $part) {
            $stack = [chr($part & 0x7F)];
            for ($part >>= 7; $part > 0; $part >>= 7) {
                array_unshift($stack, chr(($part & 0x7F) | 0x80));
            }
            $encoded .= implode('', $stack);
        }

        return "\x06".$this->derLength(strlen($encoded)).$encoded;
    }

    private function derNull(): string
    {
        return "\x05\x00";
    }

    private function derBitString(string $value): string
    {
        return "\x03".$this->derLength(strlen($value) + 1)."\x00".$value;
    }

    private function derLength(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }

        $bytes = '';
        while ($length > 0) {
            $bytes = chr($length & 0xFF).$bytes;
            $length >>= 8;
        }

        return chr(0x80 | strlen($bytes)).$bytes;
    }
}
