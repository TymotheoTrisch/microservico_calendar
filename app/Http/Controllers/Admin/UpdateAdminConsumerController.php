<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminSecurityAuditService;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;
use App\Support\Http\AdminApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class UpdateAdminConsumerController extends Controller
{
    public function __construct(private readonly AdminSecurityAuditService $audit)
    {
    }

    public function __invoke(string $id, Request $request): JsonResponse
    {
        $consumer = ApiConsumerModel::query()->with(['scopes', 'operations', 'grants'])->find($id);

        if (! $consumer instanceof ApiConsumerModel) {
            return AdminApiResponse::error($request, 'admin.consumer_not_found', 'Consumer nao encontrado.', 404);
        }

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:190'],
            'entra_app_id' => ['required', 'string', 'max:190', Rule::unique('api_consumers', 'entra_app_id')->ignore($id)],
            'source_system' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9_.-]*$/'],
            'enabled' => ['required', 'boolean'],
            'allow_all_accounts' => ['required', 'boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
            'scopes' => ['present', 'array'],
            'scopes.*' => ['string', 'max:120'],
            'operations' => ['present', 'array'],
            'operations.*' => ['string', 'max:120'],
            'grants' => ['present', 'array'],
            'grants.*.grant_type' => ['required', 'string', 'max:40'],
            'grants.*.grant_value' => ['required', 'string', 'max:190'],
        ]);

        $result = DB::transaction(function () use ($consumer, $validated): array {
            $enabled = (bool) $validated['enabled'];
            $sourceSystemChanged = (string) $consumer->getAttribute('source_system') !== trim((string) $validated['source_system']);

            $consumer->forceFill([
                'display_name' => trim((string) $validated['display_name']),
                'entra_app_id' => trim((string) $validated['entra_app_id']),
                'source_system' => trim((string) $validated['source_system']),
                'enabled' => $enabled,
                'allow_all_accounts' => (bool) $validated['allow_all_accounts'],
                'description' => $this->nullableTrim($validated['description'] ?? null),
                'disabled_at' => $enabled ? null : ($consumer->getAttribute('disabled_at') ?: now()),
            ])->save();

            $this->replaceList('api_consumer_scopes', (string) $consumer->id, 'scope', $validated['scopes']);
            $this->replaceList('api_consumer_operations', (string) $consumer->id, 'operation', $validated['operations']);
            $this->replaceGrants((string) $consumer->id, $validated['grants']);

            $revokedSessionReason = $sourceSystemChanged
                ? 'consumer_source_system_changed'
                : (! $enabled ? 'consumer_disabled' : null);
            $revokedSessionCount = $revokedSessionReason !== null
                ? $this->revokeActiveSessions((string) $consumer->id, $revokedSessionReason)
                : 0;

            return [
                'consumer' => $consumer->fresh(['scopes', 'operations', 'grants']),
                'revoked_session_count' => $revokedSessionCount,
                'source_system_changed' => $sourceSystemChanged,
            ];
        });
        /** @var ApiConsumerModel $updatedConsumer */
        $updatedConsumer = $result['consumer'];

        $this->audit->record($request, 'admin_consumer_updated', 'success', 'api_consumer', (string) $updatedConsumer->id, metadata: [
            'consumer_id' => $updatedConsumer->consumer_id,
            'source_system' => $updatedConsumer->source_system,
            'enabled' => (bool) $updatedConsumer->enabled,
            'source_system_changed' => (bool) $result['source_system_changed'],
            'revoked_session_count' => (int) $result['revoked_session_count'],
        ]);

        return AdminApiResponse::data($request, ['consumer' => $this->serializeConsumer($updatedConsumer)]);
    }

    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function replaceList(string $table, string $consumerId, string $column, array $values): void
    {
        DB::table($table)->where('consumer_id', $consumerId)->delete();

        foreach ($this->uniqueStrings($values) as $value) {
            DB::table($table)->insert([
                'id' => (string) Str::uuid(),
                'consumer_id' => $consumerId,
                $column => $value,
                'created_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $grants
     */
    private function replaceGrants(string $consumerId, array $grants): void
    {
        DB::table('api_consumer_grants')->where('consumer_id', $consumerId)->delete();
        $seen = [];

        foreach ($grants as $grant) {
            $type = trim((string) ($grant['grant_type'] ?? ''));
            $value = trim((string) ($grant['grant_value'] ?? ''));
            $key = $type.':'.$value;

            if ($type === '' || $value === '' || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            DB::table('api_consumer_grants')->insert([
                'id' => (string) Str::uuid(),
                'consumer_id' => $consumerId,
                'grant_type' => $type,
                'grant_value' => $value,
                'created_at' => now(),
            ]);
        }
    }

    private function revokeActiveSessions(string $consumerId, string $reason): int
    {
        return DB::table('auth_sessions')
            ->where('api_consumer_id', $consumerId)
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => now(),
                'revoked_reason' => $reason,
                'updated_at' => now(),
            ]);
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    private function uniqueStrings(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): string => trim((string) $value),
            $values,
        ), static fn (string $value): bool => $value !== '')));
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeConsumer(ApiConsumerModel $consumer): array
    {
        return [
            'id' => $consumer->getAttribute('id'),
            'consumer_id' => $consumer->getAttribute('consumer_id'),
            'display_name' => $consumer->getAttribute('display_name'),
            'entra_app_id' => $consumer->getAttribute('entra_app_id'),
            'source_system' => $consumer->getAttribute('source_system'),
            'enabled' => (bool) $consumer->getAttribute('enabled'),
            'allow_all_accounts' => (bool) $consumer->getAttribute('allow_all_accounts'),
            'description' => $consumer->getAttribute('description'),
            'disabled_at' => $consumer->getAttribute('disabled_at')?->toIso8601String(),
            'scopes' => $consumer->scopes->pluck('scope')->values()->all(),
            'operations' => $consumer->operations->pluck('operation')->values()->all(),
            'grants' => $consumer->grants
                ->map(fn ($grant): array => [
                    'grant_type' => $grant->getAttribute('grant_type'),
                    'grant_value' => $grant->getAttribute('grant_value'),
                ])
                ->values()
                ->all(),
        ];
    }
}
