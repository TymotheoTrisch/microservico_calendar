<?php

namespace App\Http\Controllers\Events;

use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Handlers\DeleteCalendarEventHandler;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DeleteCalendarEventController extends Controller
{
    public function __invoke(Request $request, DeleteCalendarEventHandler $handler, string $eventId): Response|JsonResponse
    {
        /** @var AuthenticatedConsumer $consumer */
        $consumer = $request->attributes->get('authenticated_consumer');

        $accepted = $handler->handle($eventId, $consumer, $request->boolean('force_delete'));

        if ($accepted !== null) {
            return response()->json([
                'success' => true,
                'data' => [
                    'sync_job_id' => $accepted->syncJobId,
                    'operation' => $accepted->operation,
                    'status' => $accepted->status,
                ],
            ], 202);
        }

        return response()->noContent();
    }
}
