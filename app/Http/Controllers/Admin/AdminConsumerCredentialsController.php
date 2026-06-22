<?php

namespace App\Http\Controllers\Admin;

use App\Application\Admin\Actions\AdminSecurityAuditService;
use App\Application\Auth\Services\AuthTokenGenerator;
use App\Application\Auth\Services\ServiceCredentialHasher;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Models\ApiConsumerCredentialModel;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;
use App\Support\Http\AdminApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class AdminConsumerCredentialsController extends Controller
{
    public function __construct(
        private readonly AdminSecurityAuditService $audit,
        private readonly AuthTokenGenerator $generator,
        private readonly ServiceCredentialHasher $hasher,
    ) {
    }

    public function index(string $consumerId, Request $request): JsonResponse
    {
        $consumer = $this->consumer($consumerId);

        if (! $consumer instanceof ApiConsumerModel) {
            return AdminApiResponse::error($request, 'admin.consumer_not_found', 'Consumer nao encontrado.', 404);
        }

        $items = ApiConsumerCredentialModel::query()
            ->where('api_consumer_id', $consumer->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ApiConsumerCredentialModel $credential): array => $this->serializeCredential($credential))
            ->values()
            ->all();

        return AdminApiResponse::data($request, ['items' => $items]);
    }

    public function store(string $consumerId, Request $request): JsonResponse
    {
        $consumer = $this->consumer($consumerId);

        if (! $consumer instanceof ApiConsumerModel) {
            return AdminApiResponse::error($request, 'admin.consumer_not_found', 'Consumer nao encontrado.', 404);
        }

        if (! (bool) $consumer->enabled) {
            return AdminApiResponse::error($request, 'admin.consumer_disabled', 'Consumer desabilitado nao pode receber nova credencial.', 422);
        }

        $validated = $request->validate([
            'expires_at' => ['nullable', 'date'],
            'name' => ['nullable', 'string', 'max:190'],
        ]);

        $expiresAt = isset($validated['expires_at']) && $validated['expires_at'] !== null
            ? CarbonImmutable::parse($validated['expires_at'])
            : null;

        if ($expiresAt !== null && $expiresAt->lessThanOrEqualTo(CarbonImmutable::now())) {
            return AdminApiResponse::error($request, 'admin.consumer_credential_expired_at_invalid', 'A expiracao da credencial deve ficar no futuro.', 422);
        }

        $secret = $this->generator->generate();
        $credentialId = $consumer->consumer_id.'-'.Str::lower(Str::random(16));
        $credential = ApiConsumerCredentialModel::query()->create([
            'id' => (string) Str::uuid(),
            'api_consumer_id' => $consumer->id,
            'credential_id' => $credentialId,
            'secret_hash' => $this->hasher->hash($secret),
            'secret_hint' => $this->hasher->hint($secret),
            'status' => 'active',
            'expires_at' => $expiresAt,
            'created_by' => $this->createdBy($request, $validated['name'] ?? null),
        ]);

        $this->audit->record($request, 'admin_consumer_credential_created', 'success', 'api_consumer_credential', (string) $credential->id, metadata: [
            'consumer_id' => $consumer->consumer_id,
            'credential_id' => $credential->credential_id,
            'secret_hint' => $credential->secret_hint,
            'expires_at' => $credential->expires_at?->toIso8601String(),
        ]);

        return AdminApiResponse::data($request, [
            'credential' => $this->serializeCredential($credential),
            'client_secret' => $secret,
            'warning' => 'Guarde o client_secret agora. Ele nao e persistido e nao podera ser recuperado.',
        ], 201);
    }

    public function revoke(string $consumerId, string $credentialId, Request $request): JsonResponse
    {
        $consumer = $this->consumer($consumerId);

        if (! $consumer instanceof ApiConsumerModel) {
            return AdminApiResponse::error($request, 'admin.consumer_not_found', 'Consumer nao encontrado.', 404);
        }

        $credential = ApiConsumerCredentialModel::query()
            ->where('api_consumer_id', $consumer->id)
            ->where('credential_id', $credentialId)
            ->first();

        if (! $credential instanceof ApiConsumerCredentialModel) {
            return AdminApiResponse::error($request, 'admin.consumer_credential_not_found', 'Credencial nao encontrada.', 404);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $credential->forceFill([
            'status' => 'revoked',
            'revoked_at' => $credential->revoked_at ?? now(),
            'revoked_reason' => $this->nullableTrim($validated['reason'] ?? null),
        ])->save();

        $this->audit->record($request, 'admin_consumer_credential_revoked', 'success', 'api_consumer_credential', (string) $credential->id, metadata: [
            'consumer_id' => $consumer->consumer_id,
            'credential_id' => $credential->credential_id,
        ]);

        return AdminApiResponse::data($request, ['credential' => $this->serializeCredential($credential)]);
    }

    private function consumer(string $id): ?ApiConsumerModel
    {
        return ApiConsumerModel::query()->find($id);
    }

    private function createdBy(Request $request, mixed $name): string
    {
        $named = $this->nullableTrim($name);
        if ($named !== null) {
            return $named;
        }

        $actor = $request->attributes->get('admin_actor');

        return is_object($actor) && property_exists($actor, 'email') && is_string($actor->email)
            ? $actor->email
            : 'admin_panel';
    }

    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeCredential(ApiConsumerCredentialModel $credential): array
    {
        return [
            'id' => $credential->getAttribute('id'),
            'credential_id' => $credential->getAttribute('credential_id'),
            'status' => $credential->getAttribute('status'),
            'secret_hint' => $credential->getAttribute('secret_hint'),
            'expires_at' => $credential->expires_at?->toIso8601String(),
            'last_used_at' => $credential->last_used_at?->toIso8601String(),
            'rotated_at' => $credential->rotated_at?->toIso8601String(),
            'revoked_at' => $credential->revoked_at?->toIso8601String(),
            'created_by' => $credential->getAttribute('created_by'),
            'created_at' => $credential->created_at?->toIso8601String(),
        ];
    }
}
