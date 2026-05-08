<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminReconciliationQuery;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GetAdminReconciliationFindingController extends Controller
{
    public function __construct(private readonly AdminReconciliationQuery $query)
    {
    }

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $finding = $this->query->finding($id);

        if ($finding === null) {
            return AdminApiResponse::error($request, 'admin.reconciliation_finding_not_found', 'O finding solicitado nao foi encontrado.', 404);
        }

        return AdminApiResponse::data($request, $finding);
    }
}
