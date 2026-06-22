<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Services\AuditTrailService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\IntegrationErrorModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ResolveAdminIntegrationErrorController extends Controller
{
    public function __invoke(Request $request, AdminCalendarAccessService $calendarAccess, AuditTrailService $auditTrail, string $id): JsonResponse
    {
        $error = IntegrationErrorModel::query()->find($id);

        if (! $error instanceof IntegrationErrorModel || ! $this->canReadError($error, $calendarAccess)) {
            return AdminApiResponse::error($request, 'admin.integration_error_not_found', 'O erro de integracao solicitado nao foi encontrado.', 404);
        }

        if ($error->getAttribute('resolved_at') === null) {
            $error->forceFill([
                'resolved_at' => now(),
                'updated_at' => now(),
            ])->save();
        }

        $actor = $request->attributes->get('admin_actor');
        $auditTrail->record(
            sourceSystem: 'admin_panel',
            operationType: 'admin_integration_error_mark_seen',
            entityType: 'integration_error',
            entityId: $id,
            status: 'success',
            provider: (string) ($error->getAttribute('provider') ?: 'local'),
            metadata: [
                'admin_user_id' => is_object($actor) && property_exists($actor, 'id') ? $actor->id : null,
                'admin_email' => is_object($actor) && property_exists($actor, 'email') ? $actor->email : null,
                'affected_entity_type' => $error->getAttribute('entity_type'),
                'affected_entity_id' => $error->getAttribute('entity_id'),
                'error_code' => $error->getAttribute('error_code'),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ],
        );

        return AdminApiResponse::data($request, [
            'id' => $error->getAttribute('id'),
            'resolved_at' => optional($error->getAttribute('resolved_at'))->toIso8601String(),
            'message' => 'Erro marcado como visto.',
        ]);
    }

    private function canReadError(IntegrationErrorModel $error, AdminCalendarAccessService $calendarAccess): bool
    {
        if ($calendarAccess->canReadAll()) {
            return true;
        }

        $entityType = (string) $error->getAttribute('entity_type');
        $entityId = (string) $error->getAttribute('entity_id');

        if ($entityType === 'calendar_account' && $entityId !== '' && $calendarAccess->canReadAccount($entityId)) {
            return true;
        }

        if ($entityType === 'calendar_event' && $entityId !== '' && $calendarAccess->canReadEvent($entityId)) {
            return true;
        }

        $payload = $error->getAttribute('payload');

        if (! is_array($payload)) {
            return false;
        }

        $accountId = $payload['calendar_account_id'] ?? null;
        if (is_string($accountId) && $accountId !== '' && $calendarAccess->canReadAccount($accountId)) {
            return true;
        }

        $eventId = $payload['event_id'] ?? $payload['calendar_event_id'] ?? null;

        return is_string($eventId) && $eventId !== '' && $calendarAccess->canReadEvent($eventId);
    }
}
