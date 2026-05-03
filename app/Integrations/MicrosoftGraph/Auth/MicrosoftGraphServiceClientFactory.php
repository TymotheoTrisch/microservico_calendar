<?php

namespace App\Integrations\MicrosoftGraph\Auth;

use GuzzleHttp\Client as GuzzleClient;
use Microsoft\Graph\Core\Authentication\GraphPhpLeagueAccessTokenProvider;
use Microsoft\Graph\Core\Authentication\GraphPhpLeagueAuthenticationProvider;
use Microsoft\Graph\Core\NationalCloud;
use Microsoft\Graph\GraphRequestAdapter;
use Microsoft\Graph\GraphServiceClient;

class MicrosoftGraphServiceClientFactory
{
    public function __construct(
        private readonly MicrosoftGraphClientCredentialsProvider $credentialsProvider,
        private readonly int $timeoutSeconds,
        private readonly string $baseUrl,
    ) {
    }

    public function make(): GraphServiceClient
    {
        $nationalCloud = $this->resolveNationalCloud($this->baseUrl);
        $accessTokenProvider = $this->makeAccessTokenProvider();

        $authenticationProvider = GraphPhpLeagueAuthenticationProvider::createWithAccessTokenProvider($accessTokenProvider);
        $httpClient = new GuzzleClient([
            'timeout' => $this->timeoutSeconds,
            'connect_timeout' => $this->timeoutSeconds,
        ]);

        $requestAdapter = new GraphRequestAdapter($authenticationProvider, $httpClient);
        $requestAdapter->setBaseUrl(rtrim($this->baseUrl, '/').'/v1.0');

        return new GraphServiceClient(
            tokenRequestContext: $this->credentialsProvider->tokenRequestContext(),
            scopes: [$this->credentialsProvider->scope()],
            nationalCloud: $nationalCloud,
            requestAdapter: $requestAdapter,
        );
    }

    public function makeAccessTokenProvider(): GraphPhpLeagueAccessTokenProvider
    {
        return new GraphPhpLeagueAccessTokenProvider(
            tokenRequestContext: $this->credentialsProvider->tokenRequestContext(),
            scopes: [$this->credentialsProvider->scope()],
            nationalCloud: $this->resolveNationalCloud($this->baseUrl),
        );
    }

    public function graphApiBaseUrl(): string
    {
        return rtrim($this->baseUrl, '/').'/v1.0';
    }

    public function timeoutSeconds(): int
    {
        return $this->timeoutSeconds;
    }

    private function resolveNationalCloud(string $baseUrl): string
    {
        $normalized = strtolower($baseUrl);

        return match (true) {
            str_contains($normalized, 'graph.microsoft.us'),
            str_contains($normalized, 'dod-graph.microsoft.us') => NationalCloud::US_GOV,
            str_contains($normalized, 'microsoftgraph.chinacloudapi.cn') => NationalCloud::CHINA,
            default => NationalCloud::GLOBAL,
        };
    }
}
