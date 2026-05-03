<?php

namespace App\Integrations\MicrosoftGraph\Clients;

use App\Application\Contracts\EntraGroupMemberProviderInterface;
use App\Application\DTOs\EntraGroupMember;
use App\Integrations\MicrosoftGraph\Auth\MicrosoftGraphClientCredentialsProvider;
use App\Integrations\MicrosoftGraph\Auth\MicrosoftGraphServiceClientFactory;
use App\Integrations\MicrosoftGraph\Exceptions\GraphPermanentException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class MicrosoftGraphGroupMemberClient implements EntraGroupMemberProviderInterface
{
    public function __construct(
        private readonly MicrosoftGraphClientCredentialsProvider $credentialsProvider,
        private readonly MicrosoftGraphServiceClientFactory $clientFactory,
    ) {
    }

    public function members(string $groupId): array
    {
        $token = $this->accessToken();
        $members = [];
        $url = $this->clientFactory->graphApiBaseUrl().'/groups/'.rawurlencode($groupId).'/members?$select=id,mail,userPrincipalName,displayName';

        while ($url !== null) {
            $response = Http::withToken($token)
                ->timeout($this->clientFactory->timeoutSeconds())
                ->acceptJson()
                ->get($url);

            if (! $response->successful()) {
                throw new GraphPermanentException(
                    message: 'Failed to read Microsoft Entra group members. '.$this->graphErrorSummary($response),
                    errorCode: 'GRAPH_ENTRA_GROUP_MEMBERS_FAILED',
                    statusCode: $response->status(),
                );
            }

            $payload = $response->json();

            foreach (($payload['value'] ?? []) as $member) {
                if (! is_array($member)) {
                    continue;
                }

                $members[] = new EntraGroupMember(
                    id: (string) ($member['id'] ?? ''),
                    mail: isset($member['mail']) ? (string) $member['mail'] : null,
                    userPrincipalName: isset($member['userPrincipalName']) ? (string) $member['userPrincipalName'] : null,
                    displayName: isset($member['displayName']) ? (string) $member['displayName'] : null,
                );
            }

            $url = is_string($payload['@odata.nextLink'] ?? null)
                ? $payload['@odata.nextLink']
                : null;
        }

        return $members;
    }

    private function accessToken(): string
    {
        $tenantId = $this->credentialsProvider->tenantId();
        $response = Http::asForm()
            ->timeout($this->clientFactory->timeoutSeconds())
            ->post("https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token", [
                'client_id' => $this->credentialsProvider->clientId(),
                'client_secret' => $this->credentialsProvider->clientSecret(),
                'scope' => $this->credentialsProvider->scope(),
                'grant_type' => 'client_credentials',
            ]);

        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw new GraphPermanentException(
                message: 'Failed to authenticate Microsoft Graph organization group sync. '.$this->graphErrorSummary($response),
                errorCode: 'GRAPH_ENTRA_GROUP_AUTH_FAILED',
                statusCode: $response->status(),
            );
        }

        return (string) $response->json('access_token');
    }

    private function graphErrorSummary(Response $response): string
    {
        $payload = $response->json();
        $code = is_array($payload) ? (string) data_get($payload, 'error.code', '') : '';
        $message = is_array($payload) ? (string) data_get($payload, 'error.message', '') : '';

        $parts = ['status='.$response->status()];

        if ($code !== '') {
            $parts[] = 'graph_code='.$code;
        }

        if ($message !== '') {
            $parts[] = 'graph_message='.$message;
        }

        return implode(' ', $parts);
    }
}
