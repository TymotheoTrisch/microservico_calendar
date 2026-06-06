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
        $account = CalendarAccountModel::query()->find($id);

        if (! $account instanceof CalendarAccountModel) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.calendar_account_not_found',
                message: 'Conta Outlook nao encontrada.',
                status: 404,
            );
        }

        $validated = $request->validate([
            'panel_access_enabled' => ['required', 'boolean'],
            'panel_access_status' => ['required', Rule::in(['active', 'disabled'])],
            'calendar_access_profile' => ['nullable', 'string', 'max:120', Rule::notIn(['platform_admin', 'security_admin', 'sync_operator', 'operations_viewer', 'platform_admin_all'])],
            'panel_access_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $result = DB::transaction(function () use ($id, $request, $validated): array {
                $account = CalendarAccountModel::query()->lockForUpdate()->find($id);

                if (! $account instanceof CalendarAccountModel) {
                    throw new InvalidArgumentException('Calendar account not found.');
                }

                $before = [
                    'panel_access_enabled' => (bool) $account->getAttribute('panel_access_enabled'),
                    'panel_access_status' => (string) ($account->getAttribute('panel_access_status') ?: 'active'),
                    'calendar_access_profile_id' => $account->getAttribute('calendar_access_profile_id'),
                ];

                $profile = $this->calendarAccess->profileForAccount($account);

                if ($request->has('calendar_access_profile')) {
                    $profile = $this->calendarAccess->setAccountProfile($id, $validated['calendar_access_profile'] ?? null);
                }

                $account = CalendarAccountModel::query()->lockForUpdate()->findOrFail($id);
                $account->forceFill([
                    'panel_access_enabled' => (bool) $validated['panel_access_enabled'],
                    'panel_access_status' => (string) $validated['panel_access_status'],
                    'panel_access_notes' => $validated['panel_access_notes'] ?? null,
                ])->save();

                $changedSecurity = $before['panel_access_enabled'] !== (bool) $validated['panel_access_enabled']
                    || $before['panel_access_status'] !== (string) $validated['panel_access_status']
                    || (string) ($before['calendar_access_profile_id'] ?? '') !== (string) ($account->getAttribute('calendar_access_profile_id') ?? '');

                $revoked = 0;

                if ($changedSecurity) {
                    $revoked = AdminSessionModel::query()
                        ->where('calendar_account_id', $id)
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

        $this->audit->record($request, 'admin_calendar_account_access_updated', 'success', 'calendar_account', $id, metadata: [
            'owner_email' => $account?->getAttribute('owner_email'),
            'panel_access_enabled' => (bool) $validated['panel_access_enabled'],
            'panel_access_status' => (string) $validated['panel_access_status'],
            'calendar_access_profile' => $profile?->getAttribute('code'),
            'revoked_sessions' => $revokedSessions,
        ]);

        return AdminApiResponse::data($request, [
            'message' => 'Apenas esta conta foi atualizada.',
            'account' => [
                'id' => $account?->getAttribute('id'),
                'owner_email' => $account?->getAttribute('owner_email'),
                'display_name' => $account?->getAttribute('display_name'),
                'panel_access_enabled' => (bool) $account?->getAttribute('panel_access_enabled'),
                'panel_access_status' => (string) ($account?->getAttribute('panel_access_status') ?: 'active'),
                'panel_access_notes' => $account?->getAttribute('panel_access_notes'),
                'last_panel_login_at' => $account?->getAttribute('last_panel_login_at'),
                'calendar_access_profile' => $this->calendarAccess->serializeProfile($account instanceof CalendarAccountModel ? $this->calendarAccess->profileForAccount($account) : null),
                'panel_access' => $account instanceof CalendarAccountModel ? $this->calendarAccess->panelAccess($account) : null,
                'current_operator_access' => $account instanceof CalendarAccountModel ? $this->calendarAccess->currentOperatorAccess($account) : null,
                'admin_governance' => $account instanceof CalendarAccountModel ? $this->calendarAccess->accountGovernance($account) : null,
            ],
            'revoked_sessions' => $revokedSessions,
            'admin_governance' => $account instanceof CalendarAccountModel ? $this->calendarAccess->accountGovernance($account) : null,
        ]);
    }
}
