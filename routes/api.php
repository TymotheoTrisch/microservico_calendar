<?php

use App\Http\Controllers\CalendarView\GetCalendarViewController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminHealthController;
use App\Http\Controllers\Events\CreateCalendarEventController;
use App\Http\Controllers\Events\CancelCalendarEventController;
use App\Http\Controllers\Events\DeleteCalendarEventController;
use App\Http\Controllers\Events\ForwardCalendarEventController;
use App\Http\Controllers\Events\GetCalendarEventController;
use App\Http\Controllers\Events\GetCalendarEventTelemetryController;
use App\Http\Controllers\Events\ListCalendarEventsController;
use App\Http\Controllers\Events\RespondToCalendarEventController;
use App\Http\Controllers\Events\UpdateCalendarEventController;
use App\Http\Controllers\Health\LiveHealthCheckController;
use App\Http\Controllers\Health\ReadyHealthCheckController;
use App\Http\Controllers\Sync\ArchiveCalendarAccountController;
use App\Http\Controllers\Sync\GetSyncStatusController;
use App\Http\Controllers\Sync\RecoverCalendarAccountSyncController;
use App\Http\Controllers\Sync\RequestFullSyncForCalendarAccountController;
use App\Http\Controllers\Sync\RequestIncrementalSyncForCalendarAccountController;
use App\Http\Controllers\Sync\RequestRangeSyncForCalendarAccountController;
use App\Http\Controllers\Sync\RequestReprocessSyncJobController;
use Illuminate\Support\Facades\Route;

Route::prefix('health')->group(function (): void {
    Route::get('/live', LiveHealthCheckController::class);
    Route::get('/ready', ReadyHealthCheckController::class);
});

Route::prefix('admin')->group(function (): void {
    Route::post('/auth/login', [AdminAuthController::class, 'login']);

    Route::middleware('admin.auth')->group(function (): void {
        Route::post('/auth/logout', [AdminAuthController::class, 'logout']);
        Route::get('/auth/me', [AdminAuthController::class, 'me']);
        Route::get('/health', AdminHealthController::class)->middleware('admin.permission:admin.health.read');
        Route::get('/dashboard', AdminDashboardController::class)->middleware('admin.permission:admin.dashboard.read');
    });
});

Route::middleware(['internal.auth', 'internal.origin', 'internal.rate_limit', 'internal.audit'])->group(function (): void {
    Route::middleware(['internal.consumer:home_office,calendar_global'])->group(function (): void {
        Route::post('/events', CreateCalendarEventController::class)->middleware(['internal.scope:events.write', 'internal.operation:events.create']);
        Route::patch('/events/{eventId}', UpdateCalendarEventController::class)->middleware(['internal.scope:events.write', 'internal.operation:events.update']);
        Route::delete('/events/{eventId}', DeleteCalendarEventController::class)->middleware(['internal.scope:events.write', 'internal.operation:events.delete']);
        Route::get('/events', ListCalendarEventsController::class)->middleware(['internal.scope:events.read', 'internal.operation:events.read']);
        Route::get('/events/{eventId}', GetCalendarEventController::class)->middleware(['internal.scope:events.read', 'internal.operation:events.read']);
        Route::get('/calendar-view', GetCalendarViewController::class)->middleware(['internal.scope:events.read', 'internal.operation:events.read']);
    });

    Route::middleware(['internal.consumer:calendar_global'])->group(function (): void {
        Route::get('/events/{eventId}/telemetry', GetCalendarEventTelemetryController::class)->middleware(['internal.scope:sync.read', 'internal.operation:telemetry.read']);
        Route::post('/events/{eventId}/respond', RespondToCalendarEventController::class)->middleware(['internal.scope:events.respond', 'internal.operation:events.respond']);
        Route::post('/events/{eventId}/cancel', CancelCalendarEventController::class)->middleware(['internal.scope:events.cancel', 'internal.operation:events.cancel']);
        Route::post('/events/{eventId}/forward', ForwardCalendarEventController::class)->middleware(['internal.scope:events.forward', 'internal.operation:events.forward']);
    });

    Route::get('/sync-status', GetSyncStatusController::class)
        ->middleware(['internal.consumer:home_office,calendar_global', 'internal.scope:sync.read', 'internal.operation:sync.read']);

    Route::middleware(['sync.admin', 'internal.consumer:calendar_global', 'internal.scope:sync.admin'])->group(function (): void {
        Route::delete('/sync/accounts/{calendarAccountId}', ArchiveCalendarAccountController::class)->middleware('internal.operation:sync.account.archive');
        Route::post('/sync/accounts/{calendarAccountId}/full', RequestFullSyncForCalendarAccountController::class)->middleware('internal.operation:sync.full');
        Route::post('/sync/accounts/{calendarAccountId}/incremental', RequestIncrementalSyncForCalendarAccountController::class)->middleware('internal.operation:sync.incremental');
        Route::post('/sync/accounts/{calendarAccountId}/range', RequestRangeSyncForCalendarAccountController::class)->middleware('internal.operation:sync.range');
        Route::post('/sync/accounts/{calendarAccountId}/recover', RecoverCalendarAccountSyncController::class)->middleware('internal.operation:sync.recover');
        Route::post('/sync/jobs/{syncJobId}/reprocess', RequestReprocessSyncJobController::class)->middleware('internal.operation:sync.job.reprocess');
    });
});
