<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminReconciliationQuery;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AcknowledgeAdminReconciliationAlertController extends Controller
{
    public function __construct(private readonly AdminReconciliationQuery $query)
    {
    }

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $alert = $this->query->acknowledgeAlert($id);

        if ($alert === null) {
            return AdminApiResponse::error($request, 'admin.reconciliation_alert_not_found', 'O alerta solicitado nao foi encontrado.', 404);
        }

        return AdminApiResponse::data($request, $alert);
    }
}
