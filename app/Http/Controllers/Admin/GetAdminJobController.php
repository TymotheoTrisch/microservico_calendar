<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Queries\AdminOperationsQuery;
use App\Http\Controllers\Controller;
use App\Support\Exceptions\SyncJobNotFoundException;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GetAdminJobController extends Controller
{
    public function __construct(private readonly AdminOperationsQuery $operations)
    {
    }

    public function __invoke(Request $request, string $syncJobId): JsonResponse
    {
        try {
            return AdminApiResponse::data($request, $this->operations->jobDetail($syncJobId));
        } catch (SyncJobNotFoundException) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.sync_job_not_found',
                message: 'O job solicitado nao foi encontrado.',
                status: 404,
            );
        }
    }
}
