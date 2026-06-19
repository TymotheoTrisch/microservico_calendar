<?php

namespace App\Application\Admin\Support\Auth;

use App\Application\Admin\Actions\AdminSecurityAuditService;
use App\Application\Admin\DTOs\AdminActor;
use App\Infrastructure\Persistence\Models\AdminSessionModel;
use App\Infrastructure\Persistence\Models\AdminUserModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class AdminPasswordChangeService
{
    public function __construct(
        private readonly AdminSecurityAuditService $audit,
        private readonly AdminAuthActorFactory $actorFactory,
    ) {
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
            'user' => $this->actorFactory->fromUser($user->fresh(['roles.permissions']))->toArray(),
        ];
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
}
