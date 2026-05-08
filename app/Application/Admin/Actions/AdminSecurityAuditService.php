<?php

namespace App\Application\Admin\Actions;

use App\Application\Services\AuditTrailService;
use Illuminate\Http\Request;
use Throwable;

final class AdminSecurityAuditService
{
    public function __construct(private readonly AuditTrailService $audit)
    {
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(Request $request, string $operation, string $status, ?string $entityType = null, ?string $entityId = null, ?string $errorCode = null, ?string $errorMessage = null, array $metadata = []): void
    {
        try {
            $actor = $request->attributes->get('admin_actor');

            $this->audit->record(
                sourceSystem: 'admin_panel',
                operationType: $operation,
                entityType: $entityType ?? 'admin_auth',
                entityId: $entityId,
                status: $status,
                provider: 'microsoft_entra_id',
                errorCode: $errorCode,
                errorMessage: $errorMessage,
                metadata: array_merge([
                    'route' => $request->path(),
                    'method' => $request->method(),
                    'ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'admin_user_id' => is_object($actor) && property_exists($actor, 'id') ? $actor->id : null,
                ], $metadata),
            );
        } catch (Throwable) {
            // Authentication audit must never break the protected operation.
        }
    }
}
