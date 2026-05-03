<?php

namespace App\Support\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AdminApiResponse
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function data(Request $request, array $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => self::meta($request),
        ], $status);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public static function error(
        Request $request,
        string $code,
        string $message,
        int $status,
        array $details = [],
    ): JsonResponse {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $details === [] ? (object) [] : $details,
            ],
            'meta' => self::meta($request),
        ], $status);
    }

    /**
     * @return array{request_id: string|null}
     */
    private static function meta(Request $request): array
    {
        return [
            'request_id' => $request->attributes->get('request_id'),
        ];
    }
}
