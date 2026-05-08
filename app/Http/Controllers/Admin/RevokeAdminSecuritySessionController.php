<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminAuthTokenService;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RevokeAdminSecuritySessionController extends Controller
{
    public function __construct(private readonly AdminAuthTokenService $tokens)
    {
    }

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $revoked = $this->tokens->revokeSessionById($id, $request);

        return AdminApiResponse::data($request, [
            'revoked' => $revoked,
            'message' => $revoked ? 'Sessao administrativa revogada.' : 'Sessao administrativa ja estava invalida.',
        ]);
    }
}
