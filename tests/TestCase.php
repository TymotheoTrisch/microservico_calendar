<?php

namespace Tests;

use App\Application\DTOs\EntraJwtClaims;
use App\Infrastructure\Security\EntraJwtValidationException;
use App\Infrastructure\Security\MicrosoftEntraJwtValidator;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected const CALENDAR_GLOBAL_TOKEN = 'calendar-global-test-jwt';
    protected const LIMITED_TOKEN = 'limited-calendar-global-test-jwt';
    protected const HOME_OFFICE_TOKEN = 'home-office-test-jwt';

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
        config()->set('internal_auth.entra.tenant_id', 'test-tenant-id');
        config()->set('internal_auth.entra.expected_audience', 'api://calendar-global-api');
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
        $this->bindFakeEntraJwtValidator([
            self::CALENDAR_GLOBAL_TOKEN => 'calendar-global-app-id',
            self::LIMITED_TOKEN => 'calendar-global-limited-app-id',
            self::HOME_OFFICE_TOKEN => 'home-office-app-id',
        ]);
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
        return [
            'Authorization' => 'Bearer '.self::CALENDAR_GLOBAL_TOKEN,
            'X-Source-System' => 'calendar_global',
            'Accept' => 'application/json',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function limitedCalendarGlobalHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.self::LIMITED_TOKEN,
            'X-Source-System' => 'calendar_global',
            'Accept' => 'application/json',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function homeOfficeHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.self::HOME_OFFICE_TOKEN,
            'X-Source-System' => 'home_office',
            'Accept' => 'application/json',
        ];
    }

    /**
     * @param  array<string, string>  $tokenToAppId
     */
    protected function bindFakeEntraJwtValidator(array $tokenToAppId): void
    {
        $this->app->instance(MicrosoftEntraJwtValidator::class, new class($tokenToAppId) extends MicrosoftEntraJwtValidator {
            /**
             * @param  array<string, string>  $tokenToAppId
             */
            public function __construct(private readonly array $tokenToAppId)
            {
            }

            public function validate(string $jwt): EntraJwtClaims
            {
                $appId = $this->tokenToAppId[$jwt] ?? null;

                if ($appId === null) {
                    throw new EntraJwtValidationException(
                        failureType: 'jwt_invalid_signature',
                        errorCode: 'ENTRA_JWT_INVALID_SIGNATURE',
                        message: 'The bearer token signature is invalid.',
                    );
                }

                return new EntraJwtClaims(
                    tenantId: 'test-tenant-id',
                    appId: $appId,
                    authorizedParty: null,
                    roles: [],
                    scopes: [],
                    rawClaims: [
                        'tid' => 'test-tenant-id',
                        'appid' => $appId,
                    ],
                );
            }
        });
    }
}
