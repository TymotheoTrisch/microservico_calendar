<?php

namespace Tests\Feature;

use App\Infrastructure\Security\EntraJwtValidationException;
use App\Infrastructure\Security\MicrosoftEntraJwtValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EntraJwtAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_jwt_authenticates_home_office(): void
    {
        $this
            ->withHeaders($this->homeOfficeHeaders())
            ->getJson('/api/events')
            ->assertOk();
    }

    public function test_valid_jwt_authenticates_calendar_global(): void
    {
        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertOk();
    }

    public function test_jwt_with_invalid_audience_returns_401(): void
    {
        $this->bindFailingValidator('jwt_invalid_audience', 'ENTRA_JWT_INVALID_AUDIENCE', 'The bearer token audience is invalid.');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'ENTRA_JWT_INVALID_AUDIENCE');
    }

    public function test_expired_jwt_returns_401(): void
    {
        $this->bindFailingValidator('jwt_expired', 'ENTRA_JWT_EXPIRED', 'The bearer token is expired.');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'ENTRA_JWT_EXPIRED');
    }

    public function test_jwt_with_invalid_tenant_returns_401(): void
    {
        $this->bindFailingValidator('jwt_invalid_tenant', 'ENTRA_JWT_INVALID_TENANT', 'The bearer token tenant is invalid.');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'ENTRA_JWT_INVALID_TENANT');
    }

    public function test_jwt_with_invalid_signature_returns_401(): void
    {
        $this->bindFailingValidator('jwt_invalid_signature', 'ENTRA_JWT_INVALID_SIGNATURE', 'The bearer token signature is invalid.');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'ENTRA_JWT_INVALID_SIGNATURE');
    }

    public function test_jwt_without_appid_or_azp_returns_401(): void
    {
        $this->bindFailingValidator('jwt_missing_appid', 'ENTRA_JWT_MISSING_APPID', 'The bearer token does not identify a calling application.');

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'ENTRA_JWT_MISSING_APPID');
    }

    public function test_jwt_with_unmapped_appid_returns_401(): void
    {
        $this->bindFakeEntraJwtValidator([
            self::CALENDAR_GLOBAL_TOKEN => 'unmapped-app-id',
        ]);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'ENTRA_JWT_CONSUMER_NOT_MAPPED');
    }

    public function test_disabled_consumer_returns_401(): void
    {
        $consumers = config('internal_auth.consumers');
        $consumers['calendar_global']['enabled'] = false;
        config()->set('internal_auth.consumers', $consumers);

        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->getJson('/api/events')
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'ENTRA_JWT_CONSUMER_DISABLED');
    }

    public function test_authenticated_consumer_still_obeys_internal_scope(): void
    {
        $this
            ->withHeaders($this->limitedCalendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload('limited.scope@example.test'))
            ->assertForbidden()
            ->assertJsonPath('error_code', 'INTERNAL_AUTHORIZATION_SCOPE_REQUIRED');
    }

    public function test_home_office_route_continues_functioning_with_jwt(): void
    {
        $this
            ->withHeaders($this->homeOfficeHeaders())
            ->postJson('/api/events', [
                'owner_email' => 'home.office.jwt@example.test',
                'event_type' => 'home_office',
                'title' => 'Home Office JWT',
                'starts_at' => '2026-04-08T09:00:00-03:00',
                'ends_at' => '2026-04-08T18:00:00-03:00',
                'timezone' => 'America/Sao_Paulo',
                'is_all_day' => false,
                'external_reference' => 'home-office-jwt-'.(string) Str::uuid(),
                'idempotency_key' => 'home-office-jwt-'.(string) Str::uuid(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.source_system', 'home_office');
    }

    public function test_calendar_global_route_continues_functioning_with_jwt(): void
    {
        $this
            ->withHeaders($this->calendarGlobalHeaders())
            ->postJson('/api/events', $this->calendarGlobalPayload('calendar.global.jwt@example.test'))
            ->assertCreated()
            ->assertJsonPath('data.source_system', 'calendar_global');
    }

    private function bindFailingValidator(string $failureType, string $errorCode, string $message): void
    {
        $this->app->instance(MicrosoftEntraJwtValidator::class, new class($failureType, $errorCode, $message) extends MicrosoftEntraJwtValidator {
            public function __construct(
                private readonly string $failureType,
                private readonly string $errorCode,
                private readonly string $message,
            ) {
            }

            public function validate(string $jwt): \App\Application\DTOs\EntraJwtClaims
            {
                throw new EntraJwtValidationException(
                    failureType: $this->failureType,
                    errorCode: $this->errorCode,
                    message: $this->message,
                );
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function calendarGlobalPayload(string $ownerEmail): array
    {
        return [
            'owner_email' => $ownerEmail,
            'event_type' => 'personal_event',
            'title' => 'Calendar Global JWT',
            'starts_at' => '2026-04-08T10:00:00-03:00',
            'ends_at' => '2026-04-08T11:00:00-03:00',
            'timezone' => 'America/Sao_Paulo',
            'is_all_day' => false,
            'external_reference' => 'calendar-global-jwt-'.(string) Str::uuid(),
            'idempotency_key' => 'calendar-global-jwt-'.(string) Str::uuid(),
        ];
    }
}
