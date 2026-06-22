<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\AdminSessionModel;
use App\Support\Http\AdminApiResponse;
use App\Support\Utils\OperationalDateTimeFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ListAdminSecuritySessionsController extends Controller
{
    public function __invoke(Request $request, OperationalDateTimeFormatter $dateTimeFormatter): JsonResponse
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'status' => ['sometimes', 'nullable', Rule::in(['active', 'revoked', 'expired', 'current'])],
        ]);

        $search = mb_strtolower(trim((string) ($validated['search'] ?? '')));
        $status = $validated['status'] ?? null;
        $currentSessionId = (string) $request->attributes->get('admin_session_id');
        $perPage = (int) ($validated['per_page'] ?? 25);
        $now = now();

        $query = AdminSessionModel::query()
            ->with(['user', 'calendarAccount'])
            ->latest('created_at');

        if ($status === 'active') {
            $query->whereNull('revoked_at')->where('expires_at', '>', $now);
        } elseif ($status === 'revoked') {
            $query->whereNotNull('revoked_at');
        } elseif ($status === 'expired') {
            $query->whereNull('revoked_at')->where('expires_at', '<=', $now);
        } elseif ($status === 'current') {
            $query->whereKey($currentSessionId);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($scope) use ($like): void {
                $scope
                    ->whereRaw('lower(id) like ?', [$like])
                    ->orWhereRaw('lower(auth_mode) like ?', [$like])
                    ->orWhereRaw('lower(ip_address) like ?', [$like])
                    ->orWhereRaw('lower(user_agent) like ?', [$like])
                    ->orWhereRaw('lower(cast(issued_at as text)) like ?', [$like])
                    ->orWhereRaw('lower(cast(expires_at as text)) like ?', [$like])
                    ->orWhereRaw('lower(cast(revoked_at as text)) like ?', [$like])
                    ->orWhereHas('user', function ($userQuery) use ($like): void {
                        $userQuery->whereRaw('lower(email) like ?', [$like]);
                    })
                    ->orWhereHas('calendarAccount', function ($accountQuery) use ($like): void {
                        $accountQuery->whereRaw('lower(owner_email) like ?', [$like]);
                    });
            });
        }

        $paginator = $query->paginate($perPage);

        $sessions = $paginator->getCollection()
            ->map(function (AdminSessionModel $session) use ($request, $dateTimeFormatter): array {
                $authMode = (string) ($session->getAttribute('auth_mode') ?: 'local_bootstrap');
                $calendarAccount = $session->calendarAccount;

                return [
                    'id' => $session->id,
                    'user_id' => $session->user_id,
                    'user_email' => $authMode === 'entra_calendar_account' && $calendarAccount !== null
                        ? $calendarAccount->getAttribute('owner_email')
                        : $session->user?->email,
                    'calendar_account_id' => $session->getAttribute('calendar_account_id'),
                    'auth_mode' => $authMode,
                    'is_current' => (string) $session->id === (string) $request->attributes->get('admin_session_id'),
                    'issued_at' => $dateTimeFormatter->format($session->issued_at),
                    'expires_at' => $dateTimeFormatter->format($session->expires_at),
                    'revoked_at' => $dateTimeFormatter->format($session->revoked_at),
                    'last_seen_at' => $dateTimeFormatter->format($session->last_seen_at),
                    'ip_address' => $session->ip_address,
                    'user_agent' => $session->user_agent,
                    'created_at' => $dateTimeFormatter->format($session->created_at),
                ];
            })
            ->values()
            ->all();

        return AdminApiResponse::data($request, [
            'items' => $sessions,
            'pagination' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }
}
