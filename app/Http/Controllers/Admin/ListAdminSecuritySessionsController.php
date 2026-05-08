<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\AdminSessionModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListAdminSecuritySessionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $sessions = AdminSessionModel::query()
            ->with('user')
            ->latest('created_at')
            ->limit(100)
            ->get()
            ->map(fn (AdminSessionModel $session): array => [
                'id' => $session->id,
                'user_id' => $session->user_id,
                'user_email' => $session->user?->email,
                'is_current' => (string) $session->id === (string) $request->attributes->get('admin_session_id'),
                'issued_at' => optional($session->issued_at)->toIso8601String(),
                'expires_at' => optional($session->expires_at)->toIso8601String(),
                'revoked_at' => optional($session->revoked_at)->toIso8601String(),
                'last_seen_at' => optional($session->last_seen_at)->toIso8601String(),
                'ip_address' => $session->ip_address,
                'user_agent' => $session->user_agent,
                'created_at' => optional($session->created_at)->toIso8601String(),
            ])
            ->values()
            ->all();

        return AdminApiResponse::data($request, ['items' => $sessions]);
    }
}
