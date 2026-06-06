<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListAdminCalendarAccessProfilesController extends Controller
{
    public function __construct(private readonly AdminCalendarAccessService $calendarAccess)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        return AdminApiResponse::data($request, ['items' => $this->calendarAccess->profiles()]);
    }
}
