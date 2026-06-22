<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminSecurityAuditService;
use App\Application\Services\CalendarAccountProvisioningService;
use App\Application\Services\SyncAdministrationService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class CreateAdminCalendarAccountController extends Controller
{
    public function __construct(
        private readonly CalendarAccountProvisioningService $provisioning,
        private readonly SyncAdministrationService $sync,
        private readonly AdminSecurityAuditService $audit,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'owner_email' => ['required', 'email', 'max:190'],
            'sync_enabled' => ['required', 'boolean'],
            'panel_access_enabled' => ['required', 'boolean'],
            'calendar_access_profile' => ['required', 'string', 'max:120'],
            'panel_access_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $ownerEmail = mb_strtolower(trim((string) $validated['owner_email']));
        $organizationSourceSystem = 'admin_panel';
        $syncSourceSystem = 'admin_panel';

        try {
            $account = $this->provisioning->createByOwnerEmail(
                ownerEmail: $ownerEmail,
                sourceSystem: $organizationSourceSystem,
                calendarAccessProfileCode: (string) $validated['calendar_access_profile'],
                syncEnabled: (bool) $validated['sync_enabled'],
                panelAccessEnabled: (bool) $validated['panel_access_enabled'],
                panelAccessNotes: $validated['panel_access_notes'] ?? null,
            );
        } catch (InvalidArgumentException $exception) {
            if ($exception->getMessage() === 'calendar_account_already_exists') {
                return AdminApiResponse::error(
                    request: $request,
                    code: 'admin.calendar_account_already_exists',
                    message: 'Conta Outlook ja cadastrada no microservico.',
                    status: 409,
                    details: ['owner_email' => $ownerEmail],
                );
            }

            return AdminApiResponse::error(
                request: $request,
                code: 'admin.calendar_access_profile_not_found',
                message: 'Perfil de calendario nao encontrado.',
                status: 422,
                details: ['reason' => $exception->getMessage()],
            );
        }

        $accepted = $this->sync->requestFullSync($account->id, $syncSourceSystem, authorize: false);
        $model = CalendarAccountModel::query()->with('accessProfile')->find($account->id);

        $this->audit->record(
            request: $request,
            operation: 'admin_calendar_account_created',
            status: 'pending',
            entityType: 'calendar_account',
            entityId: $account->id,
            metadata: [
                'owner_email' => $ownerEmail,
                'source_system' => $syncSourceSystem,
                'sync_job_id' => $accepted->syncJobId,
            ],
        );

        return AdminApiResponse::data($request, [
            'message' => 'Conta Outlook cadastrada e sincronizacao completa inicial solicitada.',
            'account' => [
                'id' => $account->id,
                'owner_email' => $account->ownerEmail,
                'sync_enabled' => (bool) ($model?->getAttribute('sync_enabled') ?? $account->syncEnabled),
                'panel_access_enabled' => (bool) ($model?->getAttribute('panel_access_enabled') ?? false),
                'panel_access_status' => (string) ($model?->getAttribute('panel_access_status') ?: 'disabled'),
                'calendar_access_profile' => $model?->accessProfile?->getAttribute('code'),
                'panel_access_notes' => $model?->getAttribute('panel_access_notes'),
                'team_code' => $account->teamCode,
                'sector_code' => $account->sectorCode,
                'organization_resolution_status' => $account->organizationResolutionStatus->value,
            ],
            'initial_sync' => [
                'sync_job_id' => $accepted->syncJobId,
                'operation' => $accepted->operation,
                'status' => $accepted->status,
            ],
        ], 201);
    }
}
