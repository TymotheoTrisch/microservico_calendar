<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminAuthTokenService;
use App\Application\Admin\DTOs\AdminActor;
use App\Application\Admin\Exceptions\AdminPanelAccessDeniedException;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use App\Support\Http\AdminSessionCookie;
use App\Infrastructure\Security\EntraJwtValidationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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
            $session = $this->tokens->attemptLogin($validated['email'], $validated['password'], $request);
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

        return $this->sessionResponse($request, $session);
    }

    public function me(Request $request): JsonResponse
    {
        $actor = $request->attributes->get('admin_actor');

        return AdminApiResponse::data($request, [
            'user' => $actor instanceof AdminActor ? $actor->toArray() : null,
            'expires_at' => $request->attributes->get('admin_session_expires_at'),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = AdminSessionCookie::tokenFrom($request);
        $revoked = $token !== null ? $this->tokens->revoke($token, $request) : false;

        return AdminApiResponse::data($request, [
            'revoked' => $revoked,
            'message' => $revoked ? 'Sessao administrativa revogada.' : 'Sessao administrativa ja estava invalida.',
        ])->withCookie(AdminSessionCookie::forget());
    }

    public function changePassword(Request $request): JsonResponse
    {
        $actor = $request->attributes->get('admin_actor');

        if (! $actor instanceof AdminActor) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.auth_required',
                message: 'Autenticacao administrativa e obrigatoria.',
                status: 401,
            );
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'confirmed'],
        ]);

        try {
            $result = $this->tokens->changePassword($actor, $validated['current_password'], $validated['new_password'], $request);
        } catch (ValidationException $exception) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.password_change_invalid',
                message: 'Nao foi possivel alterar a senha administrativa.',
                status: 422,
                details: $exception->errors(),
            );
        }

        return AdminApiResponse::data($request, $result);
    }

    public function refresh(Request $request): JsonResponse
    {
        $token = AdminSessionCookie::tokenFrom($request);

        if ($token === null) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.auth_required',
                message: 'Sessao administrativa ausente.',
                status: 401,
            );
        }

        $session = $this->tokens->refresh($token, $request);

        if ($session === null) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.session_expired',
                message: 'Sua sessao expirou. Faca login novamente.',
                status: 401,
            );
        }

        return $this->sessionResponse($request, $session);
    }

    public function entraLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'access_token' => ['required', 'string'],
        ]);

        try {
            $session = $this->tokens->attemptEntraLogin($validated['access_token'], $request);
        } catch (EntraJwtValidationException $exception) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.entra_token_invalid',
                message: 'Token Microsoft Entra ID invalido para login administrativo.',
                status: 401,
                details: ['reason' => $exception->failureType],
            );
        } catch (AdminPanelAccessDeniedException $exception) {
            return AdminApiResponse::error(
                request: $request,
                code: $exception->errorCode,
                message: $exception->getMessage(),
                status: $exception->status,
            );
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
                code: 'admin.user_not_authorized',
                message: 'Usuario administrativo nao cadastrado ou desabilitado.',
                status: 403,
            );
        }

        return $this->sessionResponse($request, $session);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function sessionResponse(Request $request, array $session): JsonResponse
    {
        $token = (string) ($session['token'] ?? '');

        if (! (bool) config('admin.auth.expose_token_in_response', false)) {
            unset($session['token']);
        }

        $response = AdminApiResponse::data($request, $session);

        return $token !== '' ? $response->withCookie(AdminSessionCookie::make($token)) : $response;
    }
}
