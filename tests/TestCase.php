<?php

namespace Tests;

use App\Application\Auth\DTOs\OperationalActor;
use App\Application\Auth\Services\AuthSessionTokenService;
use App\Infrastructure\Persistence\Models\ApiConsumerModel;
use App\Support\Http\AdminSessionCookie;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        $this->assertSafeTestingDatabase($app);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('cache.default', 'array');
        config()->set('queue.default', 'sync');
        config()->set('services.entra_organization.auto_resolution_enabled', false);
        config()->set('services.entra_organization.group_classification_rules', [
            ['type' => 'team', 'name_prefix' => 'Equipe '],
            ['type' => 'sector', 'name_prefix' => 'Setor '],
        ]);
        config()->set('internal_auth.reject_placeholder_credentials', false);
        config()->set('internal_auth.rate_limit_per_minute', 10000);
        config()->set('app_auth.login_rate_limit_per_minute', 10000);
        config()->set('app_auth.refresh_rate_limit_per_minute', 10000);
        config()->set('admin.auth.rate_limits.login.max_attempts', 10000);
        config()->set('admin.auth.rate_limits.entra.max_attempts', 10000);
        config()->set('admin.auth.rate_limits.refresh.max_attempts', 10000);
        config()->set('admin.auth.expose_token_in_response', true);
        config()->set('admin.auth.cookie.secure', false);
        config()->set('internal_auth.consumers', [
            'calendar_global' => [
                'consumer_id' => 'calendar_global',
                'entra_app_id' => 'calendar-global-app-id',
                'source_system' => 'calendar_global',
                'enabled' => true,
                'scopes' => [
                    'events.read',
                    'events.write',
                    'events.respond',
                    'events.cancel',
                    'events.forward',
                    'sync.read',
                    'sync.admin',
                ],
                'capabilities' => ['organization_override' => true],
                'allowed_ips' => [],
                'allowed_cidrs' => [],
                'allow_all_accounts' => true,
                'allowed_event_sources' => ['calendar_global', 'microsoft_graph'],
            ],
            'calendar_global_limited' => [
                'consumer_id' => 'calendar_global',
                'entra_app_id' => 'calendar-global-limited-app-id',
                'source_system' => 'calendar_global',
                'enabled' => true,
                'scopes' => ['events.read'],
                'capabilities' => ['organization_override' => true],
                'allowed_ips' => [],
                'allowed_cidrs' => [],
                'allow_all_accounts' => true,
                'allowed_event_sources' => ['calendar_global', 'microsoft_graph'],
            ],
            'home_office' => [
                'consumer_id' => 'home_office',
                'entra_app_id' => 'home-office-app-id',
                'source_system' => 'home_office',
                'enabled' => true,
                'scopes' => ['events.read', 'events.write', 'sync.read', 'sync.admin'],
                'capabilities' => ['organization_override' => true],
                'allowed_ips' => [],
                'allowed_cidrs' => [],
                'allow_all_accounts' => true,
                'allowed_event_sources' => ['home_office'],
            ],
        ]);
    }

    protected function withAdminSession(string $token): static
    {
        return $this->withCredentials()
            ->withUnencryptedCookie(AdminSessionCookie::name(), $token);
    }

    private function assertSafeTestingDatabase($app): void
    {
        $defaultConnection = (string) $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$defaultConnection}.database");

        if (! $app->environment('testing') || $defaultConnection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(sprintf(
                'Unsafe PHPUnit database configuration blocked. Expected APP_ENV=testing with DB_CONNECTION=sqlite and DB_DATABASE=:memory:, got APP_ENV=%s DB_CONNECTION=%s DB_DATABASE=%s.',
                $app->environment(),
                $defaultConnection,
                $database,
            ));
        }
    }

    /**
     * @return array<string, string>
     */
    protected function calendarGlobalHeaders(): array
    {
        return $this->operationalHeadersForConsumer('calendar_global');
    }

    /**
     * @return array<string, string>
     */
    protected function limitedCalendarGlobalHeaders(): array
    {
        return $this->operationalHeadersForConsumer('calendar_global_limited');
    }

    /**
     * @return array<string, string>
     */
    protected function homeOfficeHeaders(): array
    {
        return $this->operationalHeadersForConsumer('home_office');
    }

    /**
     * @return array<string, string>
     */
    protected function operationalHeadersForConsumer(string $consumerKey): array
    {
        $definition = (array) config('internal_auth.consumers.'.$consumerKey, []);

        return [
            'Authorization' => 'Bearer '.$this->operationalTestToken($consumerKey),
            'X-Source-System' => (string) ($definition['source_system'] ?? $consumerKey),
            'Accept' => 'application/json',
        ];
    }

    private function operationalTestToken(string $consumerKey): string
    {
        $definition = (array) config('internal_auth.consumers.'.$consumerKey, []);
        $consumerId = (string) ($definition['consumer_id'] ?? $consumerKey);
        $consumer = ApiConsumerModel::query()->where('consumer_id', $consumerId)->first();
        $testConsumerId = '__test_'.$consumerKey;

        if ($consumer === null) {
            $consumer = ApiConsumerModel::query()->where('consumer_id', $testConsumerId)->first();
        }

        $created = $consumer === null;

        if ($created) {
            $consumer = ApiConsumerModel::query()->create([
                'id' => (string) Str::uuid(),
                'consumer_id' => $testConsumerId,
                'display_name' => $consumerId,
                'entra_app_id' => '__test_'.$consumerKey,
                'source_system' => (string) ($definition['source_system'] ?? $consumerKey),
                'enabled' => true,
                'allow_all_accounts' => (bool) ($definition['allow_all_accounts'] ?? true),
            ]);
        }

        if ($created) {
            $configuredScopes = array_values((array) ($definition['scopes'] ?? []));
            $configuredOperations = array_key_exists('allowed_operations', $definition)
                ? array_values((array) $definition['allowed_operations'])
                : ($consumerKey === 'calendar_global_limited'
                    ? ['events.read']
                    : ['events.read', 'events.create', 'events.update', 'events.delete', 'events.respond', 'events.cancel', 'events.forward', 'sync.read', 'sync.incremental', 'sync.full', 'sync.range', 'sync.recover', 'sync.job.reprocess', 'sync.account.archive', 'telemetry.read']);

            foreach ($configuredScopes as $scope) {
                DB::table('api_consumer_scopes')->insert([
                    'id' => (string) Str::uuid(),
                    'consumer_id' => $consumer->id,
                    'scope' => $scope,
                    'created_at' => now(),
                ]);
            }
            foreach ($configuredOperations as $operation) {
                DB::table('api_consumer_operations')->insert([
                    'id' => (string) Str::uuid(),
                    'consumer_id' => $consumer->id,
                    'operation' => $operation,
                    'created_at' => now(),
                ]);
            }
            foreach ([
                'owner_email' => (array) ($definition['allowed_owner_emails'] ?? []),
                'team_code' => (array) ($definition['allowed_team_codes'] ?? []),
                'sector_code' => (array) ($definition['allowed_sector_codes'] ?? []),
                'event_source' => (array) ($definition['allowed_event_sources'] ?? []),
            ] as $grantType => $values) {
                foreach ($values as $value) {
                    DB::table('api_consumer_grants')->insert([
                        'id' => (string) Str::uuid(),
                        'consumer_id' => $consumer->id,
                        'grant_type' => $grantType,
                        'grant_value' => mb_strtolower((string) $value),
                        'created_at' => now(),
                    ]);
                }
            }
        }

        $scopes = DB::table('api_consumer_scopes')->where('consumer_id', $consumer->id)->pluck('scope')->all();
        $operations = DB::table('api_consumer_operations')->where('consumer_id', $consumer->id)->pluck('operation')->all();

        $session = app(AuthSessionTokenService::class)->issue(new OperationalActor(
            subjectType: 'test_consumer',
            subjectId: null,
            apiConsumerId: (string) $consumer->id,
            consumerId: $consumerId,
            calendarAccountId: null,
            ownerEmail: null,
            sourceSystem: (string) $consumer->source_system,
            authMode: 'local_test_session',
            permissions: $operations,
            scopes: $scopes,
            operations: $operations,
            actorMetadata: [
                'capabilities' => (array) ($definition['capabilities'] ?? []),
            ],
        ));

        return $session->plainToken;
    }
}
