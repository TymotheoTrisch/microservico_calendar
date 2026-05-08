<?php

namespace App\Http\Middleware;

use App\Application\Admin\DTOs\AdminActor;
use App\Application\Admin\Actions\AdminSecurityAuditService;
use App\Support\Http\AdminApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthorizeAdminPermission
{
    public function __construct(private readonly AdminSecurityAuditService $audit)
    {
    }

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $actor = $request->attributes->get('admin_actor');

        if (! $actor instanceof AdminActor || ! $actor->hasPermission($permission)) {
            $this->audit->record(
                request: $request,
                operation: 'admin_permission_denied',
                status: 'denied',
                entityType: 'admin_permission',
                entityId: $permission,
                errorCode: 'ADMIN_PERMISSION_DENIED',
                errorMessage: 'Admin permission denied.',
                metadata: ['permission' => $permission],
            );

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
