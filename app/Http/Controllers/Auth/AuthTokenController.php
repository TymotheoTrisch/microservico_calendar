<?php

namespace App\Http\Controllers\Auth;

use App\Application\Auth\Exceptions\ServiceLoginException;
use App\Application\Auth\Services\OperationalAuthTokenService;
use App\Http\Controllers\Controller;
use App\Support\Http\ApiErrorResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AuthTokenController extends Controller
{
    public function __invoke(Request $request, OperationalAuthTokenService $tokens): JsonResponse
    {
        $validated = $request->validate([
            'grant_type' => ['required', 'string', Rule::in(['trusted_application', 'trusted_application_user'])],
            'credential_id' => ['required', 'string', 'max:160'],
            'client_secret' => ['required', 'string'],
            'source_system' => ['required', 'string', Rule::in(['home_office', 'calendar_global'])],
            'user_assertion' => ['required_if:grant_type,trusted_application_user', 'array'],
            'user_assertion.provider' => ['required_if:grant_type,trusted_application_user', 'string', Rule::in(['microsoft_entra'])],
            'user_assertion.token_type' => ['required_if:grant_type,trusted_application_user', 'string', Rule::in(['id_token', 'access_token'])],
            'user_assertion.token' => ['required_if:grant_type,trusted_application_user', 'string'],
            'context' => ['sometimes', 'array'],
        ]);

        try {
            $result = $tokens->issue($validated, $request);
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
