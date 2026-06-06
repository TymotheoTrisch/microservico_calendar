<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\AdminSessionModel;
use App\Support\Http\AdminApiResponse;
use App\Support\Utils\OperationalDateTimeFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListAdminSecuritySessionsController extends Controller
{
    public function __invoke(Request $request, OperationalDateTimeFormatter $dateTimeFormatter): JsonResponse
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
                'issued_at' => $dateTimeFormatter->format($session->issued_at),
                'expires_at' => $dateTimeFormatter->format($session->expires_at),
                'revoked_at' => $dateTimeFormatter->format($session->revoked_at),
                'last_seen_at' => $dateTimeFormatter->format($session->last_seen_at),
                'ip_address' => $session->ip_address,
                'user_agent' => $session->user_agent,
                'created_at' => $dateTimeFormatter->format($session->created_at),
            ])
            ->values()
            ->all();

        return AdminApiResponse::data($request, ['items' => $sessions]);
    }
}
