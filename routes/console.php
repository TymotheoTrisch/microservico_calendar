<?php

use App\Application\Admin\Actions\AdminAuthTokenService;
use App\Application\Admin\Actions\AdminUserManagementService;
use App\Application\Auth\Services\AuthTokenGenerator;
use App\Application\Auth\Services\ServiceCredentialHasher;
use App\Application\Services\CalendarEventReconciliationService;
use App\Application\Services\ConsumerRegistry;
use App\Application\Services\EntraOrganizationGroupSyncService;
use App\Application\Services\GraphIncompleteEventRehydrationService;
use App\Application\Services\SyncAdministrationService;
use App\Infrastructure\Persistence\Models\ApiConsumerCredentialModel;
use App\Infrastructure\Persistence\Models\AuthSessionModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('sync:incremental-all', function (): void {
    /** @var SyncAdministrationService $service */
    $service = app(SyncAdministrationService::class);
    $queued = $service->requestIncrementalSyncForAll('calendar_global');

    $this->info("Queued {$queued} incremental sync job(s).");
});

Artisan::command('sync:classify-obsolete-failed-jobs
    {--dry-run : Report obsolete failed jobs without writing}
    {--apply : Mark obsolete failed jobs as superseded and normalize expired delta errors}
    {--disable-invalid-accounts : Disable sync for accounts that Microsoft Graph reports as invalid or mailbox-disabled}
    {--limit=1000 : Maximum jobs to update per execution}', function (): int {
    $apply = (bool) $this->option('apply');
    $dryRun = (bool) $this->option('dry-run');
    $disableInvalidAccounts = (bool) $this->option('disable-invalid-accounts');

    if ($apply === $dryRun) {
        $this->error('Inform exactly one of --dry-run or --apply.');

        return self::FAILURE;
    }

    $limit = max(1, min(10000, (int) $this->option('limit')));
    $expiredQuery = DB::table('sync_jobs')
        ->where('status', 'failed')
        ->whereIn('job_type', ['sync_incremental_account', 'sync_full_account'])
        ->where(function ($query): void {
            $query->where('error_code', 'GRAPH_DELTA_TOKEN_EXPIRED')
                ->orWhere(function ($inner): void {
                    $inner->where('error_code', 'GRAPH_PERMANENT_ERROR')
                        ->where(function ($message): void {
                            $message->where('error_message', 'like', '%SyncStateNotFound%')
                                ->orWhere('error_message', 'like', '%410 Gone%')
                                ->orWhere('error_message', 'like', '%deltatoken%');
                        });
                });
        });

    $expiredCount = (clone $expiredQuery)->count();
    $accountIds = (clone $expiredQuery)
        ->whereNotNull('calendar_account_id')
        ->distinct()
        ->pluck('calendar_account_id')
        ->all();

    $latestIds = [];
    foreach ($accountIds as $accountId) {
        $latestId = (clone $expiredQuery)
            ->where('calendar_account_id', $accountId)
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->value('id');

        if ($latestId !== null) {
            $latestIds[] = $latestId;
        }
    }

    $obsoleteIds = (clone $expiredQuery)
        ->whereNotIn('id', $latestIds)
        ->orderBy('updated_at')
        ->limit($limit)
        ->pluck('id')
        ->all();

    if ($apply && $obsoleteIds !== []) {
        DB::table('sync_jobs')
            ->whereIn('id', $obsoleteIds)
            ->update([
                'status' => 'superseded',
                'error_code' => 'GRAPH_DELTA_TOKEN_EXPIRED',
                'error_message' => DB::raw("coalesce(error_message, 'Expired Microsoft Graph delta checkpoint was superseded by a newer failed job.')"),
                'updated_at' => now(),
            ]);
    }

    $invalidGraphAccountQuery = DB::table('sync_jobs')
        ->where('status', 'failed')
        ->whereIn('job_type', ['sync_incremental_account', 'sync_full_account'])
        ->where('error_code', 'GRAPH_PERMANENT_ERROR')
        ->where(function ($query): void {
            $query->where('error_message', 'like', '%ErrorInvalidUser%')
                ->orWhere('error_message', 'like', '%MailboxNotEnabledForRESTAPI%')
                ->orWhere('error_message', 'like', '%requested user%is invalid%')
                ->orWhere('error_message', 'like', '%mailbox is either inactive, soft-deleted%');
        });

    $invalidGraphAccountCount = (clone $invalidGraphAccountQuery)->count();
    $invalidGraphAccountIds = (clone $invalidGraphAccountQuery)
        ->whereNotNull('calendar_account_id')
        ->distinct()
        ->pluck('calendar_account_id')
        ->all();

    $latestInvalidGraphJobIds = [];
    foreach ($invalidGraphAccountIds as $accountId) {
        $latestId = (clone $invalidGraphAccountQuery)
            ->where('calendar_account_id', $accountId)
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->value('id');

        if ($latestId !== null) {
            $latestInvalidGraphJobIds[] = $latestId;
        }
    }

    $invalidGraphObsoleteIds = (clone $invalidGraphAccountQuery)
        ->whereNotIn('id', $latestInvalidGraphJobIds)
        ->orderBy('updated_at')
        ->limit($limit)
        ->pluck('id')
        ->all();

    if ($apply && $invalidGraphObsoleteIds !== []) {
        DB::table('sync_jobs')
            ->whereIn('id', $invalidGraphObsoleteIds)
            ->update([
                'status' => 'superseded',
                'error_code' => 'GRAPH_INVALID_ACCOUNT',
                'error_message' => DB::raw("coalesce(error_message, 'Microsoft Graph reported that this account is invalid or mailbox-disabled; obsolete failure superseded by the latest account failure.')"),
                'updated_at' => now(),
            ]);
    }

    $invalidAccountsDisabled = 0;
    if ($apply && $disableInvalidAccounts && $invalidGraphAccountIds !== []) {
        $invalidAccountsDisabled = DB::table('calendar_accounts')
            ->whereIn('id', $invalidGraphAccountIds)
            ->where('sync_enabled', true)
            ->update([
                'sync_enabled' => false,
                'requires_resync' => false,
                'checkpoint_status' => 'invalid_account',
                'sync_mode' => 'sync_incremental_account',
                'last_failed_sync_at' => now(),
                'last_sync_error_code' => 'GRAPH_INVALID_ACCOUNT',
                'last_sync_error_message' => 'Microsoft Graph reported that this account is invalid or mailbox-disabled. Sync was disabled until the account is corrected.',
                'updated_at' => now(),
            ]);
    }

    $checkpointsInvalidated = 0;
    if ($apply && $accountIds !== []) {
        DB::table('calendar_accounts')
            ->whereIn('id', $accountIds)
            ->update([
                'requires_resync' => true,
                'checkpoint_status' => 'expired',
                'sync_mode' => 'sync_incremental_account',
                'last_failed_sync_at' => now(),
                'last_sync_error_code' => 'GRAPH_DELTA_TOKEN_EXPIRED',
                'last_sync_error_message' => 'Microsoft Graph delta checkpoint expired; full account sync is required.',
                'updated_at' => now(),
            ]);

        $checkpoints = DB::table('sync_checkpoints')
            ->where('provider', 'microsoft_graph')
            ->whereIn('calendar_account_id', $accountIds)
            ->get(['id', 'metadata']);

        foreach ($checkpoints as $checkpoint) {
            $metadata = json_decode((string) ($checkpoint->metadata ?? '{}'), true);
            $metadata = is_array($metadata) ? $metadata : [];
            $metadata['checkpoint_status'] = 'expired';
            $metadata['invalidated_reason'] = 'GRAPH_DELTA_TOKEN_EXPIRED';
            $metadata['invalidated_by'] = 'sync:classify-obsolete-failed-jobs';
            $metadata['invalidated_at'] = now()->utc()->format('Y-m-d\TH:i:s\Z');

            DB::table('sync_checkpoints')
                ->where('id', $checkpoint->id)
                ->update([
                    'checkpoint_token' => null,
                    'metadata' => json_encode($metadata, JSON_UNESCAPED_SLASHES),
                    'updated_at' => now(),
                ]);
            $checkpointsInvalidated++;
        }
    }

    $this->line(json_encode([
        'dry_run' => $dryRun,
        'expired_delta_failed_jobs' => $expiredCount,
        'accounts_requiring_resync' => count($accountIds),
        'checkpoints_invalidated' => $checkpointsInvalidated,
        'latest_failed_jobs_preserved' => count($latestIds),
        'obsolete_jobs_matched' => count($obsoleteIds),
        'obsolete_jobs_marked_superseded' => $apply ? count($obsoleteIds) : 0,
        'invalid_graph_account_failed_jobs' => $invalidGraphAccountCount,
        'invalid_graph_accounts' => count($invalidGraphAccountIds),
        'latest_invalid_graph_failed_jobs_preserved' => count($latestInvalidGraphJobIds),
        'invalid_graph_obsolete_jobs_matched' => count($invalidGraphObsoleteIds),
        'invalid_graph_obsolete_jobs_marked_superseded' => $apply ? count($invalidGraphObsoleteIds) : 0,
        'invalid_graph_accounts_sync_disabled' => $invalidAccountsDisabled,
        'disable_invalid_accounts' => $disableInvalidAccounts,
        'limit' => $limit,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Artisan::command('ops:inspect-operational-timezones
    {--dry-run : Inspect operational timestamp columns without writing}', function (): int {
    if (! (bool) $this->option('dry-run')) {
        $this->error('This command is read-only. Run with --dry-run.');

        return self::FAILURE;
    }

    $tables = [
        'sync_jobs',
        'sync_checkpoints',
        'audit_logs',
        'integration_errors',
        'calendar_event_reconciliation_findings',
        'reconciliation_alerts',
        'admin_sessions',
        'admin_users',
        'calendar_accounts',
    ];

    $columns = DB::table('information_schema.columns')
        ->select(['table_name', 'column_name', 'data_type'])
        ->where('table_schema', 'public')
        ->whereIn('table_name', $tables)
        ->where(function ($query): void {
            $query->where('column_name', 'like', '%_at')
                ->orWhereIn('column_name', ['created_at', 'updated_at']);
        })
        ->orderBy('table_name')
        ->orderBy('column_name')
        ->get();

    $suspicious = $columns
        ->filter(static fn ($column): bool => $column->data_type !== 'timestamp with time zone')
        ->values()
        ->map(static fn ($column): array => [
            'table' => $column->table_name,
            'column' => $column->column_name,
            'data_type' => $column->data_type,
        ])
        ->all();

    $samples = [];
    foreach ($tables as $table) {
        if (! DB::getSchemaBuilder()->hasTable($table)) {
            continue;
        }

        $samples[$table] = DB::table($table)->count();
    }

    $this->line(json_encode([
        'dry_run' => true,
        'database_timezone' => DB::selectOne("select current_setting('TimeZone') as timezone")?->timezone,
        'application_timezone' => config('app.timezone'),
        'operational_tables' => $samples,
        'timestamp_columns_checked' => $columns->count(),
        'suspicious_columns' => $suspicious,
        'events_table_excluded' => true,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Artisan::command('ops:normalize-operational-timezones
    {--dry-run : Report operational timestamp normalization without writing}
    {--apply : Convert operational timestamps previously stored as local wall-clock UTC}
    {--confirm= : Required with --apply; use normalize-operational-timezones}
    {--force-repeat : Allow a repeated apply after a previous normalization marker}', function (): int {
    $apply = (bool) $this->option('apply');
    $dryRun = (bool) $this->option('dry-run');

    if ($apply === $dryRun) {
        $this->error('Inform exactly one of --dry-run or --apply.');

        return self::FAILURE;
    }

    if ($apply && (string) $this->option('confirm') !== 'normalize-operational-timezones') {
        $this->error('Use --confirm=normalize-operational-timezones to apply.');

        return self::FAILURE;
    }

    $markerOperation = 'operational_timezone_normalization_applied';
    if ($apply && ! (bool) $this->option('force-repeat')) {
        $alreadyApplied = DB::table('audit_logs')
            ->where('operation_type', $markerOperation)
            ->where('entity_type', 'operational_timezone')
            ->where('status', 'completed')
            ->exists();

        if ($alreadyApplied) {
            $this->error('Operational timezone normalization was already applied. Use --force-repeat only after a fresh dry-run and explicit DBA review.');

            return self::FAILURE;
        }
    }

    $timezone = (string) config('database.connections.pgsql.timezone', config('app.timezone', 'UTC'));
    $tables = [
        'sync_jobs',
        'sync_checkpoints',
        'audit_logs',
        'integration_errors',
        'calendar_event_reconciliation_findings',
        'reconciliation_alerts',
        'admin_sessions',
        'admin_users',
        'calendar_accounts',
        'event_links',
    ];

    $columns = DB::table('information_schema.columns')
        ->select(['table_name', 'column_name'])
        ->where('table_schema', 'public')
        ->whereIn('table_name', $tables)
        ->where('data_type', 'timestamp with time zone')
        ->where(function ($query): void {
            $query->where('column_name', 'like', '%_at')
                ->orWhereIn('column_name', ['created_at', 'updated_at']);
        })
        ->orderBy('table_name')
        ->orderBy('column_name')
        ->get();

    $summary = [];
    foreach ($columns as $column) {
        $table = (string) $column->table_name;
        $name = (string) $column->column_name;
        $count = DB::table($table)->whereNotNull($name)->count();

        if ($apply && $count > 0) {
            DB::update(
                sprintf(
                    'update "%s" set "%s" = ("%s" at time zone ?) at time zone ? where "%s" is not null',
                    str_replace('"', '""', $table),
                    str_replace('"', '""', $name),
                    str_replace('"', '""', $name),
                    str_replace('"', '""', $name),
                ),
                ['UTC', $timezone],
            );
        }

        $summary[] = [
            'table' => $table,
            'column' => $name,
            'non_null_rows' => $count,
            'updated' => $apply ? $count : 0,
        ];
    }

    if ($apply) {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'source_system' => 'admin',
            'operation_type' => $markerOperation,
            'entity_type' => 'operational_timezone',
            'entity_id' => 'ops:normalize-operational-timezones',
            'status' => 'completed',
            'metadata' => json_encode([
                'timezone_used_to_interpret_stored_wall_clock' => $timezone,
                'events_tables_excluded' => ['calendar_events', 'calendar_event_read_models'],
                'columns' => $summary,
            ], JSON_UNESCAPED_SLASHES),
            'created_at' => now(),
        ]);
    }

    $this->line(json_encode([
        'dry_run' => $dryRun,
        'apply' => $apply,
        'timezone_used_to_interpret_stored_wall_clock' => $timezone,
        'events_tables_excluded' => ['calendar_events', 'calendar_event_read_models'],
        'columns' => $summary,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Artisan::command('graph:rehydrate-incomplete-events
    {--calendar-account-id= : Calendar account UUID}
    {--owner-email= : Calendar account owner email}
    {--from= : Inclusive range start date/time}
    {--to= : Exclusive range end date/time}
    {--dry-run : Report changes without writing}
    {--apply : Persist repaired events}
    {--include-complete : Compare all linked events with Microsoft Graph, including complete events}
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
        includeComplete: (bool) $this->option('include-complete'),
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

    $activeCredentialQuery = ApiConsumerCredentialModel::query()
        ->where('api_consumer_id', $consumer->id)
        ->where('status', 'active')
        ->whereNull('revoked_at')
        ->where(function ($query): void {
            $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
        });

    $this->line(json_encode([
        'consumer_id' => $consumer->consumer_id,
        'display_name' => $consumer->display_name,
        'entra_app_id' => $consumer->entra_app_id,
        'has_legacy_entra_app_id' => trim((string) $consumer->entra_app_id) !== '',
        'source_system' => $consumer->source_system,
        'enabled' => (bool) $consumer->enabled,
        'allow_all_accounts' => (bool) $consumer->allow_all_accounts,
        'active_local_credentials' => (clone $activeCredentialQuery)->count(),
        'last_local_credential_used_at' => ApiConsumerCredentialModel::query()
            ->where('api_consumer_id', $consumer->id)
            ->whereNotNull('last_used_at')
            ->max('last_used_at'),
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

Artisan::command('auth:service-credentials:create
    {consumer_id : Existing api consumer_id}
    {--expires-at= : Optional ISO-8601 expiration timestamp}
    {--name= : Optional credential name for audit/human context}
    {--json : Emit machine-readable JSON}', function (string $consumer_id): int {
    /** @var ConsumerRegistry $registry */
    $registry = app(ConsumerRegistry::class);
    $consumer = $registry->findByConsumerId($consumer_id);

    if ($consumer === null) {
        $this->error('Consumer not found.');

        return self::FAILURE;
    }

    if (! (bool) $consumer->enabled) {
        $this->error('Consumer is disabled.');

        return self::FAILURE;
    }

    $expiresAt = null;
    $rawExpiresAt = trim((string) $this->option('expires-at'));
    if ($rawExpiresAt !== '') {
        try {
            $expiresAt = CarbonImmutable::parse($rawExpiresAt);
        } catch (Throwable) {
            $this->error('Invalid --expires-at value. Use an ISO-8601 timestamp.');

            return self::FAILURE;
        }
    }

    /** @var AuthTokenGenerator $generator */
    $generator = app(AuthTokenGenerator::class);
    /** @var ServiceCredentialHasher $hasher */
    $hasher = app(ServiceCredentialHasher::class);

    $secret = $generator->generate();
    $credentialId = $consumer->consumer_id.'-'.Str::lower(Str::random(16));

    ApiConsumerCredentialModel::query()->create([
        'id' => (string) Str::uuid(),
        'api_consumer_id' => $consumer->id,
        'credential_id' => $credentialId,
        'secret_hash' => $hasher->hash($secret),
        'secret_hint' => $hasher->hint($secret),
        'status' => 'active',
        'expires_at' => $expiresAt,
        'created_by' => trim((string) $this->option('name')) ?: 'artisan',
    ]);

    $payload = [
        'credential_id' => $credentialId,
        'client_secret' => $secret,
        'consumer_id' => $consumer->consumer_id,
        'expires_at' => $expiresAt?->toIso8601String(),
        'secret_hint' => $hasher->hint($secret),
        'warning' => 'Store client_secret now. It is not persisted and cannot be recovered.',
    ];

    if ((bool) $this->option('json')) {
        $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    } else {
        $this->line('credential_id: '.$payload['credential_id']);
        $this->line('client_secret: '.$payload['client_secret']);
        $this->line('consumer_id: '.$payload['consumer_id']);
        $this->line('expires_at: '.($payload['expires_at'] ?? 'null'));
        $this->warn($payload['warning']);
    }

    return self::SUCCESS;
});

Artisan::command('auth:service-credentials:list
    {consumer_id? : Optional api consumer_id}', function (?string $consumer_id = null): int {
    $query = ApiConsumerCredentialModel::query()->with('consumer')->orderBy('created_at');

    if ($consumer_id !== null && trim($consumer_id) !== '') {
        $query->whereHas('consumer', fn ($consumer): mixed => $consumer->where('consumer_id', $consumer_id));
    }

    $items = $query->get()->map(fn (ApiConsumerCredentialModel $credential): array => [
        'credential_id' => $credential->credential_id,
        'consumer_id' => $credential->consumer?->consumer_id,
        'status' => $credential->status,
        'secret_hint' => $credential->secret_hint,
        'expires_at' => $credential->expires_at?->toIso8601String(),
        'last_used_at' => $credential->last_used_at?->toIso8601String(),
        'rotated_at' => $credential->rotated_at?->toIso8601String(),
        'revoked_at' => $credential->revoked_at?->toIso8601String(),
    ])->values()->all();

    $this->line(json_encode(['items' => $items], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Artisan::command('auth:service-credentials:revoke
    {credential_id : Credential id to revoke}
    {--reason= : Revocation reason}', function (string $credential_id): int {
    $credential = ApiConsumerCredentialModel::query()
        ->where('credential_id', $credential_id)
        ->first();

    if ($credential === null) {
        $this->error('Credential not found.');

        return self::FAILURE;
    }

    $credential->forceFill([
        'status' => 'revoked',
        'revoked_at' => now(),
        'revoked_reason' => trim((string) $this->option('reason')) ?: null,
    ])->save();

    $this->line(json_encode([
        'credential_id' => $credential->credential_id,
        'status' => $credential->status,
        'revoked_at' => $credential->revoked_at?->toIso8601String(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Artisan::command('auth:sessions:list', function (): int {
    $items = AuthSessionModel::query()
        ->with(['consumer', 'calendarAccount'])
        ->latest('created_at')
        ->limit(100)
        ->get()
        ->map(fn (AuthSessionModel $session): array => [
            'id' => $session->id,
            'subject_type' => $session->subject_type,
            'api_consumer_id' => $session->consumer?->consumer_id,
            'calendar_account_id' => $session->calendar_account_id,
            'source_system' => $session->source_system,
            'auth_mode' => $session->auth_mode,
            'issued_at' => $session->issued_at?->toIso8601String(),
            'expires_at' => $session->expires_at?->toIso8601String(),
            'revoked_at' => $session->revoked_at?->toIso8601String(),
            'last_seen_at' => $session->last_seen_at?->toIso8601String(),
        ])
        ->values()
        ->all();

    $this->line(json_encode(['items' => $items], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Artisan::command('auth:sessions:prune
    {--retention-days=30 : Retention period after session lifecycle end}
    {--dry-run : Report eligible sessions without deleting}
    {--apply : Delete eligible sessions}', function (): int {
    $dryRun = (bool) $this->option('dry-run');
    $apply = (bool) $this->option('apply');

    if ($dryRun === $apply) {
        $this->error('Inform exactly one of --dry-run or --apply.');

        return self::FAILURE;
    }

    $retentionDays = max(1, min(3650, (int) $this->option('retention-days')));
    $threshold = now()->subDays($retentionDays);
    $query = AuthSessionModel::query()
        ->where(function ($scope) use ($threshold): void {
            $scope->where(function ($revoked) use ($threshold): void {
                $revoked->whereNotNull('revoked_at')->where('revoked_at', '<', $threshold);
            })->orWhere(function ($expired) use ($threshold): void {
                $expired->where('absolute_expires_at', '<', $threshold)
                    ->where(function ($refresh) use ($threshold): void {
                        $refresh->whereNull('refresh_expires_at')->orWhere('refresh_expires_at', '<', $threshold);
                    });
            });
        });

    $eligible = (clone $query)->count();
    $deleted = $apply ? (clone $query)->delete() : 0;

    $this->line(json_encode([
        'retention_days' => $retentionDays,
        'eligible' => $eligible,
        'deleted' => $deleted,
        'mode' => $apply ? 'apply' : 'dry-run',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Artisan::command('calendar:reconcile-events
    {--dry-run : Report findings without writing}
    {--apply : Persist findings and optionally run safe actions}
    {--owner-email= : Restrict by owner email}
    {--calendar-account-id= : Restrict by calendar account UUID}
    {--event-id= : Restrict by calendar event UUID}
    {--from= : Inclusive starts_at lower bound}
    {--to= : Inclusive starts_at upper bound}
    {--severity= : Restrict output to info|warning|error|critical}
    {--status=open : Operational status filter for persisted findings}
    {--only-auto-repairable : Restrict findings to policy-approved auto-repair candidates}
    {--manual-review-only : Restrict findings to manual review cases}
    {--json : Emit machine-readable JSON only}
    {--scheduler-run : Mark execution as scheduler-owned for audit}
    {--limit=100 : Maximum events to scan}
    {--auto-repair : Run only auto-repairable and safe actions}', function (): int {
    $apply = (bool) $this->option('apply');
    $dryRun = (bool) $this->option('dry-run');

    if ($apply === $dryRun) {
        $this->error('Inform exactly one of --dry-run or --apply.');

        return self::FAILURE;
    }

    /** @var CalendarEventReconciliationService $service */
    $service = app(CalendarEventReconciliationService::class);
    $result = $service->reconcile([
        'owner_email' => $this->option('owner-email') !== null ? (string) $this->option('owner-email') : null,
        'calendar_account_id' => $this->option('calendar-account-id') !== null ? (string) $this->option('calendar-account-id') : null,
        'event_id' => $this->option('event-id') !== null ? (string) $this->option('event-id') : null,
        'from' => $this->option('from') !== null ? (string) $this->option('from') : null,
        'to' => $this->option('to') !== null ? (string) $this->option('to') : null,
        'severity' => $this->option('severity') !== null ? (string) $this->option('severity') : null,
        'status' => $this->option('status') !== null ? (string) $this->option('status') : null,
        'only_auto_repairable' => (bool) $this->option('only-auto-repairable'),
        'manual_review_only' => (bool) $this->option('manual-review-only'),
        'scheduler_run' => (bool) $this->option('scheduler-run'),
        'limit' => (int) $this->option('limit'),
    ], $apply, (bool) $this->option('auto-repair'));

    $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Artisan::command('admin:sync-roles', function (): int {
    /** @var AdminAuthTokenService $service */
    $service = app(AdminAuthTokenService::class);
    $count = $service->syncDefaultRoles();

    $this->line(json_encode([
        'roles_synced' => $count,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Artisan::command('admin:bootstrap-user
    {--email= : Admin email}
    {--name= : Admin display name}
    {--entra-object-id= : Microsoft Entra object id}
    {--password= : Local admin password}
    {--role=platform_admin : Admin role name}
    {--active=1 : 1 keeps the user active, 0 disables it}
    {--must-change-password : Mark the user to change password on next login}', function (): int {
    $email = trim((string) $this->option('email'));
    $name = trim((string) $this->option('name'));
    $entraObjectId = trim((string) $this->option('entra-object-id'));
    $password = (string) $this->option('password');
    $role = trim((string) $this->option('role')) ?: 'platform_admin';
    $active = in_array(strtolower(trim((string) $this->option('active'))), ['1', 'true', 'yes', 'on'], true);
    $mustChangePassword = (bool) $this->option('must-change-password');

    if ($email === '' || $name === '') {
        $this->error('Options --email and --name are required.');

        return self::FAILURE;
    }

    /** @var AdminAuthTokenService $service */
    $service = app(AdminAuthTokenService::class);
    $user = $service->bootstrapUser($email, $name, $entraObjectId !== '' ? $entraObjectId : null, $role, $password !== '' ? $password : null, $active, $mustChangePassword);

    $this->line(json_encode([
        'id' => $user->id,
        'email' => $user->email,
        'name' => $user->name,
        'entra_object_id' => $user->entra_object_id,
        'status' => $user->status,
        'has_local_password' => trim((string) $user->password_hash) !== '',
        'must_change_password' => (bool) $user->must_change_password,
        'roles' => $user->roles->pluck('name')->values()->all(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Artisan::command('admin:list-users
    {--status= : Filter by active or disabled}
    {--role= : Filter by role}
    {--email= : Filter by email}', function (): int {
    /** @var AdminUserManagementService $service */
    $service = app(AdminUserManagementService::class);
    $result = $service->listUsers([
        'status' => $this->option('status'),
        'role' => $this->option('role'),
        'email' => $this->option('email'),
        'per_page' => 100,
    ]);

    $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return self::SUCCESS;
});

Schedule::command('sync:incremental-all')
    ->cron((string) config('services.sync.incremental_schedule_cron', '*/5 * * * *'))
    ->withoutOverlapping();

Schedule::command('auth:sessions:prune --retention-days=30 --apply')
    ->daily()
    ->withoutOverlapping();

if ((bool) config('services.reconciliation.scheduler_enabled', false)) {
    $interval = max(1, min(59, (int) config('services.reconciliation.scheduler_interval_minutes', 15)));
    $batchSize = max(1, min(500, (int) config('services.reconciliation.batch_size', 500)));
    $command = "calendar:reconcile-events --apply --scheduler-run --limit={$batchSize} --json";

    if ((bool) config('services.reconciliation.auto_repair_enabled', false)) {
        $command .= ' --auto-repair';
    }

    Schedule::command($command)
        ->cron("*/{$interval} * * * *")
        ->withoutOverlapping((int) config('services.reconciliation.stale_processing_minutes', 30));
}
