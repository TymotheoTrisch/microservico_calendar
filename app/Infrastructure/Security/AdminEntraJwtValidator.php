<?php

namespace App\Infrastructure\Security;

use App\Application\Admin\DTOs\AdminEntraJwtClaims;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class AdminEntraJwtValidator
{
    public function __construct(
        private readonly string $tenantId,
        private readonly string $expectedAudience,
        private readonly int $jwksCacheSeconds = 3600,
    ) {
    }

    public function validate(string $jwt): AdminEntraJwtClaims
    {
        [$encodedHeader, $encodedPayload, $encodedSignature] = $this->splitJwt($jwt);
        $header = $this->decodeJsonSegment($encodedHeader, 'header');
        $payload = $this->decodeJsonSegment($encodedPayload, 'payload');

        if (($header['alg'] ?? null) !== 'RS256') {
            throw new EntraJwtValidationException('admin_jwt_invalid_signature', 'ADMIN_ENTRA_JWT_INVALID_SIGNATURE', 'The admin bearer token signature is invalid.');
        }

        $kid = is_string($header['kid'] ?? null) ? trim($header['kid']) : '';

        if ($kid === '') {
            throw new EntraJwtValidationException('admin_jwt_invalid_signature', 'ADMIN_ENTRA_JWT_INVALID_SIGNATURE', 'The admin bearer token signature is invalid.');
        }

        $publicKey = $this->jwkToPublicKeyPem($this->findSigningKey($kid));
        $verified = openssl_verify(
            $encodedHeader.'.'.$encodedPayload,
            $this->base64UrlDecode($encodedSignature),
            $publicKey,
            OPENSSL_ALGO_SHA256,
        );

        if ($verified !== 1) {
            throw new EntraJwtValidationException('admin_jwt_invalid_signature', 'ADMIN_ENTRA_JWT_INVALID_SIGNATURE', 'The admin bearer token signature is invalid.');
        }

        $this->validateClaims($payload);

        $objectId = is_string($payload['oid'] ?? null) ? trim($payload['oid']) : '';
        $tenantId = is_string($payload['tid'] ?? null) ? trim($payload['tid']) : '';
        $email = $this->claimString($payload, 'preferred_username') ?: $this->claimString($payload, 'email') ?: $this->claimString($payload, 'upn');
        $name = $this->claimString($payload, 'name') ?: $email;

        if ($objectId === '' || $tenantId === '' || $email === '') {
            throw new EntraJwtValidationException('admin_jwt_missing_claims', 'ADMIN_ENTRA_JWT_MISSING_CLAIMS', 'The admin bearer token is missing required user claims.');
        }

        return new AdminEntraJwtClaims($objectId, $tenantId, mb_strtolower($email), $name, $payload);
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function splitJwt(string $jwt): array
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3 || in_array('', $parts, true)) {
            throw new EntraJwtValidationException('admin_jwt_malformed', 'ADMIN_ENTRA_JWT_MALFORMED', 'The admin bearer token is malformed.');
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
            throw new EntraJwtValidationException('admin_jwt_malformed', 'ADMIN_ENTRA_JWT_MALFORMED', 'The admin bearer token is malformed.', ['segment' => $name]);
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validateClaims(array $payload): void
    {
        $tenantId = trim($this->tenantId);
        $expectedAudience = trim($this->expectedAudience);

        if ($tenantId === '' || $expectedAudience === '') {
            throw new EntraJwtValidationException('admin_jwt_configuration_invalid', 'ADMIN_ENTRA_JWT_CONFIGURATION_INVALID', 'The admin JWT configuration is invalid.');
        }

        $now = time();

        if (! $this->issuerMatches($payload['iss'] ?? null, $tenantId)) {
            throw new EntraJwtValidationException('admin_jwt_invalid_issuer', 'ADMIN_ENTRA_JWT_INVALID_ISSUER', 'The admin bearer token issuer is invalid.');
        }

        if (! $this->audienceMatches($payload['aud'] ?? null, $expectedAudience)) {
            throw new EntraJwtValidationException('admin_jwt_invalid_audience', 'ADMIN_ENTRA_JWT_INVALID_AUDIENCE', 'The admin bearer token audience is invalid.');
        }

        if (! is_string($payload['tid'] ?? null) || trim($payload['tid']) !== $tenantId) {
            throw new EntraJwtValidationException('admin_jwt_invalid_tenant', 'ADMIN_ENTRA_JWT_INVALID_TENANT', 'The admin bearer token tenant is invalid.');
        }

        if (! is_numeric($payload['exp'] ?? null) || (int) $payload['exp'] <= $now) {
            throw new EntraJwtValidationException('admin_jwt_expired', 'ADMIN_ENTRA_JWT_EXPIRED', 'The admin bearer token is expired.');
        }

        if (is_numeric($payload['nbf'] ?? null) && (int) $payload['nbf'] > $now) {
            throw new EntraJwtValidationException('admin_jwt_not_yet_valid', 'ADMIN_ENTRA_JWT_NOT_YET_VALID', 'The admin bearer token is not valid yet.');
        }
    }

    private function audienceMatches(mixed $audience, string $expectedAudience): bool
    {
        $expectedAudiences = $this->expectedAudienceVariants($expectedAudience);

        return is_string($audience)
            ? in_array($audience, $expectedAudiences, true)
            : is_array($audience) && array_intersect($expectedAudiences, $audience) !== [];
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
    private function expectedAudienceVariants(string $expectedAudience): array
    {
        $variants = [$expectedAudience];

        if (str_starts_with($expectedAudience, 'api://')) {
            $variants[] = substr($expectedAudience, 6);
        }

        return array_values(array_unique(array_filter($variants)));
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

        throw new EntraJwtValidationException('admin_jwt_invalid_signature', 'ADMIN_ENTRA_JWT_INVALID_SIGNATURE', 'The admin bearer token signature is invalid.');
    }

    /**
     * @return array<string, mixed>
     */
    private function jwks(): array
    {
        $tenantId = trim($this->tenantId);

        return Cache::remember(
            'admin_entra_jwks_'.$tenantId,
            max(60, $this->jwksCacheSeconds),
            static function () use ($tenantId): array {
                $response = Http::timeout(5)->acceptJson()->get(sprintf('https://login.microsoftonline.com/%s/discovery/v2.0/keys', $tenantId));

                if (! $response->successful()) {
                    throw new EntraJwtValidationException('admin_jwt_jwks_unavailable', 'ADMIN_ENTRA_JWKS_UNAVAILABLE', 'The admin JWT signing keys are unavailable.');
                }

                $json = $response->json();

                if (! is_array($json) || ! is_array($json['keys'] ?? null)) {
                    throw new EntraJwtValidationException('admin_jwt_jwks_invalid', 'ADMIN_ENTRA_JWKS_INVALID', 'The admin JWT signing keys response is invalid.');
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
            throw new EntraJwtValidationException('admin_jwt_invalid_signature', 'ADMIN_ENTRA_JWT_INVALID_SIGNATURE', 'The admin bearer token signature is invalid.');
        }

        $rsaPublicKey = $this->derSequence($this->derInteger($modulus).$this->derInteger($exponent));
        $algorithmIdentifier = $this->derSequence($this->derObjectIdentifier('1.2.840.113549.1.1.1').$this->derNull());
        $subjectPublicKeyInfo = $this->derSequence($algorithmIdentifier.$this->derBitString($rsaPublicKey));

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private function claimString(array $payload, string $key): ?string
    {
        return is_string($payload[$key] ?? null) && trim($payload[$key]) !== '' ? trim($payload[$key]) : null;
    }

    private function base64UrlDecode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);

        if ($decoded === false) {
            throw new EntraJwtValidationException('admin_jwt_malformed', 'ADMIN_ENTRA_JWT_MALFORMED', 'The admin bearer token is malformed.');
        }

        return $decoded;
    }

    private function derSequence(string $value): string { return "\x30".$this->derLength(strlen($value)).$value; }
    private function derInteger(string $value): string
    {
        $value = ltrim($value, "\x00") ?: "\x00";
        return "\x02".$this->derLength(strlen((ord($value[0]) & 0x80) === 0x80 ? "\x00".$value : $value)).(((ord($value[0]) & 0x80) === 0x80) ? "\x00".$value : $value);
    }
    private function derObjectIdentifier(string $oid): string
    {
        $parts = array_map('intval', explode('.', $oid));
        $encoded = chr((40 * $parts[0]) + $parts[1]);
        foreach (array_slice($parts, 2) as $part) {
            $stack = [chr($part & 0x7f)];
            for ($part >>= 7; $part > 0; $part >>= 7) {
                array_unshift($stack, chr(($part & 0x7f) | 0x80));
            }
            $encoded .= implode('', $stack);
        }
        return "\x06".$this->derLength(strlen($encoded)).$encoded;
    }
    private function derNull(): string { return "\x05\x00"; }
    private function derBitString(string $value): string { return "\x03".$this->derLength(strlen($value) + 1)."\x00".$value; }
    private function derLength(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }
        $bytes = '';
        while ($length > 0) {
            $bytes = chr($length & 0xff).$bytes;
            $length >>= 8;
        }
        return chr(0x80 | strlen($bytes)).$bytes;
    }
}
