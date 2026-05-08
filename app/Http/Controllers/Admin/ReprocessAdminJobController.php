<?php

namespace App\Http\Controllers\Admin;

use App\Application\Services\SyncAdministrationService;
use App\Application\Services\AuditTrailService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Exceptions\CalendarAccountNotFoundException;
use App\Support\Exceptions\SyncJobNotFoundException;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReprocessAdminJobController extends Controller
{
    public function __invoke(Request $request, SyncAdministrationService $syncAdministrationService, AuditTrailService $auditTrail, string $syncJobId): JsonResponse
    {
        $job = SyncJobModel::query()->find($syncJobId);

        if (! $job instanceof SyncJobModel) {
            return AdminApiResponse::error($request, 'admin.sync_job_not_found', 'O job solicitado nao foi encontrado.', 404);
        }

        try {
            $accepted = $syncAdministrationService->requestReprocess(
                syncJobId: $syncJobId,
                sourceSystem: (string) ($job->getAttribute('source_system') ?: 'calendar_global'),
            );
        } catch (SyncJobNotFoundException|CalendarAccountNotFoundException|\InvalidArgumentException $exception) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.sync_job_not_reprocessable',
                message: 'O job nao pode ser reprocessado com os dados atuais.',
                status: 422,
                details: ['reason' => $exception->getMessage()],
            );
        }

        $actor = $request->attributes->get('admin_actor');
        $auditTrail->record(
            sourceSystem: 'admin_panel',
            operationType: 'admin_sync_job_reprocess_request',
            entityType: 'sync_job',
            entityId: $syncJobId,
            status: 'pending',
            provider: 'microsoft_graph',
            metadata: [
                'admin_user_id' => is_object($actor) && property_exists($actor, 'id') ? $actor->id : null,
                'admin_email' => is_object($actor) && property_exists($actor, 'email') ? $actor->email : null,
                'new_sync_job_id' => $accepted->syncJobId,
                'job_type' => $accepted->operation,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ],
        );

        return AdminApiResponse::data($request, [
            'sync_job_id' => $accepted->syncJobId,
            'operation' => $accepted->operation,
            'status' => $accepted->status,
            'next_step' => 'Acompanhe o novo job em Jobs e atualize a tela de detalhes.',
        ], 202);
    }
}
