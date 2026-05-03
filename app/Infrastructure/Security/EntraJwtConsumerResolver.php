<?php

namespace App\Infrastructure\Security;

use App\Application\Contracts\InternalConsumerResolverInterface;
use App\Application\DTOs\AuthenticatedConsumer;
use App\Application\Services\ConsumerConfigNormalizer;
use App\Application\Services\ConsumerRegistry;
use App\Support\Exceptions\InternalSecurityConfigurationException;

class EntraJwtConsumerResolver implements InternalConsumerResolverInterface
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private array $consumersByAppId = [];

    /**
     * @var array<int, string>
     */
    private array $configurationErrors = [];

    public function __construct(
        array $consumers,
        private readonly MicrosoftEntraJwtValidator $jwtValidator,
        private readonly ConsumerRegistry $consumerRegistry,
        private readonly ConsumerConfigNormalizer $configNormalizer,
    ) {
        foreach ($consumers as $consumerKey => $consumer) {
            if (! is_array($consumer)) {
                continue;
            }

            $normalized = $this->configNormalizer->normalize((string) $consumerKey, $consumer);

            if ($normalized === null) {
                $this->configurationErrors[] = sprintf(
                    'Consumer "%s" is missing required fields for Entra JWT bootstrap. Required: consumer_id, entra_app_id, source_system.',
                    $consumerKey,
                );
                continue;
            }

            $appId = mb_strtolower($normalized->entraAppId);

            if ($appId !== '') {
                $this->consumersByAppId[$appId] = $normalized;
            }
        }
    }

    public function resolve(string $token): ?AuthenticatedConsumer
    {
        if ($this->configurationErrors !== []) {
            throw new InternalSecurityConfigurationException(
                'Internal authentication consumers are misconfigured: '.implode(' ', $this->configurationErrors),
            );
        }

        $claims = $this->jwtValidator->validate($token);
        $callerAppId = $claims->callerAppId();

        if ($callerAppId === null || trim($callerAppId) === '') {
            throw new EntraJwtValidationException(
                failureType: 'jwt_missing_appid',
                errorCode: 'ENTRA_JWT_MISSING_APPID',
                message: 'The bearer token does not identify a calling application.',
            );
        }

        $normalizedCallerAppId = mb_strtolower(trim($callerAppId));
        $databaseConsumer = $this->consumerRegistry->findAuthenticatedConsumerByEntraAppId($normalizedCallerAppId);

        if ($databaseConsumer !== null) {
            if (! $this->consumerRegistry->findByConsumerId($databaseConsumer->consumerId)?->enabled) {
                throw new EntraJwtValidationException(
                    failureType: 'jwt_consumer_disabled',
                    errorCode: 'ENTRA_JWT_CONSUMER_DISABLED',
                    message: 'The mapped internal consumer is disabled.',
                );
            }

            return $databaseConsumer;
        }

        $consumer = $this->consumersByAppId[$normalizedCallerAppId] ?? null;

        if ($consumer === null) {
            throw new EntraJwtValidationException(
                failureType: 'jwt_consumer_not_mapped',
                errorCode: 'ENTRA_JWT_CONSUMER_NOT_MAPPED',
                message: 'The bearer token application is not mapped to an internal consumer.',
            );
        }

        if (! $consumer->enabled) {
            throw new EntraJwtValidationException(
                failureType: 'jwt_consumer_disabled',
                errorCode: 'ENTRA_JWT_CONSUMER_DISABLED',
                message: 'The mapped internal consumer is disabled.',
            );
        }

        return new AuthenticatedConsumer(
            consumerId: $consumer->consumerId,
            sourceSystem: $consumer->sourceSystem,
            scopes: $consumer->scopes,
            signingSecrets: [],
            allowedIps: $consumer->allowedIps,
            allowedCidrs: $consumer->allowedCidrs,
            capabilities: $consumer->capabilities,
            resourcePolicy: new \App\Application\DTOs\ConsumerResourcePolicy(
                allowAllAccounts: $consumer->allowAllAccounts,
                allowedOwnerEmails: $consumer->ownerEmailGrants,
                allowedTeamCodes: $consumer->teamCodeGrants,
                allowedSectorCodes: $consumer->sectorCodeGrants,
                allowedEventSources: $consumer->eventSourceGrants,
                allowedOperations: $consumer->operations,
            ),
            entraAppId: $consumer->entraAppId,
        );
    }
}
