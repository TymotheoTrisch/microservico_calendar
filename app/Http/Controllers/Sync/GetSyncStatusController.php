<?php

namespace App\Http\Controllers\Sync;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\DTOs\CalendarEventQueryFilters;
use App\Application\Handlers\GetSyncStatusHandler;
use App\Application\Services\ConsumerAuthorizationService;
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
    ): JsonResponse
    {
        /** @var AuthenticatedConsumer $consumer */
        $consumer = $request->attributes->get('authenticated_consumer');
        $syncStatus = $handler->handle($consumerAuthorizationService->applyReadConstraints(
            $consumer,
            new CalendarEventQueryFilters(
                ownerEmail: $this->normalizeEmail($request->query('owner_email')),
                teamCode: $this->normalizeOrganizationCode($request->query('team_code')),
                sectorCode: $this->normalizeOrganizationCode($request->query('sector_code')),
            ),
        ));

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
