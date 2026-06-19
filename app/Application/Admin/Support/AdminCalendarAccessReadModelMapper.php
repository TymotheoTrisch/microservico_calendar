<?php

namespace App\Application\Admin\Support;

use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;

final class AdminCalendarAccessReadModelMapper
{
    public function __construct(
        private readonly AdminCalendarAccessProfileService $profiles,
        private readonly AdminCalendarAccessPermissionMapper $permissions,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeProfile(?AdminCalendarAccessProfileModel $profile): array
    {
        if (! $profile instanceof AdminCalendarAccessProfileModel) {
            return [
                'code' => null,
                'name' => 'Sem perfil de calendario',
                'description' => 'Nenhum acesso a contas Outlook foi concedido por perfil de calendario.',
            ];
        }

        return [
            'id' => (string) $profile->id,
            'code' => (string) $profile->code,
            'name' => (string) $profile->name,
            'description' => (string) $profile->description,
            'enabled' => $this->profiles->profileIsEnabled($profile),
            'disabled_at' => $profile->getAttribute('disabled_at')?->toIso8601String(),
            'accounts_count' => $this->profiles->profileAssignedAccountsCount((string) $profile->id),
            'permissions' => $this->permissions->permissionsForProfile($profile),
            'can_read_own' => (bool) $profile->can_read_own,
            'can_write_own' => (bool) $profile->can_write_own,
            'can_read_team' => (bool) $profile->can_read_team,
            'can_write_team' => (bool) $profile->can_write_team,
            'can_read_sector' => (bool) $profile->can_read_sector,
            'can_write_sector' => (bool) $profile->can_write_sector,
            'can_read_all' => (bool) $profile->can_read_all,
            'can_write_all' => (bool) $profile->can_write_all,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function panelAccess(CalendarAccountModel $account): array
    {
        return [
            'enabled' => (bool) $account->getAttribute('panel_access_enabled'),
            'status' => (string) ($account->getAttribute('panel_access_status') ?: 'active'),
            'calendar_profile' => $this->serializeProfile($this->profiles->profileForAccount($account)),
            'notes' => $account->getAttribute('panel_access_notes'),
            'entra_object_id' => $account->getAttribute('entra_object_id'),
            'tenant_id' => $account->getAttribute('entra_tenant_id'),
            'last_panel_login_at' => $account->getAttribute('last_panel_login_at'),
        ];
    }
}
