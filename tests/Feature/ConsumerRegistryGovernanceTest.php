<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Application\Services\ConsumerRegistry;
use Tests\TestCase;

class ConsumerRegistryGovernanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolver_authenticates_consumer_from_database_by_entra_app_id(): void
    {
        $this->persistConsumer(scopes: ['events.read'], allowAllAccounts: true);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertOk();
    }

    public function test_database_consumer_takes_precedence_over_config(): void
    {
        $this->persistConsumer(scopes: ['events.read'], allowAllAccounts: true);
        $this->createCalendarAccount('db-precedence@example.test', 'team-a', null);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->eventPayload('db-precedence@example.test'))
            ->assertForbidden()
            ->assertJsonPath('error_code', 'INTERNAL_AUTHORIZATION_SCOPE_REQUIRED');
    }

    public function test_config_bootstrap_creates_consumer(): void
    {
        config()->set('internal_auth.consumers', $this->bootstrapConfig());

        $this->artisan('consumers:sync-from-config --apply')->assertExitCode(0);

        $this->assertDatabaseHas('api_consumers', [
            'consumer_id' => 'calendar_global',
            'entra_app_id' => 'calendar-global-app-id',
        ]);
    }

    public function test_config_bootstrap_updates_scopes_operations_and_grants(): void
    {
        config()->set('internal_auth.consumers', $this->bootstrapConfig());
        $this->artisan('consumers:sync-from-config --apply')->assertExitCode(0);
        $consumers = config('internal_auth.consumers');
        $consumers['calendar_global']['scopes'] = ['events.read'];
        $consumers['calendar_global']['allowed_operations'] = ['events.read'];
        $consumers['calendar_global']['allow_all_accounts'] = false;
        $consumers['calendar_global']['allowed_owner_emails'] = ['Owner@Example.TEST'];
        $consumers['calendar_global']['allowed_team_codes'] = ['TEAM-A'];
        $consumers['calendar_global']['allowed_sector_codes'] = ['SECTOR-A'];
        $consumers['calendar_global']['allowed_event_sources'] = ['calendar_global'];
        config()->set('internal_auth.consumers', $consumers);

        $this->artisan('consumers:sync-from-config --apply')->assertExitCode(0);

        $consumerId = DB::table('api_consumers')->where('consumer_id', 'calendar_global')->value('id');
        $this->assertDatabaseHas('api_consumer_scopes', ['consumer_id' => $consumerId, 'scope' => 'events.read']);
        $this->assertDatabaseMissing('api_consumer_scopes', ['consumer_id' => $consumerId, 'scope' => 'events.write']);
        $this->assertDatabaseHas('api_consumer_operations', ['consumer_id' => $consumerId, 'operation' => 'events.read']);
        $this->assertDatabaseHas('api_consumer_grants', ['consumer_id' => $consumerId, 'grant_type' => 'owner_email', 'grant_value' => 'owner@example.test']);
        $this->assertDatabaseHas('api_consumer_grants', ['consumer_id' => $consumerId, 'grant_type' => 'team_code', 'grant_value' => 'team-a']);
        $this->assertDatabaseHas('api_consumer_grants', ['consumer_id' => $consumerId, 'grant_type' => 'sector_code', 'grant_value' => 'sector-a']);
        $this->assertDatabaseHas('api_consumer_grants', ['consumer_id' => $consumerId, 'grant_type' => 'event_source', 'grant_value' => 'calendar_global']);
    }

    public function test_persisted_allow_all_accounts_preserves_broad_access(): void
    {
        $this->createEvent('first@example.test', 'team-a', null);
        $this->createEvent('second@example.test', 'team-b', null);
        $this->persistConsumer(scopes: ['events.read'], allowAllAccounts: true);

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertOk();

        $this->assertCount(2, $response->json('data.items'));
    }

    public function test_disabled_database_consumer_is_rejected(): void
    {
        $this->persistConsumer(scopes: ['events.read'], enabled: false);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'APP_SESSION_CONSUMER_DISABLED');
    }

    public function test_persisted_grants_drive_resource_authorization_and_list_filters(): void
    {
        $allowed = $this->createEvent('allowed@example.test', 'team-allowed', 'sector-allowed');
        $blocked = $this->createEvent('blocked@example.test', 'team-blocked', 'sector-blocked');
        $this->persistConsumer(
            scopes: ['events.read', 'events.write'],
            allowAllAccounts: false,
            ownerEmails: ['allowed@example.test'],
            teamCodes: ['team-allowed'],
            sectorCodes: ['sector-allowed'],
            eventSources: ['calendar_global'],
            operations: ['events.read', 'events.update'],
        );

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $allowed['id'])
            ->assertJsonMissing(['id' => $blocked['id']]);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$blocked['id'], ['title' => 'Blocked'])
            ->assertForbidden();
    }

    public function test_consumer_request_authorization_is_audited_with_operation_and_target(): void
    {
        $event = $this->createEvent('audit.allowed@example.test', 'audit-team', 'audit-sector');
        $this->persistConsumer(
            scopes: ['events.read'],
            allowAllAccounts: false,
            ownerEmails: ['audit.allowed@example.test'],
            eventSources: ['calendar_global'],
            operations: ['events.read'],
        );

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events/'.$event['id'])
            ->assertOk();

        $audit = DB::table('audit_logs')
            ->where('operation_type', 'consumer_request_authorization')
            ->where('status', 'allowed')
            ->where('metadata->method', 'GET')
            ->latest('created_at')
            ->first();

        $this->assertNotNull($audit);
        $metadata = json_decode((string) $audit->metadata, true);
        $this->assertSame('calendar_global', $metadata['consumer_id']);
        $this->assertSame('calendar-global-app-id', $metadata['entra_app_id']);
        $this->assertSame('GET', $metadata['method']);
        $this->assertSame('events.read', $metadata['operation']);
        $this->assertSame($event['id'], $metadata['target']['event_id']);
        $this->assertTrue($metadata['allowed']);
    }

    public function test_consumer_operation_grant_blocks_and_audits_denied_request(): void
    {
        $event = $this->createEvent('operation.denied@example.test', 'audit-team', 'audit-sector');
        $this->persistConsumer(
            scopes: ['events.read', 'events.write'],
            allowAllAccounts: true,
            eventSources: ['calendar_global'],
            operations: ['events.read'],
        );

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->patchJson('/api/events/'.$event['id'], ['title' => 'Denied by operation'])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'INTERNAL_AUTHORIZATION_OPERATION_FORBIDDEN');

        $audit = DB::table('audit_logs')
            ->where('operation_type', 'consumer_request_authorization')
            ->where('status', 'denied')
            ->latest('created_at')
            ->first();

        $this->assertNotNull($audit);
        $metadata = json_decode((string) $audit->metadata, true);
        $this->assertSame('calendar_global', $metadata['consumer_id']);
        $this->assertSame('calendar-global-app-id', $metadata['entra_app_id']);
        $this->assertSame('events.update', $metadata['operation']);
        $this->assertSame($event['id'], $metadata['target']['event_id']);
        $this->assertFalse($metadata['allowed']);
        $this->assertSame('INTERNAL_AUTHORIZATION_OPERATION_FORBIDDEN', $metadata['deny_reason']);
    }

    public function test_bootstrap_dry_run_does_not_change_database(): void
    {
        config()->set('internal_auth.consumers', $this->bootstrapConfig());

        $this->artisan('consumers:sync-from-config --dry-run')->assertExitCode(0);

        $this->assertDatabaseCount('api_consumers', 0);
    }

    public function test_bootstrap_apply_is_idempotent_and_audited(): void
    {
        config()->set('internal_auth.consumers', $this->bootstrapConfig());

        $this->artisan('consumers:sync-from-config --apply')->assertExitCode(0);
        $counts = [
            'consumers' => DB::table('api_consumers')->count(),
            'scopes' => DB::table('api_consumer_scopes')->count(),
            'operations' => DB::table('api_consumer_operations')->count(),
            'grants' => DB::table('api_consumer_grants')->count(),
        ];

        $this->artisan('consumers:sync-from-config --apply')->assertExitCode(0);

        $this->assertSame($counts['consumers'], DB::table('api_consumers')->count());
        $this->assertSame($counts['scopes'], DB::table('api_consumer_scopes')->count());
        $this->assertSame($counts['operations'], DB::table('api_consumer_operations')->count());
        $this->assertSame($counts['grants'], DB::table('api_consumer_grants')->count());
        $this->assertDatabaseHas('audit_logs', [
            'operation_type' => 'consumer_config_created',
            'entity_type' => 'api_consumer',
        ]);
    }

    public function test_bootstrap_reports_exact_missing_required_fields(): void
    {
        config()->set('internal_auth.consumers', [
            'legacy' => [
                'consumer_id' => 'legacy',
                'source_system' => 'calendar_global',
            ],
        ]);

        $this->artisan('consumers:sync-from-config --dry-run')
            ->expectsOutputToContain('entra_app_id')
            ->assertExitCode(0);

        /** @var ConsumerRegistry $registry */
        $registry = app(ConsumerRegistry::class);
        $result = $registry->syncFromConfig((array) config('internal_auth.consumers'), false);

        $this->assertStringContainsString('Expected example', implode("\n", $result->warnings));
    }

    /**
     * @param  array<int, string>  $scopes
     * @param  array<int, string>  $ownerEmails
     * @param  array<int, string>  $teamCodes
     * @param  array<int, string>  $sectorCodes
     * @param  array<int, string>  $eventSources
     * @param  array<int, string>  $operations
     */
    private function persistConsumer(
        array $scopes = ['events.read', 'events.write'],
        bool $allowAllAccounts = true,
        bool $enabled = true,
        array $ownerEmails = [],
        array $teamCodes = [],
        array $sectorCodes = [],
        array $eventSources = ['calendar_global'],
        array $operations = [],
    ): string {
        $id = (string) Str::uuid();
        DB::table('api_consumers')->insert([
            'id' => $id,
            'consumer_id' => 'calendar_global',
            'display_name' => 'Calendar Global DB',
            'entra_app_id' => 'calendar-global-app-id',
            'source_system' => 'calendar_global',
            'enabled' => $enabled,
            'allow_all_accounts' => $allowAllAccounts,
            'description' => null,
            'disabled_at' => $enabled ? null : now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($scopes as $scope) {
            DB::table('api_consumer_scopes')->insert([
                'id' => (string) Str::uuid(),
                'consumer_id' => $id,
                'scope' => $scope,
                'created_at' => now(),
            ]);
        }

        foreach ($operations as $operation) {
            DB::table('api_consumer_operations')->insert([
                'id' => (string) Str::uuid(),
                'consumer_id' => $id,
                'operation' => $operation,
                'created_at' => now(),
            ]);
        }

        foreach ([
            'owner_email' => $ownerEmails,
            'team_code' => $teamCodes,
            'sector_code' => $sectorCodes,
            'event_source' => $eventSources,
        ] as $type => $values) {
            foreach ($values as $value) {
                DB::table('api_consumer_grants')->insert([
                    'id' => (string) Str::uuid(),
                    'consumer_id' => $id,
                    'grant_type' => $type,
                    'grant_value' => mb_strtolower($value),
                    'created_at' => now(),
                ]);
            }
        }

        return $id;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function bootstrapConfig(): array
    {
        return [
            'calendar_global' => [
                'consumer_id' => 'calendar_global',
                'display_name' => 'Calendar Global',
                'entra_app_id' => 'calendar-global-app-id',
                'source_system' => 'calendar_global',
                'enabled' => true,
                'scopes' => ['events.read', 'events.write'],
                'allowed_operations' => ['events.read', 'events.create', 'events.update'],
                'allow_all_accounts' => true,
                'allowed_event_sources' => ['calendar_global', 'microsoft_graph'],
            ],
        ];
    }

    /**
     * @return array{id: string, calendar_account_id: string}
     */
    private function createEvent(string $ownerEmail, ?string $teamCode, ?string $sectorCode): array
    {
        $this->createCalendarAccount($ownerEmail, $teamCode, $sectorCode);

        $response = $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->eventPayload($ownerEmail) + [
                'organization' => [
                    'team_code' => $teamCode,
                    'team_name' => $teamCode,
                    'sector_code' => $sectorCode,
                    'sector_name' => $sectorCode,
                ],
            ]);

        $response->assertCreated();

        return [
            'id' => $response->json('data.id'),
            'calendar_account_id' => $response->json('data.calendar_account_id'),
        ];
    }

    private function createCalendarAccount(string $ownerEmail, ?string $teamCode, ?string $sectorCode): void
    {
        $ownerEmail = mb_strtolower($ownerEmail);

        if (DB::table('calendar_accounts')->where('owner_email', $ownerEmail)->exists()) {
            return;
        }

        $accountId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'calendar_global',
            'provider' => 'microsoft_graph',
            'provider_account_id' => $ownerEmail,
            'provider_calendar_id' => 'calendar-'.$accountId,
            'owner_email' => $ownerEmail,
            'team_code' => $teamCode,
            'team_name' => $teamCode,
            'sector_code' => $sectorCode,
            'sector_name' => $sectorCode,
            'leader_email' => null,
            'external_identifiers' => null,
            'organization_resolution_status' => 'resolved',
            'organization_resolution_source' => 'payload_override',
            'organization_resolved_at' => now(),
            'sync_enabled' => true,
            'panel_access_enabled' => false,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => DB::table('admin_calendar_access_profiles')->where('code', 'global_read_write')->value('id'),
            'last_synced_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function eventPayload(string $ownerEmail): array
    {
        return [
            'owner_email' => $ownerEmail,
            'event_type' => 'personal_event',
            'title' => 'Governance event',
            'starts_at' => '2026-04-08T10:00:00-03:00',
            'ends_at' => '2026-04-08T11:00:00-03:00',
            'timezone' => 'America/Sao_Paulo',
            'is_all_day' => false,
            'external_reference' => 'consumer-governance-'.(string) Str::uuid(),
            'idempotency_key' => 'consumer-governance-'.(string) Str::uuid(),
        ];
    }
}
