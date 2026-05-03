<?php

namespace App\Http\Controllers\Health;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class LiveHealthCheckController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'status' => 'ok',
            'service' => config('app.service_slug'),
        ]);
    }
}
