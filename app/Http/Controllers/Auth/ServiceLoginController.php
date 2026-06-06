<?php

namespace App\Http\Controllers\Auth;

use App\Application\Auth\Exceptions\ServiceLoginException;
use App\Application\Auth\Services\OperationalAuthTokenService;
use App\Http\Controllers\Controller;
use App\Support\Http\ApiErrorResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ServiceLoginController extends Controller
{
    public function __invoke(Request $request, OperationalAuthTokenService $tokens): JsonResponse
    {
        $validated = $request->validate([
            'credential_id' => ['required', 'string', 'max:160'],
            'client_secret' => ['required', 'string'],
            'source_system' => ['required', 'string', Rule::in(['home_office', 'calendar_global'])],
        ]);

        try {
            $result = $tokens->issue(['grant_type' => 'trusted_application'] + $validated, $request);
        } catch (ServiceLoginException $exception) {
            return ApiErrorResponse::make(
                request: $request,
                message: $exception->getMessage(),
                errorCode: $exception->errorCode,
                status: $exception->statusCode,
            );
        }

        return response()->json([
            'success' => true,
            'data' => $result->toResponseData(),
        ]);
    }
}
