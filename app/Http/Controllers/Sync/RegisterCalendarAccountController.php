<?php

namespace App\Http\Controllers\Sync;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Services\CalendarAccountProvisioningService;
use App\Application\Services\ConsumerAuthorizationService;
use App\Application\Services\SyncAdministrationService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class RegisterCalendarAccountController extends Controller
{
    public function __invoke(
        Request $request,
        CalendarAccountProvisioningService $provisioning,
        ConsumerAuthorizationService $authorization,
        SyncAdministrationService $sync,
    ): JsonResponse {
        $validated = $request->validate([
            'owner_email' => ['required', 'email', 'max:190'],
            'sync_enabled' => ['required', 'boolean'],
            'panel_access_enabled' => ['required', 'boolean'],
            'calendar_access_profile' => ['required', 'string', 'max:120'],
            'panel_access_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $ownerEmail = mb_strtolower(trim((string) $validated['owner_email']));
        $consumer = $request->attributes->get('authenticated_consumer');

        if ($consumer instanceof AuthenticatedConsumer) {
            $authorization->assertCanCreateForOwner($consumer, $ownerEmail);
        }

        try {
            $account = $provisioning->createByOwnerEmail(
                ownerEmail: $ownerEmail,
                sourceSystem: (string) $request->attributes->get('source_system', 'unknown'),
                calendarAccessProfileCode: (string) $validated['calendar_access_profile'],
                syncEnabled: (bool) $validated['sync_enabled'],
                panelAccessEnabled: (bool) $validated['panel_access_enabled'],
                panelAccessNotes: $validated['panel_access_notes'] ?? null,
            );
        } catch (InvalidArgumentException $exception) {
            if ($exception->getMessage() === 'calendar_account_already_exists') {
                return response()->json([
                    'success' => false,
                    'message' => 'Conta Outlook ja cadastrada no microservico.',
                    'error_code' => 'CALENDAR_ACCOUNT_ALREADY_EXISTS',
                    'details' => ['owner_email' => $ownerEmail],
                ], 409);
            }

            return response()->json([
                'success' => false,
                'message' => 'Perfil de calendario invalido para cadastro da Conta Outlook.',
                'error_code' => 'CALENDAR_ACCOUNT_PROFILE_INVALID',
                'details' => [$exception->getMessage()],
            ], 422);
        }

        $accepted = $sync->requestFullSync($account->id, (string) $request->attributes->get('source_system', 'unknown'), authorize: false);
        $model = CalendarAccountModel::query()->with('accessProfile')->find($account->id);

        return response()->json([
            'success' => true,
            'data' => [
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
            ],
        ], 201);
    }
}
