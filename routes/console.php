<?php

use App\Application\Services\SyncAdministrationService;
use App\Application\Services\ConsumerRegistry;
use App\Application\Services\EntraOrganizationGroupSyncService;
use App\Application\Services\GraphIncompleteEventRehydrationService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('sync:incremental-all', function (): void {
    /** @var SyncAdministrationService $service */
    $service = app(SyncAdministrationService::class);
    $queued = $service->requestIncrementalSyncForAll('calendar_global');

    $this->info("Queued {$queued} incremental sync job(s).");
});

Artisan::command('graph:rehydrate-incomplete-events
    {--calendar-account-id= : Calendar account UUID}
    {--owner-email= : Calendar account owner email}
    {--from= : Inclusive range start date/time}
    {--to= : Exclusive range end date/time}
    {--dry-run : Report changes without writing}
    {--apply : Persist repaired events}
    {--limit=100 : Maximum events to scan}', function (): int {
        $apply = (bool) $this->option('apply');
        $dryRun = (bool) $this->option('dry-run');

        if ($apply === $dryRun) {
            $this->error('Inform exactly one of --dry-run or --apply.');

            return self::FAILURE;
        }

        /** @var GraphIncompleteEventRehydrationService $service */
        $service = app(GraphIncompleteEventRehydrationService::class);
        $result = $service->rehydrate(
            calendarAccountId: $this->option('calendar-account-id') !== null ? (string) $this->option('calendar-account-id') : null,
            ownerEmail: $this->option('owner-email') !== null ? (string) $this->option('owner-email') : null,
            from: $this->option('from') !== null ? (string) $this->option('from') : null,
            to: $this->option('to') !== null ? (string) $this->option('to') : null,
            apply: $apply,
            limit: (int) $this->option('limit'),
        );

        $this->line(json_encode([
            'dry_run' => $result->dryRun,
            'scanned' => $result->scanned,
            'candidates' => $result->candidates,
            'changed' => $result->changed,
            'ignored' => $result->ignored,
            'failed' => $result->failed,
            'changed_event_ids' => $result->changedEventIds,
            'failures' => $result->failures,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $result->failed > 0 ? self::FAILURE : self::SUCCESS;
    });

Artisan::command('graph:sync-organization-groups', function (): int {
    /** @var EntraOrganizationGroupSyncService $service */
    $service = app(EntraOrganizationGroupSyncService::class);
    $result = $service->sync();

    $this->line(json_encode([
        'groups_read' => $result->groupsRead,
        'members_found' => $result->membersFound,
        'accounts_scanned' => $result->accountsScanned,
        'accounts_updated' => $result->accountsUpdated,
        'conflicts' => $result->conflicts,
        'unresolved' => $result->unresolved,
        'conflict_owner_emails' => $result->conflictOwnerEmails,
        'unresolved_owner_emails' => $result->unresolvedOwnerEmails,
        'failures' => $result->failures,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return $result->failures === [] ? self::SUCCESS : self::FAILURE;
});

Artisan::command('consumers:sync-from-config
    {--dry-run : Report changes without writing}
    {--apply : Persist consumers and grants from INTERNAL_AUTH_CONSUMERS_JSON}', function (): int {
        $apply = (bool) $this->option('apply');
        $dryRun = (bool) $this->option('dry-run');

        if ($apply === $dryRun) {
            $this->error('Inform exactly one of --dry-run or --apply.');

            return self::FAILURE;
        }

        /** @var ConsumerRegistry $registry */
        $registry = app(ConsumerRegistry::class);
        $result = $registry->syncFromConfig((array) config('internal_auth.consumers', []), $apply);

        foreach ($result->warnings as $warning) {
            $this->warn($warning);

            if (str_contains($warning, 'required fields are missing')) {
                $this->warn('Expected example: {"consumer_id":"calendar_global","entra_app_id":"00000000-0000-0000-0000-000000000000","source_system":"calendar_global","enabled":true,"scopes":["events.read"],"allow_all_accounts":false,"allowed_owner_emails":[],"allowed_team_codes":[],"allowed_sector_codes":[],"allowed_event_sources":["calendar_global"],"allowed_operations":["events.read"]}');
            }
        }

        $this->line(json_encode([
            'dry_run' => $result->dryRun,
            'consumers_read' => $result->consumersRead,
            'created_consumers' => $result->createdConsumers,
            'updated_consumers' => $result->updatedConsumers,
            'disabled_consumers' => $result->disabledConsumers,
            'unchanged_consumers' => $result->unchangedConsumers,
            'warnings' => $result->warnings,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    });

Artisan::command('consumers:list', function (): int {
    /** @var ConsumerRegistry $registry */
    $registry = app(ConsumerRegistry::class);
    $items = array_map(static fn ($consumer): array => [
        'consumer_id' => $consumer->consumer_id,
        'display_name' => $consumer->display_name,
        'entra_app_id' => $consumer->entra_app_id,
        'source_system' => $consumer->source_system,
        'enabled' => (bool) $consumer->enabled,
        'allow_all_accounts' => (bool) $consumer->allow_all_accounts,
    ], $registry->all());

    $this->line(json_encode(['items' => $items], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Artisan::command('consumers:show {consumer_id}', function (string $consumer_id): int {
    /** @var ConsumerRegistry $registry */
    $registry = app(ConsumerRegistry::class);
    $consumer = $registry->findByConsumerId($consumer_id);

    if ($consumer === null) {
        $this->error('Consumer not found.');

        return self::FAILURE;
    }

    $this->line(json_encode([
        'consumer_id' => $consumer->consumer_id,
        'display_name' => $consumer->display_name,
        'entra_app_id' => $consumer->entra_app_id,
        'source_system' => $consumer->source_system,
        'enabled' => (bool) $consumer->enabled,
        'allow_all_accounts' => (bool) $consumer->allow_all_accounts,
        'description' => $consumer->description,
        'scopes' => $consumer->scopes->pluck('scope')->values()->all(),
        'operations' => $consumer->operations->pluck('operation')->values()->all(),
        'grants' => $consumer->grants
            ->map(fn ($grant): array => [
                'type' => $grant->grant_type,
                'value' => $grant->grant_value,
            ])
            ->values()
            ->all(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Schedule::command('sync:incremental-all')
    ->cron((string) config('services.sync.incremental_schedule_cron', '*/5 * * * *'))
    ->withoutOverlapping();
