<?php

namespace App\Application\Services;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\DTOs\ConsumerConfigDefinition;
use App\Application\DTOs\ConsumerConfigSyncResult;
use App\Application\DTOs\ConsumerResourcePolicy;
use App\Infrastructure\Persistence\Models\ApiConsumerGrantModel;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;
use App\Infrastructure\Persistence\Models\ApiConsumerOperationModel;
use App\Infrastructure\Persistence\Models\ApiConsumerScopeModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConsumerRegistry
{
    public function __construct(
        private readonly ConsumerConfigNormalizer $normalizer,
        private readonly AuditTrailService $auditTrailService,
    ) {
    }

    public function findAuthenticatedConsumerByEntraAppId(string $entraAppId): ?AuthenticatedConsumer
    {
        $model = ApiConsumerModel::query()
            ->with(['scopes', 'operations', 'grants'])
            ->where('entra_app_id', mb_strtolower(trim($entraAppId)))
            ->first();

        return $model !== null ? $this->toAuthenticatedConsumer($model) : null;
    }

    public function findByConsumerId(string $consumerId): ?ApiConsumerModel
    {
        return ApiConsumerModel::query()
            ->with(['scopes', 'operations', 'grants'])
            ->where('consumer_id', $consumerId)
            ->first();
    }

    /**
     * @return array<int, ApiConsumerModel>
     */
    public function all(): array
    {
        return ApiConsumerModel::query()
            ->with(['scopes', 'operations', 'grants'])
            ->orderBy('consumer_id')
            ->get()
            ->all();
    }

    /**
     * @param  array<string, array<string, mixed>>  $configConsumers
     */
    public function syncFromConfig(array $configConsumers, bool $apply): ConsumerConfigSyncResult
    {
        $definitions = [];
        $warnings = [];

        foreach ($configConsumers as $consumerKey => $consumer) {
            if (! is_array($consumer)) {
                $warnings[] = sprintf(
                    'Consumer "%s" ignored because it is not a JSON object. Expected example: %s',
                    $consumerKey,
                    $this->expectedConfigExample(),
                );
                continue;
            }

            $definition = $this->normalizer->normalize((string) $consumerKey, $consumer);

            if ($definition === null) {
                $warnings[] = sprintf(
                    'Consumer "%s" ignored because required fields are missing or empty: %s. Expected example: %s',
                    $consumerKey,
                    implode(', ', $this->missingRequiredFields((string) $consumerKey, $consumer)),
                    $this->expectedConfigExample(),
                );
                continue;
            }

            if (isset($definitions[$definition->consumerId])) {
                $warnings[] = sprintf('Consumer "%s" ignored because consumer_id "%s" is duplicated.', $consumerKey, $definition->consumerId);
                continue;
            }

            $definitions[$definition->consumerId] = $definition;
        }

        $created = [];
        $updated = [];
        $disabled = [];
        $unchanged = [];

        $callback = function () use ($definitions, &$created, &$updated, &$disabled, &$unchanged): void {
            foreach ($definitions as $definition) {
                $model = ApiConsumerModel::query()
                    ->with(['scopes', 'operations', 'grants'])
                    ->where('consumer_id', $definition->consumerId)
                    ->first();

                $exists = $model !== null;
                $model ??= new ApiConsumerModel(['id' => (string) Str::uuid()]);
                $before = $exists ? $this->snapshot($model) : null;

                $model->forceFill([
                    'consumer_id' => $definition->consumerId,
                    'display_name' => $definition->displayName,
                    'entra_app_id' => $definition->entraAppId,
                    'source_system' => $definition->sourceSystem,
                    'enabled' => $definition->enabled,
                    'allow_all_accounts' => $definition->allowAllAccounts,
                    'description' => $definition->description,
                    'disabled_at' => $definition->enabled ? null : ($model->disabled_at ?? now()),
                ]);
                $dirty = $model->isDirty();
                $model->save();

                $changedRelations = $this->replaceChildren($model, $definition);
                $after = $this->snapshot($model->fresh(['scopes', 'operations', 'grants']));

                if (! $exists) {
                    $created[] = $definition->consumerId;
                    if (! $definition->enabled) {
                        $disabled[] = $definition->consumerId;
                    }
                    $this->audit('consumer_config_created', $definition->consumerId, $before, $after);
                    continue;
                }

                if ($dirty || $changedRelations) {
                    $updated[] = $definition->consumerId;
                    if (! $definition->enabled) {
                        $disabled[] = $definition->consumerId;
                    }
                    $this->audit('consumer_config_updated', $definition->consumerId, $before, $after);
                } else {
                    $unchanged[] = $definition->consumerId;
                    if (! $definition->enabled) {
                        $disabled[] = $definition->consumerId;
                    }
                }
            }
        };

        if ($apply) {
            DB::transaction($callback);
        } else {
            foreach ($definitions as $definition) {
                $model = ApiConsumerModel::query()
                    ->with(['scopes', 'operations', 'grants'])
                    ->where('consumer_id', $definition->consumerId)
                    ->first();

                if ($model === null) {
                    $created[] = $definition->consumerId;
                } elseif ($this->definitionMatchesModel($definition, $model)) {
                    $unchanged[] = $definition->consumerId;
                } else {
                    $updated[] = $definition->consumerId;
                }

                if (! $definition->enabled) {
                    $disabled[] = $definition->consumerId;
                }
            }
        }

        return new ConsumerConfigSyncResult(
            dryRun: ! $apply,
            consumersRead: count($definitions),
            createdConsumers: array_values($created),
            updatedConsumers: array_values($updated),
            disabledConsumers: array_values($disabled),
            unchangedConsumers: array_values($unchanged),
            warnings: $warnings,
        );
    }

    private function toAuthenticatedConsumer(ApiConsumerModel $model): AuthenticatedConsumer
    {
        $grants = $model->grants;

        return new AuthenticatedConsumer(
            consumerId: (string) $model->consumer_id,
            sourceSystem: (string) $model->source_system,
            scopes: $model->scopes->pluck('scope')->map(fn ($value): string => (string) $value)->values()->all(),
            signingSecrets: [],
            allowedIps: [],
            allowedCidrs: [],
            capabilities: ['organization_override' => in_array((string) $model->source_system, ['home_office', 'calendar_global'], true)],
            resourcePolicy: new ConsumerResourcePolicy(
                allowAllAccounts: (bool) $model->allow_all_accounts,
                allowedOwnerEmails: $grants->where('grant_type', 'owner_email')->pluck('grant_value')->values()->all(),
                allowedTeamCodes: $grants->where('grant_type', 'team_code')->pluck('grant_value')->values()->all(),
                allowedSectorCodes: $grants->where('grant_type', 'sector_code')->pluck('grant_value')->values()->all(),
                allowedEventSources: $grants->where('grant_type', 'event_source')->pluck('grant_value')->values()->all(),
                allowedOperations: $model->operations->pluck('operation')->values()->all(),
            ),
            entraAppId: (string) $model->entra_app_id,
        );
    }

    private function replaceChildren(ApiConsumerModel $model, ConsumerConfigDefinition $definition): bool
    {
        $changed = false;
        $changed = $this->replaceList(ApiConsumerScopeModel::class, $model->id, 'scope', $definition->scopes) || $changed;
        $changed = $this->replaceList(ApiConsumerOperationModel::class, $model->id, 'operation', $definition->operations) || $changed;
        $changed = $this->replaceGrantList($model->id, 'owner_email', $definition->ownerEmailGrants) || $changed;
        $changed = $this->replaceGrantList($model->id, 'team_code', $definition->teamCodeGrants) || $changed;
        $changed = $this->replaceGrantList($model->id, 'sector_code', $definition->sectorCodeGrants) || $changed;
        $changed = $this->replaceGrantList($model->id, 'event_source', $definition->eventSourceGrants) || $changed;

        return $changed;
    }

    private function definitionMatchesModel(ConsumerConfigDefinition $definition, ApiConsumerModel $model): bool
    {
        $model->loadMissing(['scopes', 'operations', 'grants']);

        return $model->consumer_id === $definition->consumerId
            && $model->display_name === $definition->displayName
            && $model->entra_app_id === $definition->entraAppId
            && $model->source_system === $definition->sourceSystem
            && (bool) $model->enabled === $definition->enabled
            && (bool) $model->allow_all_accounts === $definition->allowAllAccounts
            && (string) ($model->description ?? '') === (string) ($definition->description ?? '')
            && $this->sameList($model->scopes->pluck('scope')->all(), $definition->scopes)
            && $this->sameList($model->operations->pluck('operation')->all(), $definition->operations)
            && $this->sameGrantList($model, 'owner_email', $definition->ownerEmailGrants)
            && $this->sameGrantList($model, 'team_code', $definition->teamCodeGrants)
            && $this->sameGrantList($model, 'sector_code', $definition->sectorCodeGrants)
            && $this->sameGrantList($model, 'event_source', $definition->eventSourceGrants);
    }

    /**
     * @param  array<int, mixed>  $existing
     * @param  array<int, string>  $desired
     */
    private function sameList(array $existing, array $desired): bool
    {
        $existing = collect($existing)->map(fn (mixed $value): string => (string) $value)->sort()->values()->all();
        $desired = collect($desired)->sort()->values()->all();

        return $existing === $desired;
    }

    /**
     * @param  array<int, string>  $desired
     */
    private function sameGrantList(ApiConsumerModel $model, string $type, array $desired): bool
    {
        return $this->sameList(
            $model->grants
                ->where('grant_type', $type)
                ->pluck('grant_value')
                ->all(),
            $desired,
        );
    }

    /**
     * @param  class-string<ApiConsumerScopeModel|ApiConsumerOperationModel>  $modelClass
     * @param  array<int, string>  $values
     */
    private function replaceList(string $modelClass, string $consumerId, string $column, array $values): bool
    {
        $existing = $modelClass::query()
            ->where('consumer_id', $consumerId)
            ->pluck($column)
            ->map(fn ($value): string => (string) $value)
            ->sort()
            ->values()
            ->all();
        $desired = collect($values)->sort()->values()->all();

        if ($existing === $desired) {
            return false;
        }

        $modelClass::query()->where('consumer_id', $consumerId)->delete();

        foreach ($values as $value) {
            $modelClass::query()->create([
                'id' => (string) Str::uuid(),
                'consumer_id' => $consumerId,
                $column => $value,
                'created_at' => now(),
            ]);
        }

        return true;
    }

    /**
     * @param  array<int, string>  $values
     */
    private function replaceGrantList(string $consumerId, string $type, array $values): bool
    {
        $existing = ApiConsumerGrantModel::query()
            ->where('consumer_id', $consumerId)
            ->where('grant_type', $type)
            ->pluck('grant_value')
            ->map(fn ($value): string => (string) $value)
            ->sort()
            ->values()
            ->all();
        $desired = collect($values)->sort()->values()->all();

        if ($existing === $desired) {
            return false;
        }

        ApiConsumerGrantModel::query()
            ->where('consumer_id', $consumerId)
            ->where('grant_type', $type)
            ->delete();

        foreach ($values as $value) {
            ApiConsumerGrantModel::query()->create([
                'id' => (string) Str::uuid(),
                'consumer_id' => $consumerId,
                'grant_type' => $type,
                'grant_value' => $value,
                'created_at' => now(),
            ]);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(?ApiConsumerModel $model): array
    {
        if ($model === null) {
            return [];
        }

        $model->loadMissing(['scopes', 'operations', 'grants']);

        return [
            'consumer_id' => $model->consumer_id,
            'entra_app_id' => $model->entra_app_id,
            'source_system' => $model->source_system,
            'enabled' => $model->enabled,
            'allow_all_accounts' => $model->allow_all_accounts,
            'scopes' => $model->scopes->pluck('scope')->values()->all(),
            'operations' => $model->operations->pluck('operation')->values()->all(),
            'grants' => $model->grants
                ->map(fn (ApiConsumerGrantModel $grant): array => [
                    'type' => $grant->grant_type,
                    'value' => $grant->grant_value,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     */
    private function audit(string $operation, string $consumerId, ?array $before, array $after): void
    {
        $this->auditTrailService->record(
            sourceSystem: 'admin',
            operationType: $operation,
            entityType: 'api_consumer',
            entityId: $consumerId,
            status: 'success',
            metadata: [
                'before' => $before,
                'after' => $after,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $consumer
     * @return array<int, string>
     */
    private function missingRequiredFields(string $consumerKey, array $consumer): array
    {
        $missing = [];

        foreach ([
            'consumer_id' => $consumer['consumer_id'] ?? null,
            'entra_app_id' => $consumer['entra_app_id'] ?? null,
            'source_system' => $consumer['source_system'] ?? null,
        ] as $field => $value) {
            if (! is_string($value) || trim($value) === '') {
                $missing[] = $field;
            }
        }

        return $missing !== [] ? $missing : ['consumer_id, entra_app_id or source_system'];
    }

    private function expectedConfigExample(): string
    {
        return '{"consumer_id":"calendar_global","entra_app_id":"00000000-0000-0000-0000-000000000000","source_system":"calendar_global","enabled":true,"scopes":["events.read"],"allow_all_accounts":false,"allowed_owner_emails":[],"allowed_team_codes":[],"allowed_sector_codes":[],"allowed_event_sources":["calendar_global"],"allowed_operations":["events.read"]}';
    }
}
