<?php

namespace App\Providers;

use App\Application\Contracts\AuditLogRepositoryInterface;
use App\Application\Contracts\CalendarAccountRepositoryInterface;
use App\Application\Contracts\CalendarEventReadModelRepositoryInterface;
use App\Application\Contracts\EntraGroupMemberProviderInterface;
use App\Application\Contracts\EntraUserGroupProviderInterface;
use App\Application\Contracts\InternalConsumerResolverInterface;
use App\Application\Contracts\OrganizationDataProviderInterface;
use App\Application\Contracts\EventLinkRepositoryInterface;
use App\Application\Contracts\GraphCategoryProvisionerInterface;
use App\Application\Contracts\GraphEventActionProviderInterface;
use App\Application\Contracts\GraphEventProviderInterface;
use App\Application\Contracts\IntegrationErrorRepositoryInterface;
use App\Application\Contracts\ReadinessProbeInterface;
use App\Application\Contracts\CalendarEventRepositoryInterface;
use App\Application\Contracts\SyncJobRepositoryInterface;
use App\Application\Contracts\SyncCheckpointRepositoryInterface;
use App\Application\Contracts\SyncJobWriteRepositoryInterface;
use App\Infrastructure\Persistence\Repositories\EloquentAuditLogRepository;
use App\Infrastructure\Persistence\Repositories\EloquentCalendarAccountRepository;
use App\Infrastructure\Health\ApplicationReadinessProbe;
use App\Infrastructure\Persistence\Repositories\EloquentEventLinkRepository;
use App\Infrastructure\Persistence\Repositories\EloquentIntegrationErrorRepository;
use App\Infrastructure\Persistence\Repositories\EloquentCalendarEventRepository;
use App\Infrastructure\Persistence\Repositories\EloquentCalendarEventReadModelRepository;
use App\Infrastructure\Persistence\Organization\DatabaseOrganizationProvider;
use App\Infrastructure\Persistence\Repositories\EloquentSyncCheckpointRepository;
use App\Infrastructure\Persistence\Repositories\EloquentSyncJobRepository;
use App\Infrastructure\Persistence\Repositories\EloquentSyncJobWriteRepository;
use App\Integrations\MicrosoftGraph\Auth\MicrosoftGraphClientCredentialsProvider;
use App\Integrations\MicrosoftGraph\Auth\MicrosoftGraphServiceClientFactory;
use App\Integrations\MicrosoftGraph\Clients\GraphExceptionClassifier;
use App\Integrations\MicrosoftGraph\Clients\MicrosoftGraphCalendarRequestConfigurationFactory;
use App\Integrations\MicrosoftGraph\Clients\GraphRateLimitGuard;
use App\Integrations\MicrosoftGraph\Clients\GraphRetryExecutor;
use App\Integrations\MicrosoftGraph\Clients\MicrosoftGraphCalendarClient;
use App\Integrations\MicrosoftGraph\Clients\MicrosoftGraphGroupMemberClient;
use App\Integrations\MicrosoftGraph\Clients\MicrosoftGraphUserGroupClient;
use App\Infrastructure\Security\EntraJwtConsumerResolver;
use App\Infrastructure\Security\MicrosoftEntraJwtValidator;
use App\Infrastructure\Security\AdminEntraJwtValidator;
use App\Application\Services\ConsumerConfigNormalizer;
use App\Application\Services\ConsumerRegistry;
use App\Support\Context\RequestContextFactory;
use App\Support\Context\RequestContextStore;
use Illuminate\Support\ServiceProvider;

class FoundationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RequestContextFactory::class);
        $this->app->singleton(RequestContextStore::class);

        $this->app->singleton(MicrosoftEntraJwtValidator::class, function (): MicrosoftEntraJwtValidator {
            return new MicrosoftEntraJwtValidator(
                tenantId: (string) config('internal_auth.entra.tenant_id', ''),
                expectedAudience: (string) config('internal_auth.entra.expected_audience', ''),
                jwksCacheSeconds: max(60, (int) config('internal_auth.entra.jwks_cache_seconds', 3600)),
            );
        });

        $this->app->singleton(AdminEntraJwtValidator::class, function (): AdminEntraJwtValidator {
            return new AdminEntraJwtValidator(
                tenantId: (string) config('admin.entra.tenant_id', ''),
                expectedAudience: (string) config('admin.entra.expected_audience', ''),
                jwksCacheSeconds: max(60, (int) config('admin.entra.jwks_cache_seconds', 3600)),
            );
        });

        $this->app->bind(InternalConsumerResolverInterface::class, function (): EntraJwtConsumerResolver {
            /** @var array<string, array<string, mixed>> $consumers */
            $consumers = config('internal_auth.consumers', []);

            return new EntraJwtConsumerResolver(
                $consumers,
                $this->app->make(MicrosoftEntraJwtValidator::class),
                $this->app->make(ConsumerRegistry::class),
                $this->app->make(ConsumerConfigNormalizer::class),
            );
        });

        $this->app->bind(ReadinessProbeInterface::class, ApplicationReadinessProbe::class);
        $this->app->bind(CalendarEventRepositoryInterface::class, EloquentCalendarEventRepository::class);
        $this->app->bind(CalendarEventReadModelRepositoryInterface::class, EloquentCalendarEventReadModelRepository::class);
        $this->app->bind(CalendarAccountRepositoryInterface::class, EloquentCalendarAccountRepository::class);
        $this->app->bind(EventLinkRepositoryInterface::class, EloquentEventLinkRepository::class);
        $this->app->bind(SyncJobWriteRepositoryInterface::class, EloquentSyncJobWriteRepository::class);
        $this->app->bind(SyncJobRepositoryInterface::class, EloquentSyncJobRepository::class);
        $this->app->bind(SyncCheckpointRepositoryInterface::class, EloquentSyncCheckpointRepository::class);
        $this->app->bind(AuditLogRepositoryInterface::class, EloquentAuditLogRepository::class);
        $this->app->bind(IntegrationErrorRepositoryInterface::class, EloquentIntegrationErrorRepository::class);
        $this->app->bind(OrganizationDataProviderInterface::class, DatabaseOrganizationProvider::class);

        $this->app->singleton(GraphExceptionClassifier::class);
        $this->app->singleton(MicrosoftGraphCalendarRequestConfigurationFactory::class);
        $this->app->singleton(GraphRateLimitGuard::class, function (): GraphRateLimitGuard {
            return new GraphRateLimitGuard(
                rateLimitPerMinute: max(0, (int) config('services.microsoft_graph.rate_limit_per_minute', 60)),
            );
        });
        $this->app->singleton(GraphRetryExecutor::class, function (): GraphRetryExecutor {
            return new GraphRetryExecutor(
                exceptionClassifier: $this->app->make(GraphExceptionClassifier::class),
                maxAttempts: max(1, (int) config('services.microsoft_graph.retry_attempts', 3)),
                retryBaseMs: max(1, (int) config('services.microsoft_graph.retry_base_ms', 250)),
            );
        });
        $this->app->singleton(MicrosoftGraphClientCredentialsProvider::class, function (): MicrosoftGraphClientCredentialsProvider {
            return new MicrosoftGraphClientCredentialsProvider(
                tenantId: (string) config('services.microsoft_graph.tenant_id', ''),
                clientId: (string) config('services.microsoft_graph.client_id', ''),
                clientSecret: (string) config('services.microsoft_graph.client_secret', ''),
                scope: (string) config('services.microsoft_graph.scope', 'https://graph.microsoft.com/.default'),
            );
        });
        $this->app->singleton(MicrosoftGraphServiceClientFactory::class, function (): MicrosoftGraphServiceClientFactory {
            return new MicrosoftGraphServiceClientFactory(
                credentialsProvider: $this->app->make(MicrosoftGraphClientCredentialsProvider::class),
                timeoutSeconds: max(1, (int) config('services.microsoft_graph.timeout_seconds', 10)),
                baseUrl: (string) config('services.microsoft_graph.base_url', 'https://graph.microsoft.com'),
            );
        });

        $this->app->bind(GraphEventProviderInterface::class, MicrosoftGraphCalendarClient::class);
        $this->app->bind(GraphEventActionProviderInterface::class, MicrosoftGraphCalendarClient::class);
        $this->app->bind(GraphCategoryProvisionerInterface::class, MicrosoftGraphCalendarClient::class);
        $this->app->bind(EntraGroupMemberProviderInterface::class, MicrosoftGraphGroupMemberClient::class);
        $this->app->bind(EntraUserGroupProviderInterface::class, MicrosoftGraphUserGroupClient::class);
    }
}
