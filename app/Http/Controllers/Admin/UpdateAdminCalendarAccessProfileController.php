<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminCalendarAccessService;
use App\Http\Controllers\Controller;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class UpdateAdminCalendarAccessProfileController extends Controller
{
    public function __construct(private readonly AdminCalendarAccessService $calendarAccess)
    {
    }

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('admin_calendar_access_profiles', 'code')->ignore($id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'enabled' => ['sometimes', 'boolean'],
            'can_read_own' => ['required', 'boolean'],
            'can_write_own' => ['required', 'boolean'],
            'can_read_team' => ['required', 'boolean'],
            'can_write_team' => ['required', 'boolean'],
            'can_read_sector' => ['required', 'boolean'],
            'can_write_sector' => ['required', 'boolean'],
            'can_read_all' => ['required', 'boolean'],
            'can_write_all' => ['required', 'boolean'],
        ]);

        if (! $this->hasAnyScope($validated)) {
            throw ValidationException::withMessages([
                'scope' => ['At least one calendar access scope must be enabled.'],
            ]);
        }

        try {
            $profile = $this->calendarAccess->updateProfile($id, $validated);
        } catch (InvalidArgumentException) {
            return AdminApiResponse::error(
                request: $request,
                code: 'admin.calendar_access_profile_not_found',
                message: 'Calendar access profile not found.',
                status: 404,
            );
        }

        return AdminApiResponse::data($request, [
            'profile' => $this->calendarAccess->serializeProfile($profile),
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function hasAnyScope(array $validated): bool
    {
        foreach ([
            'can_read_own',
            'can_write_own',
            'can_read_team',
            'can_write_team',
            'can_read_sector',
            'can_write_sector',
            'can_read_all',
            'can_write_all',
        ] as $key) {
            if ((bool) $validated[$key]) {
                return true;
            }
        }

        return false;
    }
}
