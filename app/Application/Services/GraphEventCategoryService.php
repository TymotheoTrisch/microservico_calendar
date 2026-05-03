<?php

namespace App\Application\Services;

use App\Application\Contracts\GraphCategoryProvisionerInterface;
use App\Domain\CalendarAccount\Entities\CalendarAccount;
use App\Domain\CalendarEvent\Enums\EventType;
use App\Integrations\MicrosoftGraph\DTOs\GraphEnsureCategoryRequest;
use App\Integrations\MicrosoftGraph\Exceptions\GraphPermanentException;
use App\Integrations\MicrosoftGraph\Support\MicrosoftGraphCategoryCatalog;
use Illuminate\Support\Facades\Cache;

class GraphEventCategoryService
{
    public function __construct(
        private readonly GraphCategoryProvisionerInterface $graphCategoryProvisioner,
        private readonly MicrosoftGraphCategoryCatalog $categoryCatalog,
    ) {
    }

    public function ensureCategoryExistsForEventType(
        CalendarAccount $account,
        EventType $eventType,
        string $sourceSystem,
    ): void {
        $definition = $this->categoryCatalog->definitionForEvent($eventType, $sourceSystem);

        if ($definition === null) {
            return;
        }

        $userId = trim((string) ($account->providerAccountId ?? $account->ownerEmail));

        if ($userId === '') {
            throw new GraphPermanentException(
                message: 'Calendar account cannot be routed to Microsoft Graph user.',
                errorCode: 'GRAPH_ACCOUNT_ROUTING_FAILED',
                statusCode: 422,
            );
        }

        Cache::lock(
            sprintf('graph:event_category:%s:%s:%s', mb_strtolower($sourceSystem), mb_strtolower($eventType->value), mb_strtolower($userId)),
            (int) config('services.sync.redis_lock_seconds', 30),
        )->block(5, function () use ($definition, $sourceSystem, $userId): void {
            $this->graphCategoryProvisioner->ensureCategoryExists(new GraphEnsureCategoryRequest(
                userId: $userId,
                displayName: $definition['display_name'],
                color: $definition['color'],
                sourceSystem: $sourceSystem,
            ));
        });
    }
}
