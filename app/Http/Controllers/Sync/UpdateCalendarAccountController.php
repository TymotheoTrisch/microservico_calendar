<?php

namespace App\Http\Controllers\Sync;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Services\CalendarAccessProfileResolverService;
use App\Application\Services\ConsumerAuthorizationService;
use App\Application\Services\AuditTrailService;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\AdminSessionModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Support\Enums\OrganizationResolutionSource;
use App\Support\Enums\OrganizationResolutionStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class UpdateCalendarAccountController extends Controller
{
    public function __construct(
        private readonly CalendarAccessProfileResolverService $profiles,
        private readonly ConsumerAuthorizationService $authorization,
        private readonly AuditTrailService $audit,
    ) {
    }

    public function __invoke(string $id, Request $request): JsonResponse
    {
        $account = $this->findAccountByReference($id);

        if (! $account instanceof CalendarAccountModel) {
            return response()->json([
                'success' => false,
                'message' => 'Conta Outlook nao cadastrada no microservico.',
                'error_code' => 'CALENDAR_ACCOUNT_NOT_FOUND',
                'details' => ['reference' => rawurldecode($id)],
            ], 404);
        }

        $consumer = $request->attributes->get('authenticated_consumer');
        if ($consumer instanceof AuthenticatedConsumer) {
            $this->authorization->assertCanAccessAccount($consumer, $this->toDomainAccount($account));
        }

        $validated = $request->validate([
            'sync_enabled' => ['required', 'boolean'],
            'panel_access_enabled' => ['required', 'boolean'],
            'calendar_access_profile' => ['required', 'string', 'max:120'],
            'panel_access_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $accountId = (string) $account->getAttribute('id');
        $panelAccessStatus = (bool) $validated['panel_access_enabled'] ? 'active' : 'disabled';

        try {
            $result = DB::transaction(function () use ($accountId, $validated, $panelAccessStatus): array {
                $account = CalendarAccountModel::query()->lockForUpdate()->find($accountId);

                if (! $account instanceof CalendarAccountModel) {
                    throw new InvalidArgumentException('calendar_account_not_found');
                }

                $before = [
                    'panel_access_enabled' => (bool) $account->getAttribute('panel_access_enabled'),
                    'panel_access_status' => (string) ($account->getAttribute('panel_access_status') ?: 'active'),
                    'calendar_access_profile_id' => $account->getAttribute('calendar_access_profile_id'),
                ];
                $profile = $this->profiles->resolveProfileByCode((string) $validated['calendar_access_profile']);

                $account->forceFill([
                    'sync_enabled' => (bool) $validated['sync_enabled'],
                    'panel_access_enabled' => (bool) $validated['panel_access_enabled'],
                    'panel_access_status' => $panelAccessStatus,
                    'calendar_access_profile_id' => (string) $profile->getAttribute('id'),
                    'panel_access_notes' => $validated['panel_access_notes'] ?? null,
                ])->save();

                $changedSecurity = $before['panel_access_enabled'] !== (bool) $validated['panel_access_enabled']
                    || $before['panel_access_status'] !== $panelAccessStatus
                    || (string) ($before['calendar_access_profile_id'] ?? '') !== (string) $profile->getAttribute('id');

                $revoked = 0;

                if ($changedSecurity) {
                    $revoked = AdminSessionModel::query()
                        ->where('calendar_account_id', $accountId)
                        ->whereNull('revoked_at')
                        ->update([
                            'revoked_at' => now(),
                            'last_seen_at' => now(),
                            'updated_at' => now(),
                        ]);
                }

                return [
                    'account' => $account->fresh(['accessProfile']),
                    'revoked_sessions' => $revoked,
                ];
            });
        } catch (InvalidArgumentException $exception) {
            if ($exception->getMessage() === 'calendar_account_not_found') {
                return response()->json([
                    'success' => false,
                    'message' => 'Conta Outlook nao cadastrada no microservico.',
                    'error_code' => 'CALENDAR_ACCOUNT_NOT_FOUND',
                    'details' => ['reference' => rawurldecode($id)],
                ], 404);
            }

            return response()->json([
                'success' => false,
                'message' => 'Perfil de calendario invalido para cadastro da Conta Outlook.',
                'error_code' => 'CALENDAR_ACCOUNT_PROFILE_INVALID',
                'details' => [$exception->getMessage()],
            ], 422);
        }

        /** @var CalendarAccountModel $updated */
        $updated = $result['account'];
        $sourceSystem = (string) $request->attributes->get('source_system', 'unknown');

        $this->audit->record(
            sourceSystem: $sourceSystem,
            operationType: 'calendar_account_registration_updated',
            entityType: 'calendar_account',
            entityId: (string) $updated->getAttribute('id'),
            status: 'completed',
            provider: (string) ($updated->getAttribute('provider') ?: 'microsoft_graph'),
            metadata: [
                'owner_email' => $updated->getAttribute('owner_email'),
                'request_reference' => rawurldecode($id),
                'sync_enabled' => (bool) $updated->getAttribute('sync_enabled'),
                'panel_access_enabled' => (bool) $updated->getAttribute('panel_access_enabled'),
                'calendar_access_profile' => $updated->accessProfile?->getAttribute('code'),
                'revoked_sessions' => (int) $result['revoked_sessions'],
            ],
        );

        return response()->json([
            'success' => true,
            'data' => [
                'account' => $this->serializeAccount($updated),
                'revoked_sessions' => (int) $result['revoked_sessions'],
            ],
        ]);
    }

    private function findAccountByReference(string $reference): ?CalendarAccountModel
    {
        $reference = trim(rawurldecode($reference));

        if ($reference === '') {
            return null;
        }

        if (Str::isUuid($reference)) {
            $account = CalendarAccountModel::query()->with('accessProfile')->find($reference);

            if ($account instanceof CalendarAccountModel) {
                return $account;
            }
        }

        $normalizedEmail = mb_strtolower($reference);

        return CalendarAccountModel::query()
            ->with('accessProfile')
            ->whereRaw('lower(owner_email) = ?', [$normalizedEmail])
            ->orWhere('provider_calendar_id', $reference)
            ->orWhere('provider_account_id', $reference)
            ->first();
    }

    private function serializeAccount(CalendarAccountModel $account): array
    {
        return [
            'id' => $account->getAttribute('id'),
            'owner_email' => $account->getAttribute('owner_email'),
            'sync_enabled' => (bool) $account->getAttribute('sync_enabled'),
            'panel_access_enabled' => (bool) $account->getAttribute('panel_access_enabled'),
            'panel_access_status' => (string) ($account->getAttribute('panel_access_status') ?: 'disabled'),
            'calendar_access_profile' => $account->accessProfile?->getAttribute('code'),
            'panel_access_notes' => $account->getAttribute('panel_access_notes'),
            'team_code' => $account->getAttribute('team_code'),
            'sector_code' => $account->getAttribute('sector_code'),
            'organization_resolution_status' => $account->getAttribute('organization_resolution_status'),
        ];
    }

    private function toDomainAccount(CalendarAccountModel $account): CalendarAccount
    {
        return new CalendarAccount(
            id: (string) $account->getAttribute('id'),
            sourceSystem: (string) $account->getAttribute('source_system'),
            ownerEmail: (string) $account->getAttribute('owner_email'),
            provider: (string) $account->getAttribute('provider'),
            providerAccountId: $account->getAttribute('provider_account_id'),
            providerCalendarId: $account->getAttribute('provider_calendar_id'),
            teamCode: $account->getAttribute('team_code'),
            teamName: $account->getAttribute('team_name'),
            sectorCode: $account->getAttribute('sector_code'),
            sectorName: $account->getAttribute('sector_name'),
            leaderEmail: $account->getAttribute('leader_email'),
            externalIdentifiers: $account->getAttribute('external_identifiers') ?? [],
            organizationResolutionStatus: OrganizationResolutionStatus::from((string) $account->getAttribute('organization_resolution_status')),
            organizationResolutionSource: OrganizationResolutionSource::from((string) $account->getAttribute('organization_resolution_source')),
            organizationResolvedAt: $account->getAttribute('organization_resolved_at'),
            syncEnabled: (bool) $account->getAttribute('sync_enabled'),
            lastSyncedAt: $account->getAttribute('last_synced_at'),
            createdAt: $account->getAttribute('created_at'),
            updatedAt: $account->getAttribute('updated_at'),
            deletedAt: $account->getAttribute('deleted_at'),
        );
    }
}
