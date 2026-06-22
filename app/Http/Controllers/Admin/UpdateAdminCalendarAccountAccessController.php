<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Admin\Actions\AdminSecurityAuditService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\AdminSessionModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RuntimeException;

final class UpdateAdminCalendarAccountAccessController extends Controller
{
    public function __construct(
        private readonly AdminCalendarAccessService $calendarAccess,
        private readonly AdminSecurityAuditService $audit,
    ) {
    }

    public function __invoke(string $id, Request $request): JsonResponse
    {
        $account = $this->findAccountByReference($id);

        if (! $account instanceof CalendarAccountModel) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.calendar_account_not_found',
                message: 'Conta Outlook nao encontrada.',
                status: 404,
            );
        }

        $validated = $request->validate([
            'sync_enabled' => ['required', 'boolean'],
            'panel_access_enabled' => ['required', 'boolean'],
            'panel_access_status' => ['sometimes', Rule::in(['active', 'disabled'])],
            'calendar_access_profile' => ['required', 'string', 'max:120', Rule::notIn(['platform_admin', 'security_admin', 'sync_operator', 'operations_viewer', 'platform_admin_all'])],
            'panel_access_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $panelAccessStatus = (bool) $validated['panel_access_enabled'] ? 'active' : 'disabled';
        $accountId = (string) $account->getAttribute('id');

        try {
            $result = DB::transaction(function () use ($accountId, $validated, $panelAccessStatus): array {
                $account = CalendarAccountModel::query()->lockForUpdate()->find($accountId);

                if (! $account instanceof CalendarAccountModel) {
                    throw new InvalidArgumentException('Calendar account not found.');
                }

                $before = [
                    'sync_enabled' => (bool) $account->getAttribute('sync_enabled'),
                    'panel_access_enabled' => (bool) $account->getAttribute('panel_access_enabled'),
                    'panel_access_status' => (string) ($account->getAttribute('panel_access_status') ?: 'active'),
                    'calendar_access_profile_id' => $account->getAttribute('calendar_access_profile_id'),
                ];

                $profile = $this->calendarAccess->setAccountProfile($accountId, $validated['calendar_access_profile']);

                $syncReactivated = ! $before['sync_enabled'] && (bool) $validated['sync_enabled'];
                $syncDisabled = $before['sync_enabled'] && ! (bool) $validated['sync_enabled'];
                $updates = [
                    'sync_enabled' => (bool) $validated['sync_enabled'],
                    'panel_access_enabled' => (bool) $validated['panel_access_enabled'],
                    'panel_access_status' => $panelAccessStatus,
                    'panel_access_notes' => $validated['panel_access_notes'] ?? null,
                ];

                if ($syncReactivated) {
                    $updates = array_merge($updates, [
                        'requires_resync' => true,
                        'checkpoint_status' => 'reset',
                        'sync_mode' => 'sync_full_account',
                        'last_sync_error_code' => null,
                        'last_sync_error_message' => null,
                    ]);
                } elseif ($syncDisabled) {
                    $updates = array_merge($updates, [
                        'requires_resync' => false,
                        'sync_mode' => 'sync_incremental_account',
                    ]);
                }

                $account = CalendarAccountModel::query()->lockForUpdate()->findOrFail($accountId);
                $account->forceFill($updates)->save();

                $changedSecurity = $before['panel_access_enabled'] !== (bool) $validated['panel_access_enabled']
                    || $before['panel_access_status'] !== $panelAccessStatus
                    || (string) ($before['calendar_access_profile_id'] ?? '') !== (string) ($account->getAttribute('calendar_access_profile_id') ?? '');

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
                    'profile' => $profile,
                    'revoked_sessions' => $revoked,
                ];
            });
        } catch (InvalidArgumentException) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.calendar_access_profile_not_found',
                message: 'Perfil de calendario nao encontrado.',
                status: 422,
            );
        } catch (RuntimeException) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.calendar_account_governance_not_migrated',
                message: 'Campos de governanca da conta Outlook ainda nao foram migrados.',
                status: 503,
            );
        }

        $account = $result['account'];
        $profile = $result['profile'];
        $revokedSessions = (int) $result['revoked_sessions'];

        $this->audit->record($request, 'admin_calendar_account_access_updated', 'success', 'calendar_account', $accountId, metadata: [
            'owner_email' => $account?->getAttribute('owner_email'),
            'calendar_account_id' => $accountId,
            'request_reference' => $id,
            'sync_enabled' => (bool) $validated['sync_enabled'],
            'panel_access_enabled' => (bool) $validated['panel_access_enabled'],
            'panel_access_status' => $panelAccessStatus,
            'calendar_access_profile' => $profile?->getAttribute('code'),
            'revoked_sessions' => $revokedSessions,
        ]);

        return AdminApiResponse::data($request, [
            'message' => 'Apenas esta conta foi atualizada.',
            'account' => [
                'id' => $account?->getAttribute('id'),
                'owner_email' => $account?->getAttribute('owner_email'),
                'display_name' => $account?->getAttribute('display_name'),
                'sync_enabled' => (bool) $account?->getAttribute('sync_enabled'),
                'panel_access_enabled' => (bool) $account?->getAttribute('panel_access_enabled'),
                'panel_access_status' => (string) ($account?->getAttribute('panel_access_status') ?: 'active'),
                'panel_access_notes' => $account?->getAttribute('panel_access_notes'),
                'last_panel_login_at' => $account?->getAttribute('last_panel_login_at'),
                'requires_resync' => (bool) $account?->getAttribute('requires_resync'),
                'checkpoint_status' => $account?->getAttribute('checkpoint_status'),
                'sync_mode' => $account?->getAttribute('sync_mode'),
                'last_sync_error_code' => $account?->getAttribute('last_sync_error_code'),
                'last_sync_error_message' => $account?->getAttribute('last_sync_error_message'),
                'calendar_access_profile' => $this->calendarAccess->serializeProfile($account instanceof CalendarAccountModel ? $this->calendarAccess->profileForAccount($account) : null),
                'panel_access' => $account instanceof CalendarAccountModel ? $this->calendarAccess->panelAccess($account) : null,
                'current_operator_access' => $account instanceof CalendarAccountModel ? $this->calendarAccess->currentOperatorAccess($account) : null,
                'admin_governance' => $account instanceof CalendarAccountModel ? $this->calendarAccess->accountGovernance($account) : null,
            ],
            'revoked_sessions' => $revokedSessions,
            'admin_governance' => $account instanceof CalendarAccountModel ? $this->calendarAccess->accountGovernance($account) : null,
        ]);
    }

    private function findAccountByReference(string $reference): ?CalendarAccountModel
    {
        $reference = trim(rawurldecode($reference));

        if ($reference === '') {
            return null;
        }

        if (Str::isUuid($reference)) {
            $account = CalendarAccountModel::query()->find($reference);

            if ($account instanceof CalendarAccountModel) {
                return $account;
            }
        }

        $normalizedEmail = mb_strtolower($reference);

        return CalendarAccountModel::query()
            ->whereRaw('lower(owner_email) = ?', [$normalizedEmail])
            ->orWhere('provider_calendar_id', $reference)
            ->orWhere('provider_account_id', $reference)
            ->first();
    }
}
