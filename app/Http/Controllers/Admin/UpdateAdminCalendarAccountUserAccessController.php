<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Admin\Actions\AdminSecurityAuditService;
use App\Application\Admin\Actions\AdminUserManagementService;
use App\Application\Admin\DTOs\AdminActor;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class UpdateAdminCalendarAccountUserAccessController extends Controller
{
    public function __construct(
        private readonly AdminCalendarAccessService $calendarAccess,
        private readonly AdminUserManagementService $users,
        private readonly AdminSecurityAuditService $audit,
    ) {
    }

    public function __invoke(Request $request, string $id, string $userId): JsonResponse
    {
        $actor = $request->attributes->get('admin_actor');
        $actor = $actor instanceof AdminActor ? $actor : null;
        $account = CalendarAccountModel::query()->find($id);

        if (! $account instanceof CalendarAccountModel || ! $this->calendarAccess->canReadAccount($id, $actor)) {
            return AdminApiResponse::error($request, 'admin.calendar_account_not_found', 'Conta de calendario nao encontrada.', 404);
        }

        $user = AdminUserModel::query()
            ->with(['roles.permissions', 'calendarAccount', 'calendarAccess.profile'])
            ->find($userId);

        if (! $user instanceof AdminUserModel) {
            return AdminApiResponse::error($request, 'admin.user_not_found', 'Usuario administrativo nao encontrado.', 404);
        }

        if ($request->has('calendar_access_profile') && trim((string) $request->input('calendar_access_profile')) === '') {
            $request->merge(['calendar_access_profile' => null]);
        }

        $validated = $request->validate([
            'calendar_access_profile' => ['nullable', 'string', 'exists:admin_calendar_access_profiles,code'],
            'link_calendar_account' => ['nullable', 'boolean'],
        ]);

        try {
            DB::transaction(function () use ($request, $account, $user, $validated): void {
                if ((bool) ($validated['link_calendar_account'] ?? true)) {
                    $user->forceFill(['calendar_account_id' => (string) $account->id])->save();
                }

                $this->calendarAccess->setUserProfile((string) $user->id, $validated['calendar_access_profile'] ?? null);
                $this->audit->record($request, 'admin_user_calendar_access_changed_from_account', 'success', 'admin_user', (string) $user->id, metadata: [
                    'calendar_account_id' => (string) $account->id,
                    'owner_email' => (string) $account->owner_email,
                    'calendar_access_profile' => $validated['calendar_access_profile'] ?? null,
                    'linked_calendar_account' => (bool) ($validated['link_calendar_account'] ?? true),
                ]);
            });
        } catch (RuntimeException $exception) {
            return AdminApiResponse::error($request, 'admin.calendar_access_update_failed', $exception->getMessage(), 422);
        } catch (Throwable) {
            return AdminApiResponse::error($request, 'admin.calendar_access_update_failed', 'Nao foi possivel ajustar o acesso. Verifique se a conta Outlook ja esta vinculada a outro usuario administrativo.', 422);
        }

        $user = $user->fresh(['roles.permissions', 'calendarAccount', 'calendarAccess.profile']);
        $account = $account->fresh();

        return AdminApiResponse::data($request, [
            'user' => $this->users->serializeUser($user),
            'admin_governance' => $this->calendarAccess->accountGovernance($account, $actor),
        ]);
    }
}
