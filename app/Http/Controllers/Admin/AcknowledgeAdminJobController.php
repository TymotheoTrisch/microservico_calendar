<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Services\AuditTrailService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\SyncJobModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AcknowledgeAdminJobController extends Controller
{
    public function __invoke(Request $request, AdminCalendarAccessService $calendarAccess, AuditTrailService $auditTrail, string $syncJobId): JsonResponse
    {
        $job = SyncJobModel::query()->find($syncJobId);

        if (! $job instanceof SyncJobModel || ! $this->canReadJob($job, $calendarAccess)) {
            return AdminApiResponse::error($request, 'admin.sync_job_not_found', 'O job solicitado nao foi encontrado.', 404);
        }

        if (! in_array((string) $job->getAttribute('status'), ['failed', 'permanent_error'], true)) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.sync_job_not_acknowledgeable',
                message: 'Somente jobs falhos podem ser marcados como vistos.',
                status: 422,
            );
        }

        $actor = $request->attributes->get('admin_actor');
        $payload = $job->getAttribute('payload');
        $payload = is_array($payload) ? $payload : [];
        $payload['admin_acknowledgement'] = [
            'acknowledged_at' => now()->toIso8601String(),
            'admin_user_id' => is_object($actor) && property_exists($actor, 'id') ? $actor->id : null,
            'admin_email' => is_object($actor) && property_exists($actor, 'email') ? $actor->email : null,
        ];

        $job->forceFill([
            'payload' => $payload,
            'updated_at' => now(),
        ])->save();

        $auditTrail->record(
            sourceSystem: 'admin_panel',
            operationType: 'admin_sync_job_acknowledged',
            entityType: 'sync_job',
            entityId: $syncJobId,
            status: 'success',
            provider: $job->getAttribute('provider') ?: 'microsoft_graph',
            metadata: [
                'admin_user_id' => is_object($actor) && property_exists($actor, 'id') ? $actor->id : null,
                'admin_email' => is_object($actor) && property_exists($actor, 'email') ? $actor->email : null,
                'job_type' => $job->getAttribute('job_type'),
                'job_status' => $job->getAttribute('status'),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ],
        );

        return AdminApiResponse::data($request, [
            'id' => $job->getAttribute('id'),
            'status' => $job->getAttribute('status'),
            'acknowledged_at' => $payload['admin_acknowledgement']['acknowledged_at'],
        ]);
    }

    private function canReadJob(SyncJobModel $job, AdminCalendarAccessService $calendarAccess): bool
    {
        $payload = $job->getAttribute('payload');
        $accountId = (string) ($job->getAttribute('calendar_account_id') ?? (is_array($payload) ? ($payload['calendar_account_id'] ?? '') : ''));

        if ($accountId !== '' && $calendarAccess->canReadAccount($accountId)) {
            return true;
        }

        $eventId = is_array($payload) ? ($payload['event_id'] ?? $payload['calendar_event_id'] ?? null) : null;

        if (is_string($eventId) && $eventId !== '') {
            return $calendarAccess->canReadEvent($eventId);
        }

        if ($calendarAccess->canReadAll()) {
            return true;
        }

        return false;
    }
}
