<?php

namespace App\Http\Controllers\Sync;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\DTOs\CalendarEventQueryFilters;
use App\Application\Handlers\GetSyncStatusHandler;
use App\Application\Services\ConsumerAuthorizationService;
use App\Application\Services\CalendarSearchFilterExistenceValidator;
use App\Http\Controllers\Controller;
use App\Http\Resources\SyncStatusResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GetSyncStatusController extends Controller
{
    public function __invoke(
        Request $request,
        GetSyncStatusHandler $handler,
        ConsumerAuthorizationService $consumerAuthorizationService,
        CalendarSearchFilterExistenceValidator $filterExistenceValidator,
    ): JsonResponse
    {
        $validated = $request->validate([
            'owner_email' => ['sometimes', 'email', 'max:190'],
            'team_code' => ['sometimes', 'string', 'max:80'],
            'sector_code' => ['sometimes', 'string', 'max:80'],
        ]);
        /** @var AuthenticatedConsumer $consumer */
        $consumer = $request->attributes->get('authenticated_consumer');
        $filters = new CalendarEventQueryFilters(
            ownerEmail: $this->normalizeEmail($validated['owner_email'] ?? null),
            teamCode: $this->normalizeOrganizationCode($validated['team_code'] ?? null),
            sectorCode: $this->normalizeOrganizationCode($validated['sector_code'] ?? null),
        );
        $filterExistenceValidator->validate($filters);
        $syncStatus = $handler->handle($consumerAuthorizationService->applyReadConstraints($consumer, $filters));

        return response()->json([
            'success' => true,
            'data' => (new SyncStatusResource($syncStatus))->resolve($request),
        ]);
    }

    private function normalizeEmail(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = mb_strtolower(trim($value));

        return $normalized !== '' && filter_var($normalized, FILTER_VALIDATE_EMAIL) !== false
            ? $normalized
            : null;
    }

    private function normalizeOrganizationCode(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = mb_strtolower(trim($value));

        return $normalized !== '' ? $normalized : null;
    }
}
