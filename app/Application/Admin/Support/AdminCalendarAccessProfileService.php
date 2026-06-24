<?php

namespace App\Application\Admin\Support;

use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

final class AdminCalendarAccessProfileService
{
    private const TECHNICAL_ROLE_CODES = [
        'platform_admin',
        'security_admin',
        'sync_operator',
        'operations_viewer',
        'platform_admin_all',
    ];

    /** @var array<string, int> */
    private array $assignedAccountsCountCache = [];

    public function __construct(private readonly AdminSchemaInspector $schema)
    {
    }

    /**
     * @return array<int, AdminCalendarAccessProfileModel>
     */
    public function profileModels(): array
    {
        if (! $this->schema->hasTable('admin_calendar_access_profiles')) {
            return [];
        }

        return $this->calendarProfileQuery()
            ->orderBy('code')
            ->get()
            ->values()
            ->all();
    }

    public function profileForAccount(CalendarAccountModel|string $account): ?AdminCalendarAccessProfileModel
    {
        if (! $this->schema->hasTable('calendar_accounts')
            || ! $this->schema->hasTable('admin_calendar_access_profiles')
            || ! $this->schema->hasColumn('calendar_accounts', 'calendar_access_profile_id')) {
            return null;
        }

        $accountModel = $account instanceof CalendarAccountModel
            ? $account
            : CalendarAccountModel::query()->find($account);

        if (! $accountModel instanceof CalendarAccountModel) {
            return null;
        }

        $profileId = $accountModel->getAttribute('calendar_access_profile_id');

        if ($accountModel->relationLoaded('accessProfile')) {
            $profile = $accountModel->getRelation('accessProfile');

            return $profile instanceof AdminCalendarAccessProfileModel && $this->profileIsEnabled($profile) ? $profile : null;
        }

        if (! is_string($profileId) || $profileId === '') {
            return null;
        }

        $profile = AdminCalendarAccessProfileModel::query()->find($profileId);

        return $profile instanceof AdminCalendarAccessProfileModel && $this->profileIsEnabled($profile)
            ? $profile
            : null;
    }

    public function setAccountProfile(string $accountId, ?string $profileCode): ?AdminCalendarAccessProfileModel
    {
        if (! $this->schema->hasColumn('calendar_accounts', 'calendar_access_profile_id') || ! $this->schema->hasTable('admin_calendar_access_profiles')) {
            throw new RuntimeException('Calendar account access fields are not migrated.');
        }

        $account = CalendarAccountModel::query()->find($accountId);

        if (! $account instanceof CalendarAccountModel) {
            throw new InvalidArgumentException('Calendar account not found.');
        }

        if ($profileCode === null || trim($profileCode) === '') {
            $account->forceFill(['calendar_access_profile_id' => null])->save();

            return null;
        }

        $profile = $this->calendarProfileQuery()
            ->where('code', trim($profileCode))
            ->when(
                $this->schema->hasColumn('admin_calendar_access_profiles', 'disabled_at'),
                static fn (Builder $query): Builder => $query->whereNull('disabled_at'),
            )
            ->first();

        if (! $profile instanceof AdminCalendarAccessProfileModel) {
            throw new InvalidArgumentException('Calendar access profile not found.');
        }

        $account->forceFill(['calendar_access_profile_id' => $profile->id])->save();

        return $profile;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createProfile(array $attributes): AdminCalendarAccessProfileModel
    {
        if (! $this->schema->hasTable('admin_calendar_access_profiles')) {
            throw new RuntimeException('Calendar account access profiles are not migrated.');
        }

        $profile = new AdminCalendarAccessProfileModel();
        $profile->forceFill($this->profileAttributes($attributes))->save();

        return $profile->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateProfile(string $profileId, array $attributes): AdminCalendarAccessProfileModel
    {
        if (! $this->schema->hasTable('admin_calendar_access_profiles')) {
            throw new RuntimeException('Calendar account access profiles are not migrated.');
        }

        $profile = $this->calendarProfileQuery()
            ->where('id', $profileId)
            ->first();

        if (! $profile instanceof AdminCalendarAccessProfileModel) {
            throw new InvalidArgumentException('Calendar access profile not found.');
        }

        $profile->forceFill($this->profileAttributes($attributes, $profile))->save();

        return $profile->refresh();
    }

    public function profileIsEnabled(AdminCalendarAccessProfileModel $profile): bool
    {
        return ! $this->schema->hasColumn('admin_calendar_access_profiles', 'disabled_at')
            || $profile->getAttribute('disabled_at') === null;
    }

    public function profileAssignedAccountsCount(string $profileId): int
    {
        if (! $this->schema->hasTable('calendar_accounts') || ! $this->schema->hasColumn('calendar_accounts', 'calendar_access_profile_id')) {
            return 0;
        }

        if (array_key_exists($profileId, $this->assignedAccountsCountCache)) {
            return $this->assignedAccountsCountCache[$profileId];
        }

        return $this->assignedAccountsCountCache[$profileId] = CalendarAccountModel::query()
            ->where('calendar_access_profile_id', $profileId)
            ->count();
    }

    /**
     * @return Builder<AdminCalendarAccessProfileModel>
     */
    public function calendarProfileQuery(): Builder
    {
        return AdminCalendarAccessProfileModel::query()
            ->whereNotIn('code', self::TECHNICAL_ROLE_CODES)
            ->where('code', 'not like', 'platform_%');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function profileAttributes(array $attributes, ?AdminCalendarAccessProfileModel $current = null): array
    {
        $enabled = array_key_exists('enabled', $attributes)
            ? (bool) $attributes['enabled']
            : ($current instanceof AdminCalendarAccessProfileModel ? $this->profileIsEnabled($current) : true);

        if (! $enabled && $current instanceof AdminCalendarAccessProfileModel && $this->profileAssignedAccountsCount((string) $current->id) > 0) {
            throw ValidationException::withMessages([
                'enabled' => ['Calendar access profile cannot be disabled while assigned to calendar accounts.'],
            ]);
        }

        $values = [
            'code' => trim((string) $attributes['code']),
            'name' => trim((string) $attributes['name']),
            'description' => trim((string) ($attributes['description'] ?? '')),
            'can_read_own' => (bool) $attributes['can_read_own'],
            'can_write_own' => (bool) $attributes['can_write_own'],
            'can_read_team' => (bool) $attributes['can_read_team'],
            'can_write_team' => (bool) $attributes['can_write_team'],
            'can_read_sector' => (bool) $attributes['can_read_sector'],
            'can_write_sector' => (bool) $attributes['can_write_sector'],
            'can_read_all' => (bool) $attributes['can_read_all'],
            'can_write_all' => (bool) $attributes['can_write_all'],
        ];

        if ($this->schema->hasColumn('admin_calendar_access_profiles', 'disabled_at')) {
            $values['disabled_at'] = $enabled ? null : now();
        }

        return $values;
    }
}
