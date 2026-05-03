<?php

namespace App\Http\Middleware;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Infrastructure\Security\InternalRequestSignatureService;
use App\Support\Http\InternalSecurityFailureResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateInternalRequestSignature
{
    public function __construct(
        private readonly InternalRequestSignatureService $signatureService,
        private readonly InternalSecurityFailureResponder $failureResponder,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        /** @var AuthenticatedConsumer|null $consumer */
        $consumer = $request->attributes->get('authenticated_consumer');

        if ($consumer === null) {
            return $next($request);
        }

        $sourceSystem = trim((string) $request->headers->get('X-Source-System', ''));

        if ($sourceSystem === '') {
            return $this->failureResponder->deny(
                request: $request,
                operationType: 'security.signature',
                failureType: 'source_system_missing',
                message: 'The source system header is required for this resource.',
                errorCode: 'INTERNAL_SOURCE_SYSTEM_REQUIRED',
                status: 401,
                sourceSystem: $consumer->sourceSystem,
            );
        }

        if (! hash_equals($consumer->sourceSystem, $sourceSystem)) {
            return $this->failureResponder->deny(
                request: $request,
                operationType: 'security.signature',
                failureType: 'source_system_mismatch',
                message: 'The source system header does not match the authenticated consumer.',
                errorCode: 'INTERNAL_SOURCE_SYSTEM_MISMATCH',
                status: 401,
                sourceSystem: $consumer->sourceSystem,
            );
        }

        $signature = trim((string) $request->headers->get('X-Request-Signature', ''));

        if ($signature === '') {
            return $this->failureResponder->deny(
                request: $request,
                operationType: 'security.signature',
                failureType: 'signature_missing',
                message: 'The request signature is required for this resource.',
                errorCode: 'INTERNAL_REQUEST_SIGNATURE_REQUIRED',
                status: 401,
                sourceSystem: $consumer->sourceSystem,
            );
        }

        if (! $this->signatureService->matches($consumer, $signature)) {
            return $this->failureResponder->deny(
                request: $request,
                operationType: 'security.signature',
                failureType: 'signature_invalid',
                message: 'The internal request signature is invalid.',
                errorCode: 'INTERNAL_REQUEST_SIGNATURE_INVALID',
                status: 401,
                sourceSystem: $consumer->sourceSystem,
            );
        }

        return $next($request);
    }
}
