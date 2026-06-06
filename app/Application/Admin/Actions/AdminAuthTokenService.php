<?php

namespace App\Application\Admin\Actions;

use App\Application\Admin\DTOs\AdminActor;
use App\Application\Admin\DTOs\AdminEntraJwtClaims;
use App\Application\Admin\Exceptions\AdminPanelAccessDeniedException;
use App\Domain\Admin\Policies\AdminPermissionCatalog;
use App\Infrastructure\Persistence\Models\AdminRoleModel;
use App\Infrastructure\Persistence\Models\AdminRolePermissionModel;
use App\Infrastructure\Persistence\Models\AdminSessionModel;
use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Infrastructure\Security\AdminEntraJwtValidator;
use App\Infrastructure\Security\EntraJwtValidationException;
use App\Support\Utils\OperationalDateTimeFormatter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

final class AdminAuthTokenService
{
    public function __construct(
        private readonly AdminEntraJwtValidator $entraValidator,
        private readonly AdminSecurityAuditService $audit,
        private readonly OperationalDateTimeFormatter $dateTimeFormatter,
        private readonly AdminCalendarAccessService $calendarAccess,
    ) {
    }

    public function attemptLogin(string $email, string $password, ?Request $request = null): ?array
    {
        $this->assertAuthEnabled();

        $normalizedEmail = mb_strtolower(trim($email));

        if ((bool) config('admin.auth.bootstrap_enabled', true)
            && trim((string) config('admin.auth.bootstrap_email')) !== ''
            && trim((string) config('admin.auth.bootstrap_password_hash')) !== ''
            && hash_equals(Str::lower((string) config('admin.auth.bootstrap_email')), Str::lower($email))
            && Hash::check($password, (string) config('admin.auth.bootstrap_password_hash'))) {
            $expectedEmail = (string) config('admin.auth.bootstrap_email');
            $expectedHash = (string) config('admin.auth.bootstrap_password_hash');
            $user = $this->ensureBootstrapUser($expectedEmail, (string) config('admin.auth.bootstrap_name', 'Calendar Admin'));

            if (trim((string) $user->password_hash) === '') {
                $user->forceFill([
                    'password_hash' => $expectedHash,
                    'password_changed_at' => now(),
                    'must_change_password' => false,
                    'failed_login_attempts' => 0,
                    'locked_until' => null,
                ])->save();
                $user = $user->fresh(['roles.permissions']);
            }

            $session = $this->issueSession($user, $request);
            $this->auditIfRequest($request, 'admin_login_success', 'success', 'admin_user', $user->id, metadata: ['email' => $user->email, 'auth_mode' => 'bootstrap']);

            return $session;
        }

        $user = AdminUserModel::query()
            ->where('email', $normalizedEmail)
            ->with(['roles.permissions'])
            ->first();

        if ($user instanceof AdminUserModel && trim((string) $user->password_hash) !== '') {
            return $this->attemptLocalUserLogin($user, $password, $request);
        }

        if (! (bool) config('admin.auth.bootstrap_enabled', true)) {
            $this->auditIfRequest($request, 'admin_login_failed', 'failed', 'admin_user', null, 'ADMIN_LOCAL_USER_NOT_CONFIGURED', 'Local admin user has no password and bootstrap login is disabled.', ['email' => $normalizedEmail]);

            return null;
        }

        $this->assertBootstrapConfigured();

        $expectedEmail = (string) config('admin.auth.bootstrap_email');
        $expectedHash = (string) config('admin.auth.bootstrap_password_hash');

        if (! hash_equals(Str::lower($expectedEmail), Str::lower($email)) || ! Hash::check($password, $expectedHash)) {
            $this->auditIfRequest($request, 'admin_login_failed', 'failed', 'admin_user', null, 'ADMIN_INVALID_CREDENTIALS', 'Invalid bootstrap credentials.', ['email' => $normalizedEmail]);

            return null;
        }

        $user = $this->ensureBootstrapUser($expectedEmail, (string) config('admin.auth.bootstrap_name', 'Calendar Admin'));
        if (trim((string) $user->password_hash) === '') {
            $user->forceFill([
                'password_hash' => $expectedHash,
                'password_changed_at' => now(),
                'must_change_password' => false,
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();
            $user = $user->fresh(['roles.permissions']);
        }
        $session = $this->issueSession($user, $request);
        $this->auditIfRequest($request, 'admin_login_success', 'success', 'admin_user', $user->id, metadata: ['email' => $user->email, 'auth_mode' => 'bootstrap']);

        return $session;
    }

    public function attemptEntraLogin(string $accessToken, Request $request): ?array
    {
        $this->assertAuthEnabled();

        try {
            $claims = $this->entraValidator->validate($accessToken);
        } catch (EntraJwtValidationException $exception) {
            $this->audit->record($request, 'admin_entra_login_failed', 'failed', 'admin_user', null, $exception->errorCode, $exception->getMessage(), [
                'failure_type' => $exception->failureType,
            ]);

            throw $exception;
        }

        if (hash_equals(Str::lower((string) config('admin.auth.bootstrap_email', '')), Str::lower($claims->email))) {
            $user = $this->ensureBootstrapUser(
                (string) config('admin.auth.bootstrap_email'),
                (string) config('admin.auth.bootstrap_name', 'Calendar Admin'),
            );
        } else {
            $user = AdminUserModel::query()
            ->where('entra_object_id', $claims->objectId)
            ->orWhere('email', mb_strtolower($claims->email))
            ->with(['roles.permissions'])
            ->first();
        }

        if ($user instanceof AdminUserModel && $this->isTechnicalAdminUser($user)) {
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

            $session = $this->issueSession($user->fresh(['roles.permissions']), $request, authMode: 'entra_technical_admin');
            $this->audit->record($request, 'admin_entra_login_success', 'success', 'admin_user', (string) $user->id, metadata: [
                'email' => $user->email,
                'entra_object_id' => $claims->objectId,
                'entra_tenant_id' => $claims->tenantId,
                'auth_mode' => 'entra_technical_admin',
            ]);

            return $session;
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
            'last_panel_login_at' => now(),
        ])->save();

        $sessionOwner = $this->ensureBootstrapUser(
            (string) config('admin.auth.bootstrap_email', 'admin@local'),
            (string) config('admin.auth.bootstrap_name', 'Calendar Bootstrap'),
        );
        $session = $this->issueSession($sessionOwner, $request, $account, 'entra_calendar_account');
        $this->audit->record($request, 'admin_entra_login_success', 'success', 'calendar_account', (string) $account->id, metadata: [
            'email' => $account->owner_email,
            'entra_object_id' => $claims->objectId,
            'entra_tenant_id' => $claims->tenantId,
            'auth_mode' => 'entra_calendar_account',
        ]);

        return $session;
    }

    public function actorFromToken(string $token, ?Request $request = null): ?AdminActor
    {
        $this->assertAuthEnabled();

        $session = AdminSessionModel::query()
            ->with(['user.roles.permissions', 'calendarAccount.accessProfile'])
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $session instanceof AdminSessionModel || ! $session->user instanceof AdminUserModel) {
            return null;
        }

        if ((string) $session->getAttribute('auth_mode') === 'entra_calendar_account') {
            $account = $session->calendarAccount;

            if (! $this->calendarAccountSessionIsValid($account)) {
                $this->revokeSession($session);
                return null;
            }

            $session->forceFill(['last_seen_at' => now()])->save();
            $request?->attributes->set('admin_session_id', $session->id);

            return $this->actorFromCalendarAccount($account);
        }

        $user = $session->user;

        if ((string) $session->getAttribute('auth_mode') === 'entra_calendar_account') {
            if (! $this->calendarAccountSessionIsValid($session->calendarAccount)) {
                $this->revokeSession($session);

                return null;
            }
        }

        if ((string) $user->status !== 'active' || $user->disabled_at !== null) {
            return null;
        }

        $session->forceFill(['last_seen_at' => now()])->save();
        $request?->attributes->set('admin_session_id', $session->id);

        return $this->actorFromUser($user);
    }

    public function refresh(string $token, Request $request): ?array
    {
        $this->assertAuthEnabled();

        $graceMinutes = max(0, (int) config('admin.auth.session_refresh_grace_minutes', 15));
        $session = AdminSessionModel::query()
            ->with(['user.roles.permissions', 'calendarAccount.accessProfile'])
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now()->subMinutes($graceMinutes))
            ->first();

        if (! $session instanceof AdminSessionModel || ! $session->user instanceof AdminUserModel) {
            return null;
        }

        $user = $session->user;

        if ((string) $user->status !== 'active' || $user->disabled_at !== null) {
            return null;
        }

        return DB::transaction(function () use ($session, $user, $request): array {
            $session->forceFill([
                'revoked_at' => now(),
                'last_seen_at' => now(),
            ])->save();

            $newSession = $this->issueSession(
                $user,
                $request,
                $session->calendarAccount instanceof CalendarAccountModel ? $session->calendarAccount : null,
                (string) ($session->getAttribute('auth_mode') ?: 'local_bootstrap'),
            );
            $this->audit->record($request, 'admin_session_refreshed', 'success', 'admin_session', (string) $session->id, metadata: [
                'admin_user_id' => $user->id,
            ]);

            return $newSession;
        });
    }

    public function revoke(string $token, Request $request): bool
    {
        $session = AdminSessionModel::query()
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->first();

        if (! $session instanceof AdminSessionModel) {
            return false;
        }

        $session->forceFill(['revoked_at' => now()])->save();
        $this->audit->record($request, 'admin_logout', 'success', 'admin_session', (string) $session->id);

        return true;
    }

    public function revokeSessionById(string $sessionId, Request $request): bool
    {
        $session = AdminSessionModel::query()
            ->where('id', $sessionId)
            ->whereNull('revoked_at')
            ->first();

        if (! $session instanceof AdminSessionModel) {
            return false;
        }

        $session->forceFill(['revoked_at' => now()])->save();
        $this->audit->record($request, 'admin_session_revoked', 'success', 'admin_session', (string) $session->id, metadata: [
            'revoked_admin_user_id' => $session->user_id,
        ]);

        return true;
    }

    /**
     * @throws ValidationException
     */
    public function changePassword(AdminActor $actor, string $currentPassword, string $newPassword, Request $request): array
    {
        $user = AdminUserModel::query()
            ->with(['roles.permissions'])
            ->find($actor->id);

        if (! $user instanceof AdminUserModel || trim((string) $user->password_hash) === '') {
            throw ValidationException::withMessages([
                'current_password' => ['Usuario administrativo local nao possui senha configurada.'],
            ]);
        }

        if (! Hash::check($currentPassword, (string) $user->password_hash)) {
            $this->audit->record($request, 'admin_password_change_failed', 'failed', 'admin_user', (string) $user->id, 'ADMIN_CURRENT_PASSWORD_INVALID', 'Current admin password is invalid.', [
                'email' => $user->email,
            ]);

            throw ValidationException::withMessages([
                'current_password' => ['Senha atual invalida.'],
            ]);
        }

        if (Hash::check($newPassword, (string) $user->password_hash)) {
            throw ValidationException::withMessages([
                'new_password' => ['A nova senha nao pode ser igual a senha atual.'],
            ]);
        }

        $this->validatePasswordPolicy($user, $newPassword);

        DB::transaction(function () use ($user, $newPassword, $request): void {
            $currentSessionId = (string) $request->attributes->get('admin_session_id');
            $user->forceFill([
                'password_hash' => Hash::make($newPassword),
                'password_changed_at' => now(),
                'must_change_password' => false,
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();

            AdminSessionModel::query()
                ->where('user_id', $user->id)
                ->whereNull('revoked_at')
                ->when($currentSessionId !== '', static fn ($query) => $query->where('id', '<>', $currentSessionId))
                ->update([
                    'revoked_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->audit->record($request, 'admin_password_changed', 'success', 'admin_user', (string) $user->id, metadata: [
                'email' => $user->email,
                'other_sessions_revoked' => true,
            ]);
        });

        return [
            'user' => $this->actorFromUser($user->fresh(['roles.permissions']))->toArray(),
        ];
    }


    public function syncDefaultRoles(): int
    {
        $count = 0;

        DB::transaction(function () use (&$count): void {
            foreach (AdminPermissionCatalog::defaultRoles() as $name => $definition) {
                $role = AdminRoleModel::query()->updateOrCreate(
                    ['name' => $name],
                    [
                        'display_name' => $definition['display_name'],
                        'description' => $definition['description'],
                    ],
                );

                AdminRolePermissionModel::query()->where('role_id', $role->id)->delete();

                foreach ($definition['permissions'] as $permission) {
                    AdminRolePermissionModel::query()->create([
                        'id' => (string) Str::uuid(),
                        'role_id' => $role->id,
                        'permission' => $permission,
                        'created_at' => now(),
                    ]);
                }

                $count++;
            }
        });

        return $count;
    }

    public function bootstrapUser(string $email, string $name, ?string $entraObjectId, string $role, ?string $password = null, bool $active = true, bool $mustChangePassword = false): AdminUserModel
    {
        $this->syncDefaultRoles();

        return DB::transaction(function () use ($email, $name, $entraObjectId, $role, $password, $active, $mustChangePassword): AdminUserModel {
            $attributes = [
                'entra_object_id' => $entraObjectId ?: null,
                'entra_tenant_id' => (string) config('admin.entra.tenant_id') ?: null,
                'name' => $name,
                'status' => $active ? 'active' : 'disabled',
                'disabled_at' => $active ? null : now(),
                'must_change_password' => $mustChangePassword,
            ];

            if ($password !== null && $password !== '') {
                $attributes['password_hash'] = Hash::make($password);
                $attributes['password_changed_at'] = now();
                $attributes['failed_login_attempts'] = 0;
                $attributes['locked_until'] = null;
            }

            $user = AdminUserModel::query()->updateOrCreate(
                ['email' => mb_strtolower($email)],
                $attributes,
            );

            $roleModel = AdminRoleModel::query()->firstOrCreate(
                ['name' => $role],
                [
                    'id' => (string) Str::uuid(),
                    'display_name' => $role,
                    'description' => 'Custom administrative role without default permissions.',
                ],
            );
            $user->roles()->syncWithoutDetaching([$roleModel->id => ['id' => (string) Str::uuid(), 'created_at' => now()]]);

            return $user->fresh(['roles.permissions']);
        });
    }

    private function issueSession(
        AdminUserModel $user,
        ?Request $request,
        ?CalendarAccountModel $calendarAccount = null,
        string $authMode = 'local_bootstrap',
    ): array
    {
        $this->syncDefaultRoles();
        $user = $user->fresh(['roles.permissions']);
        $token = bin2hex(random_bytes(48));
        $expiresAt = now()->addMinutes($this->ttlMinutes());

        AdminSessionModel::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'calendar_account_id' => $calendarAccount?->getAttribute('id'),
            'auth_mode' => $authMode,
            'token_hash' => hash('sha256', $token),
            'issued_at' => now(),
            'expires_at' => $expiresAt,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'token' => $token,
            'expires_at' => $this->dateTimeFormatter->format($expiresAt),
            'user' => ($calendarAccount instanceof CalendarAccountModel && $authMode === 'entra_calendar_account'
                ? $this->actorFromCalendarAccount($calendarAccount)
                : $this->actorFromUser($user, $authMode))->toArray(),
        ];
    }

    private function attemptLocalUserLogin(AdminUserModel $user, string $password, ?Request $request): ?array
    {
        if ((string) $user->status !== 'active' || $user->disabled_at !== null) {
            $this->auditIfRequest($request, 'admin_login_failed', 'failed', 'admin_user', (string) $user->id, 'ADMIN_USER_DISABLED', 'Admin user is disabled.', ['email' => $user->email]);

            return null;
        }

        if ($user->locked_until !== null && $user->locked_until->isFuture()) {
            $this->auditIfRequest($request, 'admin_login_failed', 'failed', 'admin_user', (string) $user->id, 'ADMIN_USER_LOCKED', 'Admin user is temporarily locked.', ['email' => $user->email]);

            return null;
        }

        if (! Hash::check($password, (string) $user->password_hash)) {
            $attempts = ((int) $user->failed_login_attempts) + 1;
            $user->forceFill([
                'failed_login_attempts' => $attempts,
                'locked_until' => $attempts >= 5 ? now()->addMinutes(15) : null,
            ])->save();

            $this->auditIfRequest($request, 'admin_login_failed', 'failed', 'admin_user', (string) $user->id, 'ADMIN_INVALID_CREDENTIALS', 'Invalid local admin credentials.', ['email' => $user->email]);

            return null;
        }

        $user->forceFill([
            'last_login_at' => now(),
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();

        $session = $this->issueSession($user->fresh(['roles.permissions']), $request);
        $this->auditIfRequest($request, 'admin_login_success', 'success', 'admin_user', (string) $user->id, metadata: ['email' => $user->email, 'auth_mode' => 'local']);

        return $session;
    }

    private function ensureBootstrapUser(string $email, string $name, ?AdminEntraJwtClaims $claims = null): AdminUserModel
    {
        $roles = array_values(array_map('strval', (array) config('admin.auth.bootstrap_roles', ['platform_admin'])));
        $primaryRole = $roles[0] ?? 'platform_admin';
        $user = $this->bootstrapUser($email, $name, $claims?->objectId, $primaryRole);

        if (count($roles) > 1) {
            $roleModels = AdminRoleModel::query()->whereIn('name', $roles)->get();
            $sync = [];

            foreach ($roleModels as $roleModel) {
                $sync[$roleModel->id] = ['id' => (string) Str::uuid(), 'created_at' => now()];
            }

            $user->roles()->sync($sync);
            $user = $user->fresh(['roles.permissions']);
        }

        if ($claims !== null) {
            $user->forceFill([
                'entra_object_id' => $claims->objectId,
                'entra_tenant_id' => $claims->tenantId,
            ])->save();
        }

        return $user->fresh(['roles.permissions']);
    }

    private function actorFromUser(AdminUserModel $user, string $authMode = 'local_bootstrap'): AdminActor
    {
        $roles = $user->roles->pluck('name')->map(static fn ($role): string => (string) $role)->values()->all();
        $permissions = $user->roles
            ->flatMap(fn (AdminRoleModel $role) => $role->permissions->pluck('permission'))
            ->map(static fn ($permission): string => (string) $permission)
            ->unique()
            ->values()
            ->all();

        if ($permissions === []) {
            $permissions = AdminPermissionCatalog::permissionsForRoles($roles);
        }

        $catalogOrder = array_flip(AdminPermissionCatalog::all());
        usort($permissions, static fn (string $left, string $right): int => ($catalogOrder[$left] ?? 999) <=> ($catalogOrder[$right] ?? 999));

        return new AdminActor(
            (string) $user->id,
            (string) $user->email,
            (string) $user->name,
            $roles,
            $permissions,
            (bool) $user->must_change_password,
            null,
            $authMode,
            null,
        );
    }

    private function actorFromCalendarAccount(CalendarAccountModel $account): AdminActor
    {
        $profile = $this->calendarAccess->profileForAccount($account);
        $permissions = $this->calendarAccess->adminPermissionsForProfile($profile);
        $catalogOrder = array_flip(AdminPermissionCatalog::all());
        usort($permissions, static fn (string $left, string $right): int => ($catalogOrder[$left] ?? 999) <=> ($catalogOrder[$right] ?? 999));

        return new AdminActor(
            (string) $account->id,
            (string) $account->owner_email,
            (string) ($account->display_name ?: $account->owner_email),
            ['calendar_account'],
            $permissions,
            false,
            (string) $account->id,
            'entra_calendar_account',
            $profile instanceof AdminCalendarAccessProfileModel ? (string) $profile->code : null,
        );
    }

    private function isTechnicalAdminUser(AdminUserModel $user): bool
    {
        return $user->roles->contains(static fn (AdminRoleModel $role): bool => (string) $role->name === 'platform_admin');
    }

    /**
     * @throws ValidationException
     */
    private function validatePasswordPolicy(AdminUserModel $user, string $password): void
    {
        $validator = Validator::make(
            ['new_password' => $password],
            [
                'new_password' => [
                    'required',
                    'string',
                    'min:12',
                    'regex:/[A-Z]/',
                    'regex:/[a-z]/',
                    'regex:/[0-9]/',
                    'regex:/[^A-Za-z0-9]/',
                ],
            ],
            [
                'new_password.min' => 'A nova senha deve ter pelo menos 12 caracteres.',
                'new_password.regex' => 'A nova senha deve conter letra maiuscula, letra minuscula, numero e caractere especial.',
            ],
        );

        $validator->after(function ($validator) use ($user, $password): void {
            $lowerPassword = mb_strtolower($password);
            $email = mb_strtolower((string) $user->email);
            $nameParts = array_values(array_filter(preg_split('/\s+/', mb_strtolower((string) $user->name)) ?: []));

            if ($email !== '' && str_contains($lowerPassword, $email)) {
                $validator->errors()->add('new_password', 'A nova senha nao pode conter o email do usuario.');
            }

            foreach ($nameParts as $part) {
                if (mb_strlen($part) >= 4 && str_contains($lowerPassword, $part)) {
                    $validator->errors()->add('new_password', 'A nova senha nao pode conter partes do nome do usuario.');
                    break;
                }
            }
        });

        $validator->validate();
    }

    private function calendarAccountForClaims(AdminEntraJwtClaims $claims): ?CalendarAccountModel
    {
        if (! Schema::hasTable('calendar_accounts')) {
            return null;
        }

        $account = CalendarAccountModel::query()
            ->whereRaw('lower(owner_email) = ?', [Str::lower($claims->email)])
            ->where('sync_enabled', true)
            ->first();

        return $account instanceof CalendarAccountModel ? $account : null;
    }

    private function calendarAccountSessionIsValid(mixed $account): bool
    {
        return $account instanceof CalendarAccountModel
            && (bool) $account->getAttribute('panel_access_enabled')
            && (string) ($account->getAttribute('panel_access_status') ?: 'active') === 'active'
            && $this->calendarAccess->profileForAccount($account) instanceof AdminCalendarAccessProfileModel;
    }

    private function revokeSession(AdminSessionModel $session): void
    {
        $session->forceFill([
            'revoked_at' => now(),
            'last_seen_at' => now(),
        ])->save();
    }

    private function assertAuthEnabled(): void
    {
        if (! config('admin.auth.enabled', true)) {
            throw new RuntimeException('Admin authentication is disabled by configuration.');
        }
    }

    private function assertBootstrapConfigured(): void
    {
        foreach (['bootstrap_email', 'bootstrap_password_hash'] as $key) {
            if (trim((string) config("admin.auth.{$key}")) === '') {
                throw new RuntimeException("Admin bootstrap authentication is missing {$key}.");
            }
        }
    }

    private function ttlMinutes(): int
    {
        return max(5, (int) config('admin.auth.session_ttl_minutes', config('admin.auth.token_ttl_minutes', 480)));
    }

    private function auditIfRequest(?Request $request, string $operation, string $status, ?string $entityType = null, ?string $entityId = null, ?string $errorCode = null, ?string $errorMessage = null, array $metadata = []): void
    {
        if ($request !== null) {
            $this->audit->record($request, $operation, $status, $entityType, $entityId, $errorCode, $errorMessage, $metadata);
        }
    }
}
