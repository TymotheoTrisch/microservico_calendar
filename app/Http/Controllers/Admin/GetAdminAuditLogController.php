<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminAuditQuery;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GetAdminAuditLogController extends Controller
{
    public function __construct(private readonly AdminAuditQuery $audit)
    {
    }

    public function __invoke(Request $request, string $auditLogId): JsonResponse
    {
        $log = $this->audit->log($auditLogId);

        if ($log === null) {
            return AdminApiResponse::error($request, 'admin.audit_log_not_found', 'O registro de auditoria nao foi encontrado.', 404);
        }

        return AdminApiResponse::data($request, $log);
    }
}
