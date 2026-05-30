<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminJwtInspectionService;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InspectAdminJwtController extends Controller
{
    public function __construct(private readonly AdminJwtInspectionService $inspector)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:20000'],
        ]);

        return AdminApiResponse::data($request, $this->inspector->inspect($validated['token']));
    }
}
