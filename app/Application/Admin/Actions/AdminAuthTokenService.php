<?php

namespace App\Application\Admin\Actions;

use App\Application\Admin\DTOs\AdminActor;
use App\Application\Admin\DTOs\AdminEntraJwtClaims;
use App\Domain\Admin\Policies\AdminPermissionCatalog;
use App\Infrastructure\Persistence\Models\AdminRoleModel;
use App\Infrastructure\Persistence\Models\AdminRolePermissionModel;
use App\Infrastructure\Persistence\Models\AdminSessionModel;
use App\Infrastructure\Persistence\Models\AdminCalendarAccessProfileModel;
use App\Infrastructure\Persistence\Models\AdminUserCalendarAccessModel;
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

        $user = AdminUserModel::query()
            ->where('entra_object_id', $claims->objectId)
            ->orWhere('email', mb_strtolower($claims->email))
            ->with(['roles.permissions'])
            ->first();

        if (! $user instanceof AdminUserModel) {
            if (! $this->canAutoProvision($claims)) {
                $denial = $this->autoProvisionDenial($claims);
                $this->audit->record(
                    $request,
                    $denial['operation'],
                    'blocked',
                    'admin_user',
                    null,
                    $denial['code'],
                    $denial['message'],
                    [
                        'email' => $claims->email,
                        'entra_object_id' => $claims->objectId,
                    ],
                );

                return null;
            }

            $user = $this->autoProvisionUser($claims);
            $this->audit->record($request, 'admin_user_auto_provisioned', 'success', 'admin_user', (string) $user->id, metadata: [
                'email' => $user->email,
                'entra_object_id' => $claims->objectId,
                'calendar_account_id' => $user->getAttribute('calendar_account_id'),
                'calendar_access_profile' => (string) config('admin.auth.auto_provision_default_calendar_profile', 'own_read_only'),
            ]);
        }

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
        $this->linkCalendarAccountOnLogin($user, $claims, $request);

        $session = $this->issueSession($user->fresh(['roles.permissions']), $request);
        $this->audit->record($request, 'admin_entra_login_success', 'success', 'admin_user', (string) $user->id, metadata: [
            'email' => $user->email,
            'entra_object_id' => $claims->objectId,
            'entra_tenant_id' => $claims->tenantId,
        ]);

        return $session;
    }

    public function actorFromToken(string $token, ?Request $request = null): ?AdminActor
    {
        $this->assertAuthEnabled();

        $session = AdminSessionModel::query()
            ->with(['user.roles.permissions'])
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $session instanceof AdminSessionModel || ! $session->user instanceof AdminUserModel) {
            return null;
        }

        $user = $session->user;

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
            ->with(['user.roles.permissions'])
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

            $newSession = $this->issueSession($user, $request);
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

    private function issueSession(AdminUserModel $user, ?Request $request): array
    {
        $this->syncDefaultRoles();
        $user = $user->fresh(['roles.permissions']);
        $token = bin2hex(random_bytes(48));
        $expiresAt = now()->addMinutes($this->ttlMinutes());

        AdminSessionModel::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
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
            'user' => $this->actorFromUser($user)->toArray(),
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

    private function actorFromUser(AdminUserModel $user): AdminActor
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
            is_string($user->calendar_account_id ?? null) ? (string) $user->calendar_account_id : null,
        );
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

    private function canAutoProvision(AdminEntraJwtClaims $claims): bool
    {
        return $this->canAutoProvisionBootstrapUser($claims)
            || $this->autoProvisionPolicyAllows($claims);
    }

    private function canAutoProvisionBootstrapUser(AdminEntraJwtClaims $claims): bool
    {
        return (bool) config('admin.auth.bootstrap_enabled', true)
            && trim((string) config('admin.auth.bootstrap_email')) !== ''
            && hash_equals(Str::lower((string) config('admin.auth.bootstrap_email')), Str::lower($claims->email));
    }

    private function autoProvisionUser(AdminEntraJwtClaims $claims): AdminUserModel
    {
        if ($this->canAutoProvisionBootstrapUser($claims)) {
            return $this->ensureBootstrapUser($claims->email, $claims->name, $claims);
        }

        $account = $this->calendarAccountForClaims($claims);

        if (! $this->autoProvisionPolicyAllows($claims) || ((bool) config('admin.auth.auto_provision_require_calendar_account', true) && ! $account instanceof CalendarAccountModel)) {
            throw new RuntimeException('Admin Entra auto-provisioning is not available for this user.');
        }

        $role = (string) config('admin.auth.auto_provision_default_role', 'operations_viewer');
        $profileCode = (string) config('admin.auth.auto_provision_default_calendar_profile', 'own_read_only');

        return DB::transaction(function () use ($claims, $role, $account, $profileCode): AdminUserModel {
            $user = $this->bootstrapUser($claims->email, $claims->name, $claims->objectId, $role);

            if ($account instanceof CalendarAccountModel && Schema::hasColumn('admin_users', 'calendar_account_id')) {
                $user->forceFill(['calendar_account_id' => $account->getAttribute('id')])->save();
            }

            $this->assignUserCalendarProfile($user, $profileCode);

            return $user->fresh(['roles.permissions']);
        });
    }

    private function autoProvisionPolicyAllows(AdminEntraJwtClaims $claims): bool
    {
        if (! (bool) config('admin.auth.auto_provision_enabled', false)) {
            return false;
        }

        $domains = array_values(array_filter(array_map(
            static fn (string $domain): string => Str::lower(trim($domain)),
            (array) config('admin.auth.auto_provision_allowed_domains', []),
        )));

        if ($domains !== []) {
            $emailDomain = Str::lower((string) Str::after($claims->email, '@'));

            if (! in_array($emailDomain, $domains, true)) {
                return false;
            }
        }

        $allowedGroups = array_values(array_filter(array_map('strval', (array) config('admin.auth.auto_provision_allowed_group_ids', []))));

        if ($allowedGroups !== []) {
            $claimGroups = array_values(array_filter(array_map('strval', (array) ($claims->rawClaims['groups'] ?? []))));

            if (array_intersect($allowedGroups, $claimGroups) === []) {
                return false;
            }
        }

        if ((bool) config('admin.auth.auto_provision_require_calendar_account', true) && ! $this->calendarAccountForClaims($claims) instanceof CalendarAccountModel) {
            return false;
        }

        return true;
    }

    /**
     * @return array{operation: string, code: string, message: string}
     */
    private function autoProvisionDenial(AdminEntraJwtClaims $claims): array
    {
        if (! (bool) config('admin.auth.auto_provision_enabled', false)) {
            return [
                'operation' => 'admin_user_login_denied_no_policy',
                'code' => 'ADMIN_ENTRA_AUTO_PROVISION_DISABLED',
                'message' => 'Admin Entra auto-provisioning is disabled and the user is not registered.',
            ];
        }

        $domains = array_values(array_filter(array_map(
            static fn (string $domain): string => Str::lower(trim($domain)),
            (array) config('admin.auth.auto_provision_allowed_domains', []),
        )));

        if ($domains !== []) {
            $emailDomain = Str::lower((string) Str::after($claims->email, '@'));

            if (! in_array($emailDomain, $domains, true)) {
                return [
                    'operation' => 'admin_user_login_denied_no_policy',
                    'code' => 'ADMIN_ENTRA_AUTO_PROVISION_DOMAIN_DENIED',
                    'message' => 'Admin Entra auto-provisioning policy denied the email domain.',
                ];
            }
        }

        $allowedGroups = array_values(array_filter(array_map('strval', (array) config('admin.auth.auto_provision_allowed_group_ids', []))));

        if ($allowedGroups !== []) {
            $claimGroups = array_values(array_filter(array_map('strval', (array) ($claims->rawClaims['groups'] ?? []))));

            if (array_intersect($allowedGroups, $claimGroups) === []) {
                return [
                    'operation' => 'admin_user_login_denied_no_policy',
                    'code' => 'ADMIN_ENTRA_AUTO_PROVISION_GROUP_DENIED',
                    'message' => 'Admin Entra auto-provisioning policy denied the user groups.',
                ];
            }
        }

        if ((bool) config('admin.auth.auto_provision_require_calendar_account', true) && ! $this->calendarAccountForClaims($claims) instanceof CalendarAccountModel) {
            return [
                'operation' => 'admin_user_login_denied_no_calendar_account',
                'code' => 'ADMIN_ENTRA_AUTO_PROVISION_NO_CALENDAR_ACCOUNT',
                'message' => 'Admin Entra auto-provisioning requires an enabled calendar_account with owner_email matching the user.',
            ];
        }

        return [
            'operation' => 'admin_user_login_denied_no_policy',
            'code' => 'ADMIN_ENTRA_AUTO_PROVISION_POLICY_DENIED',
            'message' => 'Admin Entra auto-provisioning policy denied the user.',
        ];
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

    private function linkCalendarAccountOnLogin(AdminUserModel $user, AdminEntraJwtClaims $claims, Request $request): void
    {
        if (! Schema::hasColumn('admin_users', 'calendar_account_id') || $user->calendar_account_id !== null) {
            return;
        }

        $account = $this->calendarAccountForClaims($claims);

        if (! $account instanceof CalendarAccountModel) {
            return;
        }

        try {
            $user->forceFill(['calendar_account_id' => $account->getAttribute('id')])->save();
            $this->audit->record($request, 'admin_user_linked_calendar_account', 'success', 'admin_user', (string) $user->id, metadata: [
                'calendar_account_id' => $account->getAttribute('id'),
                'owner_email' => $account->getAttribute('owner_email'),
            ]);
        } catch (\Throwable) {
            $this->audit->record($request, 'admin_user_link_calendar_account_skipped', 'blocked', 'admin_user', (string) $user->id, 'ADMIN_CALENDAR_ACCOUNT_ALREADY_LINKED', 'Calendar account is already linked to another admin user.', [
                'calendar_account_id' => $account->getAttribute('id'),
            ]);
        }
    }

    private function assignUserCalendarProfile(AdminUserModel $user, string $profileCode): void
    {
        if (! Schema::hasTable('admin_user_calendar_access') || ! Schema::hasTable('admin_calendar_access_profiles')) {
            return;
        }

        $profile = AdminCalendarAccessProfileModel::query()->where('code', $profileCode)->first();

        if (! $profile instanceof AdminCalendarAccessProfileModel) {
            return;
        }

        AdminUserCalendarAccessModel::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'id' => (string) (AdminUserCalendarAccessModel::query()->where('user_id', $user->id)->value('id') ?: Str::uuid()),
                'profile_id' => $profile->id,
                'updated_at' => now(),
            ],
        );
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
