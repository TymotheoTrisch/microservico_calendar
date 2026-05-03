<?php

namespace App\Infrastructure\Security;

use App\Application\DTOs\EntraJwtClaims;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class MicrosoftEntraJwtValidator
{
    public function __construct(
        private readonly string $tenantId,
        private readonly string $expectedAudience,
        private readonly int $jwksCacheSeconds = 3600,
    ) {
    }

    public function validate(string $jwt): EntraJwtClaims
    {
        [$encodedHeader, $encodedPayload, $encodedSignature] = $this->splitJwt($jwt);

        $header = $this->decodeJsonSegment($encodedHeader, 'header');
        $payload = $this->decodeJsonSegment($encodedPayload, 'payload');

        if (($header['alg'] ?? null) !== 'RS256') {
            throw new EntraJwtValidationException(
                failureType: 'jwt_invalid_signature',
                errorCode: 'ENTRA_JWT_INVALID_SIGNATURE',
                message: 'The bearer token signature is invalid.',
                metadata: ['reason' => 'unsupported_alg'],
            );
        }

        $kid = is_string($header['kid'] ?? null) ? $header['kid'] : '';

        if ($kid === '') {
            throw new EntraJwtValidationException(
                failureType: 'jwt_invalid_signature',
                errorCode: 'ENTRA_JWT_INVALID_SIGNATURE',
                message: 'The bearer token signature is invalid.',
                metadata: ['reason' => 'missing_kid'],
            );
        }

        $jwk = $this->findSigningKey($kid);
        $publicKey = $this->jwkToPublicKeyPem($jwk);
        $signedContent = $encodedHeader.'.'.$encodedPayload;
        $signature = $this->base64UrlDecode($encodedSignature);
        $verified = openssl_verify($signedContent, $signature, $publicKey, OPENSSL_ALGO_SHA256);

        if ($verified !== 1) {
            throw new EntraJwtValidationException(
                failureType: 'jwt_invalid_signature',
                errorCode: 'ENTRA_JWT_INVALID_SIGNATURE',
                message: 'The bearer token signature is invalid.',
            );
        }

        $this->validateClaims($payload);

        $appid = is_string($payload['appid'] ?? null) ? trim($payload['appid']) : null;
        $azp = is_string($payload['azp'] ?? null) ? trim($payload['azp']) : null;

        return new EntraJwtClaims(
            tenantId: (string) $payload['tid'],
            appId: $appid !== '' ? $appid : null,
            authorizedParty: $azp !== '' ? $azp : null,
            roles: $this->normalizeStringList((array) ($payload['roles'] ?? [])),
            scopes: $this->normalizeStringList(explode(' ', is_string($payload['scp'] ?? null) ? $payload['scp'] : '')),
            rawClaims: $payload,
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function splitJwt(string $jwt): array
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3 || in_array('', $parts, true)) {
            throw new EntraJwtValidationException(
                failureType: 'jwt_malformed',
                errorCode: 'ENTRA_JWT_MALFORMED',
                message: 'The bearer token is malformed.',
            );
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
            throw new EntraJwtValidationException(
                failureType: 'jwt_malformed',
                errorCode: 'ENTRA_JWT_MALFORMED',
                message: 'The bearer token is malformed.',
                metadata: ['segment' => $name],
            );
        }

        return $decoded;
    }

    private function validateClaims(array $payload): void
    {
        $now = time();
        $tenantId = trim($this->tenantId);
        $expectedIssuer = sprintf('https://login.microsoftonline.com/%s/v2.0', $tenantId);

        if (! is_string($payload['iss'] ?? null) || rtrim($payload['iss'], '/') !== rtrim($expectedIssuer, '/')) {
            throw new EntraJwtValidationException(
                failureType: 'jwt_invalid_issuer',
                errorCode: 'ENTRA_JWT_INVALID_ISSUER',
                message: 'The bearer token issuer is invalid.',
            );
        }

        if (! $this->audienceMatches($payload['aud'] ?? null)) {
            throw new EntraJwtValidationException(
                failureType: 'jwt_invalid_audience',
                errorCode: 'ENTRA_JWT_INVALID_AUDIENCE',
                message: 'The bearer token audience is invalid.',
            );
        }

        if (! is_string($payload['tid'] ?? null) || trim($payload['tid']) !== $tenantId) {
            throw new EntraJwtValidationException(
                failureType: 'jwt_invalid_tenant',
                errorCode: 'ENTRA_JWT_INVALID_TENANT',
                message: 'The bearer token tenant is invalid.',
            );
        }

        if (! is_numeric($payload['exp'] ?? null) || (int) $payload['exp'] <= $now) {
            throw new EntraJwtValidationException(
                failureType: 'jwt_expired',
                errorCode: 'ENTRA_JWT_EXPIRED',
                message: 'The bearer token is expired.',
            );
        }

        if (is_numeric($payload['nbf'] ?? null) && (int) $payload['nbf'] > $now) {
            throw new EntraJwtValidationException(
                failureType: 'jwt_not_yet_valid',
                errorCode: 'ENTRA_JWT_NOT_YET_VALID',
                message: 'The bearer token is not valid yet.',
            );
        }
    }

    private function audienceMatches(mixed $audience): bool
    {
        if (is_string($audience)) {
            return $audience === $this->expectedAudience;
        }

        if (! is_array($audience)) {
            return false;
        }

        return in_array($this->expectedAudience, $audience, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function findSigningKey(string $kid): array
    {
        $keys = $this->jwks()['keys'] ?? [];

        foreach ($keys as $key) {
            if (is_array($key) && ($key['kid'] ?? null) === $kid) {
                return $key;
            }
        }

        throw new EntraJwtValidationException(
            failureType: 'jwt_invalid_signature',
            errorCode: 'ENTRA_JWT_INVALID_SIGNATURE',
            message: 'The bearer token signature is invalid.',
            metadata: ['reason' => 'kid_not_found'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function jwks(): array
    {
        $tenantId = trim($this->tenantId);

        if ($tenantId === '' || trim($this->expectedAudience) === '') {
            throw new EntraJwtValidationException(
                failureType: 'jwt_configuration_invalid',
                errorCode: 'ENTRA_JWT_CONFIGURATION_INVALID',
                message: 'The JWT authentication configuration is invalid.',
            );
        }

        return Cache::remember(
            'entra_jwks_'.$tenantId,
            max(60, $this->jwksCacheSeconds),
            static function () use ($tenantId): array {
                $response = Http::timeout(5)
                    ->acceptJson()
                    ->get(sprintf('https://login.microsoftonline.com/%s/discovery/v2.0/keys', $tenantId));

                if (! $response->successful()) {
                    throw new EntraJwtValidationException(
                        failureType: 'jwt_jwks_unavailable',
                        errorCode: 'ENTRA_JWKS_UNAVAILABLE',
                        message: 'The JWT signing keys are unavailable.',
                        metadata: ['status' => $response->status()],
                    );
                }

                $json = $response->json();

                if (! is_array($json) || ! is_array($json['keys'] ?? null)) {
                    throw new EntraJwtValidationException(
                        failureType: 'jwt_jwks_invalid',
                        errorCode: 'ENTRA_JWKS_INVALID',
                        message: 'The JWT signing keys response is invalid.',
                    );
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
            throw new EntraJwtValidationException(
                failureType: 'jwt_invalid_signature',
                errorCode: 'ENTRA_JWT_INVALID_SIGNATURE',
                message: 'The bearer token signature is invalid.',
                metadata: ['reason' => 'invalid_jwk'],
            );
        }

        $rsaPublicKey = $this->derSequence(
            $this->derInteger($modulus).
            $this->derInteger($exponent),
        );
        $algorithmIdentifier = $this->derSequence(
            $this->derObjectIdentifier('1.2.840.113549.1.1.1').
            $this->derNull(),
        );
        $subjectPublicKeyInfo = $this->derSequence(
            $algorithmIdentifier.
            $this->derBitString($rsaPublicKey),
        );

        return "-----BEGIN PUBLIC KEY-----\n".
            chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n").
            "-----END PUBLIC KEY-----\n";
    }

    private function base64UrlDecode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);

        if ($decoded === false) {
            throw new EntraJwtValidationException(
                failureType: 'jwt_malformed',
                errorCode: 'ENTRA_JWT_MALFORMED',
                message: 'The bearer token is malformed.',
            );
        }

        return $decoded;
    }

    private function derSequence(string $value): string
    {
        return "\x30".$this->derLength(strlen($value)).$value;
    }

    private function derInteger(string $value): string
    {
        $value = ltrim($value, "\x00");

        if ($value === '') {
            $value = "\x00";
        }

        if ((ord($value[0]) & 0x80) === 0x80) {
            $value = "\x00".$value;
        }

        return "\x02".$this->derLength(strlen($value)).$value;
    }

    private function derObjectIdentifier(string $oid): string
    {
        $parts = array_map('intval', explode('.', $oid));
        $first = (40 * $parts[0]) + $parts[1];
        $encoded = chr($first);

        foreach (array_slice($parts, 2) as $part) {
            $stack = [chr($part & 0x7f)];
            $part >>= 7;

            while ($part > 0) {
                array_unshift($stack, chr(($part & 0x7f) | 0x80));
                $part >>= 7;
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
            $bytes = chr($length & 0xff).$bytes;
            $length >>= 8;
        }

        return chr(0x80 | strlen($bytes)).$bytes;
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    private function normalizeStringList(array $values): array
    {
        return array_values(array_filter(array_map(
            static fn (mixed $value): string => is_string($value) ? trim($value) : '',
            $values,
        ), static fn (string $value): bool => $value !== ''));
    }
}
