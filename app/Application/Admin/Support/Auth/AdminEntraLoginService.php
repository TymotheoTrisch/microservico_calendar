<?php

namespace App\Application\Admin\Support\Auth;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Application\Admin\Actions\AdminSecurityAuditService;
use App\Application\Admin\DTOs\AdminEntraJwtClaims;
use App\Application\Admin\Exceptions\AdminPanelAccessDeniedException;
use App\Application\Admin\Support\AdminSchemaInspector;
use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Security\AdminEntraJwtValidator;
use App\Infrastructure\Security\EntraJwtValidationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class AdminEntraLoginService
{
    public function __construct(
        private readonly AdminEntraJwtValidator $entraValidator,
        private readonly AdminSecurityAuditService $audit,
        private readonly AdminCalendarAccessService $calendarAccess,
        private readonly AdminSchemaInspector $schema,
        private readonly AdminAuthActorFactory $actorFactory,
        private readonly AdminAuthUserProvisioner $users,
        private readonly AdminSessionService $sessions,
    ) {
    }

    public function attemptLogin(string $accessToken, Request $request): ?array
    {
        try {
            $claims = $this->entraValidator->validate($accessToken);
        } catch (EntraJwtValidationException $exception) {
            $this->audit->record($request, 'admin_entra_login_failed', 'failed', 'admin_user', null, $exception->errorCode, $exception->getMessage(), [
                'failure_type' => $exception->failureType,
            ]);

            throw $exception;
        }

        if ($this->actorFactory->isBootstrapEmail($claims->email)) {
            return $this->attemptBootstrapEntraLogin($claims, $request);
        }

        $account = $this->calendarAccountForClaims($claims);

        if (! $account instanceof CalendarAccountModel) {
            $message = 'Conta Outlook nao cadastrada ou sem acesso ao painel.';
            $this->audit->record($request, 'admin_entra_login_blocked', 'blocked', 'calendar_account', null, 'CALENDAR_ACCOUNT_NOT_FOUND', $message, [
                'email' => $claims->email,
                'entra_object_id' => $claims->objectId,
            ]);

            throw new AdminPanelAccessDeniedException('admin.calendar_account_not_authorized', $message);
        }

        if (! (bool) $account->getAttribute('panel_access_enabled')) {
            $message = 'Acesso ao painel nao habilitado para esta conta.';
            $this->audit->record($request, 'admin_entra_login_blocked', 'blocked', 'calendar_account', (string) $account->id, 'PANEL_ACCESS_DISABLED', $message, [
                'email' => $claims->email,
                'entra_object_id' => $claims->objectId,
            ]);

            throw new AdminPanelAccessDeniedException('admin.panel_access_disabled', $message);
        }

        if ((string) ($account->getAttribute('panel_access_status') ?: 'active') !== 'active') {
            $message = 'Conta Outlook desativada para acesso ao painel.';
            $this->audit->record($request, 'admin_entra_login_blocked', 'blocked', 'calendar_account', (string) $account->id, 'PANEL_ACCESS_STATUS_DISABLED', $message, [
                'email' => $claims->email,
                'entra_object_id' => $claims->objectId,
            ]);

            throw new AdminPanelAccessDeniedException('admin.panel_access_disabled', $message);
        }

        if (! $this->calendarAccess->profileForAccount($account) instanceof AdminCalendarAccessProfileModel) {
            $message = 'Conta Outlook nao possui perfil de calendario para acesso ao painel.';
            $this->audit->record($request, 'admin_entra_login_blocked', 'blocked', 'calendar_account', (string) $account->id, 'PANEL_ACCESS_PROFILE_MISSING', $message, [
                'email' => $claims->email,
                'entra_object_id' => $claims->objectId,
            ]);

            throw new AdminPanelAccessDeniedException('admin.panel_access_profile_missing', $message);
        }

        $account->forceFill([
            'entra_object_id' => $claims->objectId,
            'entra_tenant_id' => $claims->tenantId,
            'display_name' => $this->actorFactory->displayNameFromClaims($claims, (string) $account->getAttribute('display_name')),
            'last_panel_login_at' => now(),
        ])->save();

        $sessionOwner = $this->users->ensureBootstrapUser(
            (string) config('admin.auth.bootstrap_email', 'admin@local'),
            (string) config('admin.auth.bootstrap_name', 'Calendar Bootstrap'),
        );
        $session = $this->sessions->issue($sessionOwner, $request, $account, 'entra_calendar_account');
        $this->audit->record($request, 'admin_entra_login_success', 'success', 'calendar_account', (string) $account->id, metadata: [
            'email' => $account->owner_email,
            'entra_object_id' => $claims->objectId,
            'entra_tenant_id' => $claims->tenantId,
            'auth_mode' => 'entra_calendar_account',
        ]);

        return $session;
    }

    private function attemptBootstrapEntraLogin(AdminEntraJwtClaims $claims, Request $request): ?array
    {
        $user = $this->users->ensureBootstrapUser(
            (string) config('admin.auth.bootstrap_email'),
            (string) config('admin.auth.bootstrap_name', 'Calendar Admin'),
        );

        if ((string) $user->status !== 'active' || $user->disabled_at !== null) {
            $this->audit->record($request, 'admin_entra_login_failed', 'failed', 'admin_user', (string) $user->id, 'ADMIN_USER_DISABLED', 'Admin user is disabled.', ['email' => $user->email]);

            return null;
        }

        $user->forceFill([
            'entra_object_id' => $claims->objectId,
            'entra_tenant_id' => $claims->tenantId,
            'name' => $claims->name,
            'last_login_at' => now(),
        ])->save();

        $session = $this->sessions->issue($user->fresh(['roles.permissions']), $request, authMode: 'entra_technical_admin');
        $this->audit->record($request, 'admin_entra_login_success', 'success', 'admin_user', (string) $user->id, metadata: [
            'email' => $user->email,
            'entra_object_id' => $claims->objectId,
            'entra_tenant_id' => $claims->tenantId,
            'auth_mode' => 'entra_technical_admin',
        ]);

        return $session;
    }

    private function calendarAccountForClaims(AdminEntraJwtClaims $claims): ?CalendarAccountModel
    {
        if (! $this->schema->hasTable('calendar_accounts')) {
            return null;
        }

        $account = CalendarAccountModel::query()
            ->whereRaw('lower(owner_email) = ?', [Str::lower($claims->email)])
            ->where('sync_enabled', true)
            ->first();

        return $account instanceof CalendarAccountModel ? $account : null;
    }
}
