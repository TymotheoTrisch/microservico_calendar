<?php

namespace App\Support\Http;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

final class AdminSessionCookie
{
    public static function name(): string
    {
        return (string) config('admin.auth.cookie.name', 'calendar_admin_session');
    }

    public static function tokenFrom(Request $request): ?string
    {
        if ((bool) config('admin.auth.allow_authorization_header', false)) {
            $authorization = trim((string) $request->headers->get('Authorization', ''));

            if (str_starts_with($authorization, 'Bearer ')) {
                return trim(substr($authorization, 7));
            }
        }

        $token = $request->cookies->get(self::name());

        return is_string($token) && trim($token) !== '' ? trim($token) : null;
    }

    public static function make(string $token): Cookie
    {
        return cookie(
            name: self::name(),
            value: $token,
            minutes: max(5, (int) config('admin.auth.session_ttl_minutes', config('admin.auth.token_ttl_minutes', 480))),
            path: (string) config('admin.auth.cookie.path', '/api/admin'),
            domain: self::domain(),
            secure: (bool) config('admin.auth.cookie.secure', app()->environment('production')),
            httpOnly: true,
            raw: false,
            sameSite: (string) config('admin.auth.cookie.same_site', 'Lax'),
        );
    }

    public static function forget(): Cookie
    {
        return cookie()->forget(
            name: self::name(),
            path: (string) config('admin.auth.cookie.path', '/api/admin'),
            domain: self::domain(),
        );
    }

    private static function domain(): ?string
    {
        $domain = config('admin.auth.cookie.domain');

        return is_string($domain) && trim($domain) !== '' ? trim($domain) : null;
    }
}
