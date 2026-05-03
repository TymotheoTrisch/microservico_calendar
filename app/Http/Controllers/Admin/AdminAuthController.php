<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminAuthTokenService;
use App\Application\Admin\DTOs\AdminActor;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class AdminAuthController extends Controller
{
    public function __construct(private readonly AdminAuthTokenService $tokens)
    {
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        try {
            $session = $this->tokens->attemptLogin($validated['email'], $validated['password']);
        } catch (RuntimeException) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.auth_not_configured',
                message: 'A autenticacao administrativa nao esta configurada corretamente.',
                status: 503,
            );
        }

        if ($session === null) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.invalid_credentials',
                message: 'Credenciais administrativas invalidas.',
                status: 401,
            );
        }

        return AdminApiResponse::data($request, $session);
    }

    public function me(Request $request): JsonResponse
    {
        $actor = $request->attributes->get('admin_actor');

        return AdminApiResponse::data($request, [
            'user' => $actor instanceof AdminActor ? $actor->toArray() : null,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        return AdminApiResponse::data($request, [
            'revoked' => false,
            'message' => 'Sessao local encerrada. Revogacao server-side sera adicionada quando houver storage de sessoes admin.',
        ]);
    }
}
