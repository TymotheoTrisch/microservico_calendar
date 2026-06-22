<?php

use App\Http\Controllers\Admin\AcknowledgeAdminReconciliationAlertController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminCalendarAccountSyncController;
use App\Http\Controllers\Admin\AdminConsumerCredentialsController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminHealthController;
use App\Http\Controllers\Admin\AdminSecurityRolesController;
use App\Http\Controllers\Admin\AcknowledgeAdminJobController;
use App\Http\Controllers\Admin\AnalyzeAdminReconciliationEventController;
use App\Http\Controllers\Admin\CreateAdminConsumerController;
use App\Http\Controllers\Admin\CreateAdminCalendarAccountController;
use App\Http\Controllers\Admin\CreateAdminCalendarAccessProfileController;
use App\Http\Controllers\Admin\GetAdminEntraConfigurationController;
use App\Http\Controllers\Admin\GetAdminEventController;
use App\Http\Controllers\Admin\GetAdminEventTelemetryController;
use App\Http\Controllers\Admin\GetAdminAuditLogController;
use App\Http\Controllers\Admin\GetAdminJobController;
use App\Http\Controllers\Admin\GetAdminOrganizationController;
use App\Http\Controllers\Admin\GetAdminReconciliationFindingController;
use App\Http\Controllers\Admin\GetAdminReconciliationSummaryController;
use App\Http\Controllers\Admin\GetAdminSyncStatusController;
use App\Http\Controllers\Admin\IgnoreAdminReconciliationFindingController;
use App\Http\Controllers\Admin\InspectAdminJwtController;
use App\Http\Controllers\Admin\IssueAdminOperationalUserTokenController;
use App\Http\Controllers\Admin\ListAdminAuditLogsController;
use App\Http\Controllers\Admin\ListAdminCalendarAccountOptionsController;
use App\Http\Controllers\Admin\ListAdminCalendarAccessProfilesController;
use App\Http\Controllers\Admin\ListAdminCalendarAccountsController;
use App\Http\Controllers\Admin\ListAdminConsumersController;
use App\Http\Controllers\Admin\ListAdminEventsController;
use App\Http\Controllers\Admin\ListAdminIntegrationErrorsController;
use App\Http\Controllers\Admin\ListAdminJobsController;
use App\Http\Controllers\Admin\ListAdminReconciliationAlertsController;
use App\Http\Controllers\Admin\ListAdminReconciliationFindingsController;
use App\Http\Controllers\Admin\ListAdminSecurityRolesController;
use App\Http\Controllers\Admin\ListAdminSecuritySessionsController;
use App\Http\Controllers\Admin\ListAdminSyncStatusAccountsController;
use App\Http\Controllers\Admin\RehydrateAdminEventController;
use App\Http\Controllers\Admin\RepairAdminEventPublicationController;
use App\Http\Controllers\Admin\ReprocessAdminEventController;
use App\Http\Controllers\Admin\ReprocessAdminJobController;
use App\Http\Controllers\Admin\ResolveAdminIntegrationErrorController;
use App\Http\Controllers\Admin\RevokeAdminSecuritySessionController;
use App\Http\Controllers\Admin\RunAdminReconciliationFindingActionController;
use App\Http\Controllers\Admin\UpdateAdminCalendarAccountAccessController;
use App\Http\Controllers\Admin\UpdateAdminCalendarAccessProfileController;
use App\Http\Controllers\Admin\UpdateAdminConsumerController;
use App\Http\Controllers\Auth\AppSessionController;
use App\Http\Controllers\Auth\AuthTokenController;
use App\Http\Controllers\CalendarView\GetCalendarViewController;
use App\Http\Controllers\Events\CancelCalendarEventController;
use App\Http\Controllers\Events\CreateCalendarEventController;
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
use App\Http\Controllers\Sync\RegisterCalendarAccountController;
use App\Http\Controllers\Sync\RequestFullSyncForCalendarAccountController;
use App\Http\Controllers\Sync\RequestIncrementalSyncForCalendarAccountController;
use App\Http\Controllers\Sync\RequestRangeSyncForCalendarAccountController;
use App\Http\Controllers\Sync\UpdateCalendarAccountController;
use App\Http\Controllers\Sync\RequestReprocessSyncJobController;
use Illuminate\Support\Facades\Route;

Route::prefix('health')->group(function (): void {
    Route::get('/live', LiveHealthCheckController::class);
    Route::get('/ready', ReadyHealthCheckController::class);
});

Route::prefix('auth')->group(function (): void {
    Route::post('/token', AuthTokenController::class)->middleware('app.auth.rate_limit:login');
    Route::post('/refresh', [AppSessionController::class, 'refresh'])->middleware('app.auth.rate_limit:refresh');
    Route::middleware('app.auth')->group(function (): void {
        Route::get('/me', [AppSessionController::class, 'me']);
        Route::post('/logout', [AppSessionController::class, 'logout']);
    });
});

Route::prefix('admin')->middleware('admin.security_headers')->group(function (): void {
    Route::post('/auth/login', [AdminAuthController::class, 'login'])->middleware('admin.auth.rate_limit:login');
    Route::post('/auth/entra-login', [AdminAuthController::class, 'entraLogin'])->middleware('admin.auth.rate_limit:entra');
    Route::post('/auth/refresh', [AdminAuthController::class, 'refresh'])->middleware('admin.auth.rate_limit:refresh');

    Route::middleware('admin.auth')->group(function (): void {
        Route::post('/auth/logout', [AdminAuthController::class, 'logout']);
        Route::get('/auth/me', [AdminAuthController::class, 'me']);
        Route::post('/auth/change-password', [AdminAuthController::class, 'changePassword']);
        Route::get('/health', AdminHealthController::class)->middleware('admin.permission:admin.health.read');
        Route::get('/dashboard', AdminDashboardController::class)->middleware('admin.permission:admin.dashboard.read');
        Route::get('/events', ListAdminEventsController::class)->middleware('admin.permission:admin.events.read');
        Route::get('/events/{eventId}', GetAdminEventController::class)->middleware('admin.permission:admin.events.read');
        Route::get('/events/{eventId}/telemetry', GetAdminEventTelemetryController::class)->middleware('admin.permission:admin.events.inspect');
        Route::post('/events/{eventId}/reprocess', ReprocessAdminEventController::class)->middleware('admin.permission:admin.events.reprocess');
        Route::post('/events/{eventId}/rehydrate', RehydrateAdminEventController::class)->middleware('admin.permission:admin.events.rehydrate');
        Route::post('/events/{eventId}/repair-publication', RepairAdminEventPublicationController::class)->middleware('admin.permission:admin.events.repair');
        Route::get('/sync-status', GetAdminSyncStatusController::class)->middleware('admin.permission:admin.sync.read');
        Route::get('/sync-status/accounts', ListAdminSyncStatusAccountsController::class)->middleware('admin.permission:admin.sync.read');
        Route::get('/calendar-accounts', ListAdminCalendarAccountsController::class)->middleware('admin.permission:admin.graph.read');
        Route::get('/calendar-accounts/options', ListAdminCalendarAccountOptionsController::class)->middleware('admin.permission:admin.graph.read');
        Route::post('/calendar-accounts', CreateAdminCalendarAccountController::class)->middleware('admin.permission:admin.calendar_access.manage');
        Route::patch('/calendar-accounts/{id}', UpdateAdminCalendarAccountAccessController::class)->middleware('admin.permission:admin.calendar_access.manage');
        Route::post('/calendar-accounts/{id}/sync-full', [AdminCalendarAccountSyncController::class, 'full'])->middleware('admin.permission:admin.sync.execute');
        Route::post('/calendar-accounts/{id}/sync-incremental', [AdminCalendarAccountSyncController::class, 'incremental'])->middleware('admin.permission:admin.sync.execute');
        Route::post('/calendar-accounts/{id}/sync-range', [AdminCalendarAccountSyncController::class, 'range'])->middleware('admin.permission:admin.sync.execute');
        Route::post('/calendar-accounts/{id}/recover', [AdminCalendarAccountSyncController::class, 'recover'])->middleware('admin.permission:admin.sync.execute');
        Route::get('/jobs', ListAdminJobsController::class)->middleware('admin.permission:admin.jobs.read');
        Route::get('/jobs/{syncJobId}', GetAdminJobController::class)->middleware('admin.permission:admin.jobs.read');
        Route::post('/jobs/{syncJobId}/acknowledge', AcknowledgeAdminJobController::class)->middleware('admin.permission:admin.jobs.read');
        Route::post('/jobs/{syncJobId}/reprocess', ReprocessAdminJobController::class)->middleware('admin.permission:admin.jobs.retry');
        Route::get('/reconciliation/summary', GetAdminReconciliationSummaryController::class)->middleware('admin.permission:admin.reconciliation.read');
        Route::get('/reconciliation/alerts', ListAdminReconciliationAlertsController::class)->middleware('admin.permission:admin.reconciliation.read');
        Route::post('/reconciliation/alerts/{id}/acknowledge', AcknowledgeAdminReconciliationAlertController::class)->middleware('admin.permission:admin.reconciliation.execute');
        Route::get('/reconciliation/findings', ListAdminReconciliationFindingsController::class)->middleware('admin.permission:admin.reconciliation.read');
        Route::get('/reconciliation/findings/{id}', GetAdminReconciliationFindingController::class)->middleware('admin.permission:admin.reconciliation.read');
        Route::post('/reconciliation/events/{eventId}/analyze', AnalyzeAdminReconciliationEventController::class)->middleware('admin.permission:admin.reconciliation.read');
        Route::post('/reconciliation/findings/{id}/run-action', RunAdminReconciliationFindingActionController::class)->middleware('admin.permission:admin.reconciliation.execute');
        Route::post('/reconciliation/findings/{id}/ignore', IgnoreAdminReconciliationFindingController::class)->middleware('admin.permission:admin.reconciliation.ignore');
        Route::get('/integration-errors', ListAdminIntegrationErrorsController::class)->middleware('admin.permission:admin.audit.read');
        Route::post('/integration-errors/{id}/resolve', ResolveAdminIntegrationErrorController::class)->middleware('admin.permission:admin.audit.read');
        Route::get('/audit-logs', ListAdminAuditLogsController::class)->middleware('admin.permission:admin.audit.read');
        Route::get('/audit-logs/{auditLogId}', GetAdminAuditLogController::class)->middleware('admin.permission:admin.audit.read');
        Route::get('/consumers', ListAdminConsumersController::class)->middleware('admin.permission:admin.consumers.manage');
        Route::post('/consumers', CreateAdminConsumerController::class)->middleware('admin.permission:admin.consumers.manage');
        Route::patch('/consumers/{id}', UpdateAdminConsumerController::class)->middleware('admin.permission:admin.consumers.manage');
        Route::get('/consumers/{id}/credentials', [AdminConsumerCredentialsController::class, 'index'])->middleware('admin.permission:admin.consumers.manage');
        Route::post('/consumers/{id}/credentials', [AdminConsumerCredentialsController::class, 'store'])->middleware('admin.permission:admin.consumers.manage');
        Route::post('/consumers/{id}/credentials/{credentialId}/revoke', [AdminConsumerCredentialsController::class, 'revoke'])->middleware('admin.permission:admin.consumers.manage');
        Route::get('/organization', GetAdminOrganizationController::class)->middleware('admin.permission:admin.sync.read');
        Route::get('/entra-configuration', GetAdminEntraConfigurationController::class)->middleware('admin.permission:admin.health.read');
        Route::get('/security/sessions', ListAdminSecuritySessionsController::class)->middleware('admin.permission:admin.security.read');
        Route::post('/security/sessions/{id}/revoke', RevokeAdminSecuritySessionController::class)->middleware('admin.permission:admin.sessions.manage');
        Route::get('/security/roles', ListAdminSecurityRolesController::class)->middleware('admin.permission:admin.security.read');
        Route::get('/security/roles/{id}', [AdminSecurityRolesController::class, 'show'])->middleware('admin.permission:admin.security.read');
        Route::patch('/security/roles/{id}/permissions', [AdminSecurityRolesController::class, 'updatePermissions'])->middleware('admin.permission:admin.roles.manage');
        Route::get('/security/calendar-access-profiles', ListAdminCalendarAccessProfilesController::class)->middleware('admin.permission:admin.security.read');
        Route::post('/security/calendar-access-profiles', CreateAdminCalendarAccessProfileController::class)->middleware('admin.permission:admin.calendar_access.manage');
        Route::patch('/security/calendar-access-profiles/{id}', UpdateAdminCalendarAccessProfileController::class)->middleware('admin.permission:admin.calendar_access.manage');
        Route::post('/security/jwt/inspect', InspectAdminJwtController::class)->middleware('admin.permission:admin.security.read');
        Route::post('/security/operational-token-test', IssueAdminOperationalUserTokenController::class)
            ->middleware(['admin.permission:admin.tokens.manage', 'admin.auth.rate_limit:operational_token_test']);
    });
});

Route::middleware(['operational.auth', 'internal.origin', 'internal.rate_limit', 'internal.audit'])->group(function (): void {
    Route::middleware(['internal.consumer'])->group(function (): void {
        Route::get('/events', ListCalendarEventsController::class)->middleware(['internal.scope:events.read', 'internal.operation:events.read']);
        Route::post('/events', CreateCalendarEventController::class)->middleware(['internal.scope:events.write', 'internal.operation:events.create']);
        Route::get('/events/{eventId}', GetCalendarEventController::class)->middleware(['internal.scope:events.read', 'internal.operation:events.read']);
        Route::patch('/events/{eventId}', UpdateCalendarEventController::class)->middleware(['internal.scope:events.write', 'internal.operation:events.update']);
        Route::delete('/events/{eventId}', DeleteCalendarEventController::class)->middleware(['internal.scope:events.write', 'internal.operation:events.delete']);
        Route::post('/events/{eventId}/respond', RespondToCalendarEventController::class)->middleware(['internal.scope:events.respond', 'internal.operation:events.respond']);
        Route::post('/events/{eventId}/cancel', CancelCalendarEventController::class)->middleware(['internal.scope:events.cancel', 'internal.operation:events.cancel']);
        Route::post('/events/{eventId}/forward', ForwardCalendarEventController::class)->middleware(['internal.scope:events.forward', 'internal.operation:events.forward']);
        Route::get('/events/{eventId}/telemetry', GetCalendarEventTelemetryController::class)->middleware(['internal.scope:sync.read', 'internal.operation:telemetry.read']);
        Route::get('/calendar-view', GetCalendarViewController::class)->middleware(['internal.scope:events.read', 'internal.operation:events.read']);
    });

    Route::get('/sync-status', GetSyncStatusController::class)
        ->middleware(['internal.consumer', 'internal.scope:sync.read', 'internal.operation:sync.read']);
});

Route::middleware(['operational.auth', 'internal.origin', 'internal.rate_limit', 'internal.audit'])->group(function (): void {
    Route::middleware(['internal.consumer', 'internal.scope:sync.admin'])->group(function (): void {
        Route::post('/calendar-accounts', RegisterCalendarAccountController::class);
        Route::patch('/calendar-accounts/{id}', UpdateCalendarAccountController::class);
        Route::delete('/sync/accounts/{calendarAccountId}', ArchiveCalendarAccountController::class)->middleware('internal.operation:sync.account.archive');
        Route::post('/sync/accounts/{calendarAccountId}/full', RequestFullSyncForCalendarAccountController::class)->middleware('internal.operation:sync.full');
        Route::post('/sync/accounts/{calendarAccountId}/incremental', RequestIncrementalSyncForCalendarAccountController::class)->middleware('internal.operation:sync.incremental');
        Route::post('/sync/accounts/{calendarAccountId}/range', RequestRangeSyncForCalendarAccountController::class)->middleware('internal.operation:sync.range');
        Route::post('/sync/accounts/{calendarAccountId}/recover', RecoverCalendarAccountSyncController::class)->middleware('internal.operation:sync.recover');
        Route::post('/sync/jobs/{syncJobId}/reprocess', RequestReprocessSyncJobController::class)->middleware('internal.operation:sync.job.reprocess');
    });
});
