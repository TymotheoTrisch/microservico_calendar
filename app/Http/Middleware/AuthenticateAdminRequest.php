<?php

namespace App\Http\Middleware;

use App\Application\Admin\Actions\AdminAuthTokenService;
use App\Application\Admin\DTOs\AdminActor;
use App\Support\Http\AdminApiResponse;
use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateAdminRequest
{
    public function __construct(private readonly AdminAuthTokenService $tokens)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $authorization = trim((string) $request->headers->get('Authorization', ''));

        if (! str_starts_with($authorization, 'Bearer ')) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.auth_required',
                message: 'Autenticacao administrativa e obrigatoria.',
                status: 401,
            );
        }

        try {
            $actor = $this->tokens->actorFromToken(trim(substr($authorization, 7)), $request);
        } catch (RuntimeException) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.auth_not_configured',
                message: 'A autenticacao administrativa nao esta configurada corretamente.',
                status: 503,
            );
        }

        if ($actor === null) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.invalid_token',
                message: 'Sessao administrativa invalida ou expirada.',
                status: 401,
            );
        }

        $request->attributes->set('admin_actor', $actor);

        if ($actor instanceof AdminActor && $actor->mustChangePassword && ! $this->isPasswordChangeAllowedRoute($request)) {
            return AdminApiResponse::error(
                request: $request,
                code: 'PASSWORD_CHANGE_REQUIRED',
                message: 'Troca de senha obrigatoria antes de acessar o painel administrativo.',
                status: 403,
                details: ['redirect_to' => '/admin/change-password'],
            );
        }

        return $next($request);
    }

    private function isPasswordChangeAllowedRoute(Request $request): bool
    {
        $method = $request->method();
        $path = trim($request->path(), '/');

        return ($method === 'GET' && $path === 'api/admin/auth/me')
            || ($method === 'POST' && $path === 'api/admin/auth/change-password')
            || ($method === 'POST' && $path === 'api/admin/auth/logout');
    }
}
