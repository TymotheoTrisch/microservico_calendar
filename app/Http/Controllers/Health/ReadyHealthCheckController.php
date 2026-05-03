<?php

namespace App\Http\Controllers\Health;

use App\Application\Contracts\ReadinessProbeInterface;
use App\Http\Controllers\Controller;
use App\Support\Http\ApiErrorResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReadyHealthCheckController extends Controller
{
    public function __invoke(Request $request, ReadinessProbeInterface $readinessProbe): JsonResponse
    {
        $result = $readinessProbe->check();

        if (! $result->isReady()) {
            return ApiErrorResponse::make(
                request: $request,
                message: 'Service is not ready.',
                errorCode: 'SERVICE_NOT_READY',
                status: 503,
                details: $result->failures(),
            );
        }

        return response()->json([
            'success' => true,
            'status' => 'ready',
            'service' => config('app.service_slug'),
            'checks' => $result->toArray(),
        ]);
    }
}
