<?php

namespace App\Infrastructure\Security;

class SensitiveDataSanitizer
{
    /**
     * @var array<int, string>
     */
    private array $sensitiveKeys = [
        'authorization',
        'token',
        'access_token',
        'refresh_token',
        'signature',
        'secret',
        'client_secret',
        'secret_key',
        'private_key',
        'credential',
        'password',
        'api_key',
    ];

    public function sanitizeMessage(?string $message): ?string
    {
        if ($message === null) {
            return null;
        }

        $sanitized = trim($message);

        if ($sanitized === '') {
            return null;
        }

        $sanitized = preg_replace('/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i', 'Bearer [REDACTED]', $sanitized) ?? $sanitized;
        $sanitized = preg_replace('/(client_secret|password|token|access_token|refresh_token|signature|x-request-signature|secret_key|private_key|credential[a-z_\-]*)\s*[:=]\s*[^,\s;]+/i', '$1=[REDACTED]', $sanitized) ?? $sanitized;

        return mb_substr($sanitized, 0, 1024);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    public function maskArray(?array $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        return $this->sanitizeStructure($payload);
    }

    /**
     * @param  array<int|string, mixed>  $context
     * @return array<int|string, mixed>
     */
    public function sanitizeLogContext(array $context): array
    {
        return $this->sanitizeStructure($context);
    }

    /**
     * @param  array<int|string, mixed>  $payload
     * @return array<int|string, mixed>
     */
    private function sanitizeStructure(array $payload): array
    {
        $masked = [];

        foreach ($payload as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if ($this->isSensitiveKey($normalizedKey)) {
                $masked[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $masked[$key] = $this->sanitizeStructure($value);
                continue;
            }

            if (is_string($value)) {
                $masked[$key] = $this->sanitizeMessage($value) ?? '';
                continue;
            }

            $masked[$key] = $value;
        }

        return $masked;
    }

    private function isSensitiveKey(string $key): bool
    {
        foreach ($this->sensitiveKeys as $sensitiveKey) {
            if ($key === $sensitiveKey || str_contains($key, $sensitiveKey)) {
                return true;
            }
        }

        return false;
    }
}
