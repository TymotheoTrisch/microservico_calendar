<?php

namespace App\Http\Middleware;

use App\Application\Admin\DTOs\AdminActor;
use App\Support\Http\AdminApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthorizeAdminPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $actor = $request->attributes->get('admin_actor');

        if (! $actor instanceof AdminActor || ! $actor->hasPermission($permission)) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.permission_denied',
                message: 'Voce nao possui permissao para acessar este recurso administrativo.',
                status: 403,
                details: ['permission' => $permission],
            );
        }

        return $next($request);
    }
}
