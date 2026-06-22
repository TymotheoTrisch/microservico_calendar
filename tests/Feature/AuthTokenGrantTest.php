<?php

namespace Tests\Feature;

use App\Application\Auth\DTOs\EntraUserClaims;
use App\Application\Auth\Services\ServiceCredentialHasher;
use App\Infrastructure\Persistence\Models\AuthSessionModel;
use App\Infrastructure\Security\AppEntraUserTokenValidator;
use App\Infrastructure\Security\EntraJwtValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthTokenGrantTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_token_trusted_application_grant_returns_token(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');

        $this->postJson('/api/auth/token', [
            'grant_type' => 'trusted_application',
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.auth_mode', 'trusted_application')
            ->assertJsonPath('data.consumer.consumer_id', 'home_office');
    }

    public function test_auth_token_rejects_unknown_grant_type(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');

        $this->postJson('/api/auth/token', [
            'grant_type' => 'unknown',
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])->assertUnprocessable();
    }

    public function test_auth_token_invalid_secret_returns_401(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');

        $this->postJson('/api/auth/token', [
            'grant_type' => 'trusted_application',
            'credential_id' => $credential['credential_id'],
            'client_secret' => 'wrong-secret',
            'source_system' => 'home_office',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'SERVICE_CREDENTIAL_INVALID');
    }

    public function test_auth_token_divergent_source_system_returns_403(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');

        $this->postJson('/api/auth/token', [
            'grant_type' => 'trusted_application',
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'calendar_global',
        ])
            ->assertForbidden()
            ->assertJsonPath('error_code', 'SERVICE_SOURCE_NOT_ALLOWED');
    }

    public function test_trusted_application_user_requires_user_assertion(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');

        $this->postJson('/api/auth/token', [
            'grant_type' => 'trusted_application_user',
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])->assertUnprocessable();
    }

    public function test_trusted_application_user_validates_user_and_returns_local_token(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $claims = $this->claims();
        $accountId = $this->persistCalendarAccount($claims);
        $this->fakeUserValidator(['valid-user-token' => $claims]);

        $response = $this->postJson('/api/auth/token', [
            'grant_type' => 'trusted_application_user',
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
            'user_assertion' => [
                'provider' => 'microsoft_entra',
                'token_type' => 'id_token',
                'token' => 'valid-user-token',
            ],
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.auth_mode', 'trusted_application_user')
            ->assertJsonPath('data.consumer.consumer_id', 'home_office')
            ->assertJsonPath('data.application.consumer_id', 'home_office')
            ->assertJsonPath('data.user.calendar_account_id', $accountId)
            ->assertJsonPath('data.user.email', 'leader@example.test')
            ->assertJsonPath('data.user.calendar_access_profile', 'own_write_team_sector_write');

        $this->assertContains('calendar.events.write.team', $response->json('data.permissions'));
        $this->assertContains('events.write', $response->json('data.scopes'));
        $this->assertContains('events.delete', $response->json('data.operations'));

        $session = AuthSessionModel::query()->firstOrFail();
        $this->assertSame('calendar_account', (string) $session->subject_type);
        $this->assertSame('trusted_application_user', (string) $session->auth_mode);
        $this->assertSame($accountId, (string) $session->calendar_account_id);
        $this->assertNotNull(DB::table('api_consumer_credentials')->where('credential_id', $credential['credential_id'])->value('last_used_at'));
    }

    public function test_trusted_application_user_invalid_user_token_returns_401(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $this->fakeUserValidator([
            'invalid-user-token' => new EntraJwtValidationException(
                'app_user_jwt_invalid_signature',
                'APP_AUTH_USER_ASSERTION_INVALID',
                'invalid',
            ),
        ]);

        $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($credential, 'invalid-user-token'))
            ->assertUnauthorized()
            ->assertJsonPath('error_code', 'APP_AUTH_USER_ASSERTION_INVALID');
    }

    public function test_trusted_application_user_entra_unavailable_returns_503(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $this->fakeUserValidator([
            'unavailable-token' => new EntraJwtValidationException(
                'app_user_jwks_unavailable',
                'APP_AUTH_ENTRA_UNAVAILABLE',
                'unavailable',
            ),
        ]);

        $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($credential, 'unavailable-token'))
            ->assertStatus(503)
            ->assertJsonPath('error_code', 'APP_AUTH_ENTRA_UNAVAILABLE')
            ->assertJsonPath('message', 'Provedor de identidade temporariamente indisponivel.');
    }

    public function test_trusted_application_user_expired_audience_and_tenant_failures_return_401(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $failures = [
            'expired-token' => 'APP_AUTH_USER_ASSERTION_EXPIRED',
            'wrong-audience-token' => 'APP_AUTH_USER_AUDIENCE_INVALID',
            'wrong-tenant-token' => 'APP_AUTH_USER_TENANT_INVALID',
        ];

        $this->fakeUserValidator([
            'expired-token' => new EntraJwtValidationException('test_failure', 'APP_AUTH_USER_ASSERTION_EXPIRED', 'invalid'),
            'wrong-audience-token' => new EntraJwtValidationException('test_failure', 'APP_AUTH_USER_AUDIENCE_INVALID', 'invalid'),
            'wrong-tenant-token' => new EntraJwtValidationException('test_failure', 'APP_AUTH_USER_TENANT_INVALID', 'invalid'),
        ]);

        foreach ($failures as $token => $code) {
            $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($credential, $token))
                ->assertUnauthorized()
                ->assertJsonPath('error_code', $code);
        }
    }

    public function test_trusted_application_user_without_calendar_account_returns_403(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $this->fakeUserValidator(['valid-user-token' => $this->claims()]);

        $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($credential, 'valid-user-token'))
            ->assertForbidden()
            ->assertJsonPath('error_code', 'APP_AUTH_CALENDAR_ACCOUNT_NOT_FOUND');
    }

    public function test_trusted_application_user_disabled_account_returns_403(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $claims = $this->claims();
        $this->persistCalendarAccount($claims, syncEnabled: false);
        $this->fakeUserValidator(['valid-user-token' => $claims]);

        $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($credential, 'valid-user-token'))
            ->assertForbidden()
            ->assertJsonPath('error_code', 'APP_AUTH_CALENDAR_ACCOUNT_DISABLED');
    }

    public function test_trusted_application_user_account_without_profile_returns_403(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $claims = $this->claims();
        $this->persistCalendarAccount($claims, profileCode: null);
        $this->fakeUserValidator(['valid-user-token' => $claims]);

        $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($credential, 'valid-user-token'))
            ->assertForbidden()
            ->assertJsonPath('error_code', 'APP_AUTH_CALENDAR_PROFILE_MISSING');
    }

    public function test_trusted_application_user_links_entra_ids_when_account_is_found_by_email(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $claims = $this->claims(objectId: 'oid-linked', tenantId: 'tenant-linked');
        $accountId = $this->persistCalendarAccount($claims, storeEntraIds: false);
        $this->fakeUserValidator(['valid-user-token' => $claims]);

        $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($credential, 'valid-user-token'))
            ->assertOk();

        $this->assertDatabaseHas('calendar_accounts', [
            'id' => $accountId,
            'entra_object_id' => 'oid-linked',
            'entra_tenant_id' => 'tenant-linked',
        ]);
    }

    public function test_home_office_and_calendar_global_user_grants_use_same_profile_permissions(): void
    {
        $homeOfficeCredential = $this->persistConsumerWithCredential('home_office');
        $calendarGlobalCredential = $this->persistConsumerWithCredential('calendar_global');
        $claims = $this->claims();
        $this->persistCalendarAccount($claims);
        $this->fakeUserValidator([
            'home-office-user-token' => $claims,
            'calendar-global-user-token' => $claims,
        ]);

        $homeOfficePermissions = $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($homeOfficeCredential, 'home-office-user-token'))
            ->assertOk()
            ->json('data.permissions');

        $calendarGlobalPermissions = $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($calendarGlobalCredential, 'calendar-global-user-token', 'calendar_global'))
            ->assertOk()
            ->json('data.permissions');

        $this->assertSame($homeOfficePermissions, $calendarGlobalPermissions);
    }

    public function test_trusted_application_user_response_and_audit_do_not_expose_user_token_or_secret(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $claims = $this->claims();
        $this->persistCalendarAccount($claims);
        $this->fakeUserValidator(['sensitive-user-token' => $claims]);

        $response = $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($credential, 'sensitive-user-token'))
            ->assertOk();

        $this->assertStringNotContainsString('sensitive-user-token', $response->getContent());
        $this->assertStringNotContainsString($credential['secret'], $response->getContent());
        $this->assertStringNotContainsString($credential['secret_hash'], $response->getContent());

        $audit = DB::table('audit_logs')->where('operation_type', 'trusted_application_user_login_succeeded')->first();
        $this->assertNotNull($audit);
        $encodedAudit = json_encode($audit);
        $this->assertStringNotContainsString('sensitive-user-token', $encodedAudit);
        $this->assertStringNotContainsString($credential['secret'], $encodedAudit);
        $this->assertStringNotContainsString($credential['secret_hash'], $encodedAudit);
    }

    public function test_trusted_application_user_refresh_revalidates_account_and_profile(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $claims = $this->claims();
        $accountId = $this->persistCalendarAccount($claims);
        $this->fakeUserValidator(['valid-user-token' => $claims]);
        $token = (string) $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($credential, 'valid-user-token'))
            ->assertOk()
            ->json('data.token');

        DB::table('calendar_accounts')->where('id', $accountId)->update(['sync_enabled' => false]);

        $this->withToken($token)
            ->postJson('/api/auth/refresh')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'APP_SESSION_ACTOR_DISABLED');
    }

    public function test_trusted_application_user_refresh_recalculates_profile_permissions(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $claims = $this->claims();
        $accountId = $this->persistCalendarAccount($claims);
        $this->fakeUserValidator(['valid-user-token' => $claims]);
        $token = (string) $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($credential, 'valid-user-token'))
            ->assertOk()
            ->json('data.token');
        $readOnlyProfileId = DB::table('admin_calendar_access_profiles')->where('code', 'own_read_only')->value('id');
        DB::table('calendar_accounts')->where('id', $accountId)->update(['calendar_access_profile_id' => $readOnlyProfileId]);

        $newToken = (string) $this->withToken($token)->postJson('/api/auth/refresh')->assertOk()->json('data.token');

        $this->withToken($newToken)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonMissing(['events.write'])
            ->assertJsonMissing(['events.create']);
    }

    public function test_auth_me_for_trusted_application_user_exposes_user_identity(): void
    {
        $credential = $this->persistConsumerWithCredential('calendar_global');
        $claims = $this->claims(email: 'leader@example.test', name: 'Lider Operacional');
        $accountId = $this->persistCalendarAccount($claims);
        $this->fakeUserValidator(['valid-user-token' => $claims]);
        $token = (string) $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($credential, 'valid-user-token', 'calendar_global'))
            ->assertOk()
            ->json('data.token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.auth_mode', 'trusted_application_user')
            ->assertJsonPath('data.subject_type', 'calendar_account')
            ->assertJsonPath('data.source_system', 'calendar_global')
            ->assertJsonPath('data.calendar_account_id', $accountId)
            ->assertJsonPath('data.owner_email', 'leader@example.test')
            ->assertJsonPath('data.display_name', 'Lider Operacional Conta')
            ->assertJsonPath('data.user.calendar_account_id', $accountId)
            ->assertJsonPath('data.user.email', 'leader@example.test')
            ->assertJsonPath('data.user.display_name', 'Lider Operacional Conta')
            ->assertJsonPath('data.user.name', 'Lider Operacional');
    }

    public function test_trusted_application_user_refresh_fails_when_profile_is_removed(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $claims = $this->claims();
        $accountId = $this->persistCalendarAccount($claims);
        $this->fakeUserValidator(['valid-user-token' => $claims]);
        $token = (string) $this->postJson('/api/auth/token', $this->trustedApplicationUserPayload($credential, 'valid-user-token'))
            ->assertOk()
            ->json('data.token');
        DB::table('calendar_accounts')->where('id', $accountId)->update(['calendar_access_profile_id' => null]);

        $this->withToken($token)
            ->postJson('/api/auth/refresh')
            ->assertForbidden()
            ->assertJsonPath('error_code', 'APP_SESSION_ACTOR_PROFILE_MISSING');
    }

    public function test_entra_validator_maps_jwks_connection_failure_to_unavailable(): void
    {
        Http::fake(static function (): never {
            throw new ConnectionException('offline');
        });
        $validator = new AppEntraUserTokenValidator(true, 'tenant-id', ['audience-id'], 60);
        $token = $this->jwtSegment(['alg' => 'RS256', 'kid' => 'missing']).'.'
            .$this->jwtSegment(['aud' => 'audience-id']).'.signature';

        try {
            $validator->validate($token);
            $this->fail('Expected EntraJwtValidationException.');
        } catch (EntraJwtValidationException $exception) {
            $this->assertSame('APP_AUTH_ENTRA_UNAVAILABLE', $exception->errorCode);
        }
    }

    public function test_response_and_audit_do_not_expose_secrets(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');

        $response = $this->postJson('/api/auth/token', [
            'grant_type' => 'trusted_application',
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])->assertOk();

        $this->assertStringNotContainsString($credential['secret'], $response->getContent());
        $this->assertStringNotContainsString($credential['secret_hash'], $response->getContent());

        $audit = DB::table('audit_logs')->where('operation_type', 'service_login_succeeded')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($credential['secret'], json_encode($audit));
        $this->assertStringNotContainsString($credential['secret_hash'], json_encode($audit));
    }

    public function test_operational_read_routes_accept_trusted_application_token(): void
    {
        $credential = $this->persistConsumerWithCredential('home_office');
        $token = (string) $this->postJson('/api/auth/token', [
            'grant_type' => 'trusted_application',
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => 'home_office',
        ])->assertOk()->json('data.token');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Source-System' => 'home_office',
        ])
            ->getJson('/api/events')
            ->assertOk();
    }

    /**
     * @return array{credential_id: string, secret: string, secret_hash: string}
     */
    private function persistConsumerWithCredential(string $consumerId): array
    {
        $consumerUuid = (string) Str::uuid();
        DB::table('api_consumers')->insert([
            'id' => $consumerUuid,
            'consumer_id' => $consumerId,
            'display_name' => str_replace('_', ' ', $consumerId),
            'entra_app_id' => $consumerId.'-legacy-app-id',
            'source_system' => $consumerId,
            'enabled' => true,
            'allow_all_accounts' => true,
            'description' => null,
            'disabled_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['events.read', 'events.write'] as $scope) {
            DB::table('api_consumer_scopes')->insert([
                'id' => (string) Str::uuid(),
                'consumer_id' => $consumerUuid,
                'scope' => $scope,
                'created_at' => now(),
            ]);
        }

        foreach (['events.create', 'events.read', 'events.update', 'events.delete'] as $operation) {
            DB::table('api_consumer_operations')->insert([
                'id' => (string) Str::uuid(),
                'consumer_id' => $consumerUuid,
                'operation' => $operation,
                'created_at' => now(),
            ]);
        }

        /** @var ServiceCredentialHasher $hasher */
        $hasher = app(ServiceCredentialHasher::class);
        $secret = 'secret-'.$consumerId.'-'.Str::random(24);
        $secretHash = $hasher->hash($secret);
        $credentialId = $consumerId.'-'.Str::lower(Str::random(16));

        DB::table('api_consumer_credentials')->insert([
            'id' => (string) Str::uuid(),
            'api_consumer_id' => $consumerUuid,
            'credential_id' => $credentialId,
            'secret_hash' => $secretHash,
            'secret_hint' => $hasher->hint($secret),
            'status' => 'active',
            'expires_at' => null,
            'rotated_at' => null,
            'last_used_at' => null,
            'created_by' => 'test',
            'revoked_at' => null,
            'revoked_reason' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'credential_id' => $credentialId,
            'secret' => $secret,
            'secret_hash' => $secretHash,
        ];
    }

    /**
     * @param  array<string, EntraUserClaims|EntraJwtValidationException>  $tokens
     */
    private function fakeUserValidator(array $tokens): void
    {
        $this->app->instance(AppEntraUserTokenValidator::class, new class($tokens) extends AppEntraUserTokenValidator
        {
            /**
             * @param  array<string, EntraUserClaims|EntraJwtValidationException>  $tokens
             */
            public function __construct(private readonly array $tokens) {}

            public function validate(string $jwt): EntraUserClaims
            {
                $result = $this->tokens[$jwt] ?? null;

                if ($result instanceof EntraJwtValidationException) {
                    throw $result;
                }

                if ($result instanceof EntraUserClaims) {
                    return $result;
                }

                throw new EntraJwtValidationException(
                    'app_user_jwt_invalid_signature',
                    'APP_AUTH_USER_ASSERTION_INVALID',
                    'invalid',
                );
            }
        });
    }

    private function claims(
        string $objectId = 'oid-leader',
        string $tenantId = 'tenant-id',
        string $email = 'leader@example.test',
        string $name = 'Leader Test',
    ): EntraUserClaims {
        return new EntraUserClaims(
            objectId: $objectId,
            tenantId: $tenantId,
            email: mb_strtolower($email),
            name: $name,
            rawClaims: [
                'oid' => $objectId,
                'tid' => $tenantId,
                'preferred_username' => mb_strtolower($email),
                'name' => $name,
            ],
        );
    }

    private function persistCalendarAccount(
        EntraUserClaims $claims,
        bool $syncEnabled = true,
        ?string $profileCode = 'own_write_team_sector_write',
        bool $storeEntraIds = true,
    ): string {
        $profileId = $profileCode !== null
            ? DB::table('admin_calendar_access_profiles')->where('code', $profileCode)->value('id')
            : null;
        $accountId = (string) Str::uuid();

        DB::table('calendar_accounts')->insert([
            'id' => $accountId,
            'source_system' => 'microsoft_graph',
            'owner_email' => $claims->email,
            'display_name' => $claims->name.' Conta',
            'provider' => 'microsoft_graph',
            'provider_account_id' => 'provider-'.$accountId,
            'provider_calendar_id' => 'calendar-'.$accountId,
            'team_code' => 'team-a',
            'sector_code' => 'sector-a',
            'sync_enabled' => $syncEnabled,
            'panel_access_enabled' => false,
            'panel_access_status' => 'active',
            'calendar_access_profile_id' => $profileId,
            'entra_object_id' => $storeEntraIds ? $claims->objectId : null,
            'entra_tenant_id' => $storeEntraIds ? $claims->tenantId : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $accountId;
    }

    /**
     * @param  array{credential_id: string, secret: string, secret_hash: string}  $credential
     * @return array<string, mixed>
     */
    private function trustedApplicationUserPayload(array $credential, string $userToken, string $sourceSystem = 'home_office'): array
    {
        return [
            'grant_type' => 'trusted_application_user',
            'credential_id' => $credential['credential_id'],
            'client_secret' => $credential['secret'],
            'source_system' => $sourceSystem,
            'user_assertion' => [
                'provider' => 'microsoft_entra',
                'token_type' => 'id_token',
                'token' => $userToken,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function jwtSegment(array $payload): string
    {
        return rtrim(strtr(base64_encode(json_encode($payload, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }
}
