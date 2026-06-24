<?php

namespace App\Application\Admin\Support\Auth;

use App\Application\Admin\Actions\AdminSecurityAuditService;
use App\Application\Admin\DTOs\AdminActor;
use App\Infrastructure\Persistence\Models\AdminSessionModel;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use App\Infrastructure\Persistence\Models\CalendarAccountModel;
use App\Support\Utils\OperationalDateTimeFormatter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AdminSessionService
{
    public function __construct(
        private readonly AdminSecurityAuditService $audit,
        private readonly OperationalDateTimeFormatter $dateTimeFormatter,
        private readonly AdminAuthActorFactory $actorFactory,
    ) {
    }

    public function issue(
        AdminUserModel $user,
        ?Request $request,
        ?CalendarAccountModel $calendarAccount = null,
        string $authMode = 'local_bootstrap',
    ): array {
        $user = $user->fresh(['roles.permissions']);
        $token = bin2hex(random_bytes(48));
        $expiresAt = now()->addMinutes($this->ttlMinutes());
        $calendarAccountId = $calendarAccount?->getAttribute('id');

        if ($calendarAccountId !== null && $authMode === 'entra_calendar_account') {
            AdminSessionModel::query()
                ->where('auth_mode', 'entra_calendar_account')
                ->where('calendar_account_id', $calendarAccountId)
                ->whereNull('revoked_at')
                ->update([
                    'revoked_at' => now(),
                    'last_seen_at' => now(),
                    'updated_at' => now(),
                ]);
        }

        AdminSessionModel::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'calendar_account_id' => $calendarAccountId,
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
                ? $this->actorFactory->fromCalendarAccount($calendarAccount)
                : $this->actorFactory->fromUser($user, $authMode))->toArray(),
        ];
    }

    public function actorFromToken(string $token, ?Request $request = null): ?AdminActor
    {
        $session = AdminSessionModel::query()
            ->with(['user.roles.permissions', 'calendarAccount.accessProfile'])
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $session instanceof AdminSessionModel || ! $session->user instanceof AdminUserModel) {
            return null;
        }

        $user = $session->user;

        if ((string) $session->getAttribute('auth_mode') === 'entra_calendar_account') {
            $account = $session->calendarAccount;

            if (! $this->actorFactory->calendarAccountSessionIsValid($account)) {
                $this->revokeSession($session);

                return null;
            }

            $this->touchSessionIfStale($session);
            $this->attachSessionAttributes($request, $session);

            return $this->actorFactory->fromCalendarAccount($account);
        }

        if (! $this->actorFactory->isBootstrapUser($user)) {
            $this->revokeSession($session);

            return null;
        }

        if ((string) $user->status !== 'active' || $user->disabled_at !== null) {
            return null;
        }

        $this->touchSessionIfStale($session);
        $this->attachSessionAttributes($request, $session);

        return $this->actorFactory->fromUser($user);
    }

    public function refresh(string $token, Request $request): ?array
    {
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

        if ((string) ($session->getAttribute('auth_mode') ?: '') === 'entra_calendar_account') {
            if (! $this->actorFactory->calendarAccountSessionIsValid($session->calendarAccount)) {
                $this->revokeSession($session);

                return null;
            }
        } elseif (! $this->actorFactory->isBootstrapUser($user)) {
            $this->revokeSession($session);

            return null;
        }

        if ((string) $user->status !== 'active' || $user->disabled_at !== null) {
            return null;
        }

        if (! $this->shouldRotateOnRefresh($session)) {
            return $this->sessionPayload($session, $user);
        }

        return DB::transaction(function () use ($session, $user, $request): array {
            $session->forceFill([
                'revoked_at' => now(),
                'last_seen_at' => now(),
            ])->save();

            $newSession = $this->issue(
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

    public function revokeSession(AdminSessionModel $session): void
    {
        $session->forceFill([
            'revoked_at' => now(),
            'last_seen_at' => now(),
        ])->save();
    }

    private function touchSessionIfStale(AdminSessionModel $session): void
    {
        $interval = max(0, (int) config('admin.auth.last_seen_write_interval_seconds', 60));

        if ($interval > 0 && $session->last_seen_at !== null && $session->last_seen_at->greaterThan(now()->subSeconds($interval))) {
            return;
        }

        $session->forceFill(['last_seen_at' => now()])->save();
    }

    private function ttlMinutes(): int
    {
        return max(5, (int) config('admin.auth.session_ttl_minutes', config('admin.auth.token_ttl_minutes', 480)));
    }

    private function attachSessionAttributes(?Request $request, AdminSessionModel $session): void
    {
        if ($request === null) {
            return;
        }

        $request->attributes->set('admin_session_id', $session->id);
        $request->attributes->set('admin_session_expires_at', $this->dateTimeFormatter->format($session->expires_at));
    }

    private function shouldRotateOnRefresh(AdminSessionModel $session): bool
    {
        $windowMinutes = max(0, (int) config('admin.auth.session_refresh_rotation_window_minutes', 15));

        if ($windowMinutes === 0) {
            return false;
        }

        return $session->expires_at === null || $session->expires_at->lessThanOrEqualTo(now()->addMinutes($windowMinutes));
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionPayload(AdminSessionModel $session, AdminUserModel $user): array
    {
        return [
            'token' => '',
            'expires_at' => $this->dateTimeFormatter->format($session->expires_at),
            'user' => ($session->calendarAccount instanceof CalendarAccountModel && (string) $session->getAttribute('auth_mode') === 'entra_calendar_account'
                ? $this->actorFactory->fromCalendarAccount($session->calendarAccount)
                : $this->actorFactory->fromUser($user, (string) ($session->getAttribute('auth_mode') ?: 'local_bootstrap')))->toArray(),
        ];
    }
}
