<?php

namespace App\Integrations\MicrosoftGraph\Clients;

use App\Application\Contracts\EntraUserGroupProviderInterface;
use App\Application\DTOs\EntraUserGroup;
use App\Integrations\MicrosoftGraph\Auth\MicrosoftGraphClientCredentialsProvider;
use App\Integrations\MicrosoftGraph\Auth\MicrosoftGraphServiceClientFactory;
use App\Integrations\MicrosoftGraph\Exceptions\GraphPermanentException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class MicrosoftGraphUserGroupClient implements EntraUserGroupProviderInterface
{
    public function __construct(
        private readonly MicrosoftGraphClientCredentialsProvider $credentialsProvider,
        private readonly MicrosoftGraphServiceClientFactory $clientFactory,
    ) {
    }

    public function groupsForUser(string $userId): array
    {
        $token = $this->accessToken();
        $groups = [];
        $url = $this->clientFactory->graphApiBaseUrl()
            .'/users/'.rawurlencode($userId)
            .'/transitiveMemberOf/microsoft.graph.group?$select=id,displayName,mail,securityEnabled';

        while ($url !== null) {
            $response = Http::withToken($token)
                ->timeout($this->clientFactory->timeoutSeconds())
                ->acceptJson()
                ->get($url);

            if (! $response->successful()) {
                throw new GraphPermanentException(
                    message: 'Failed to read Microsoft Entra user groups. '.$this->graphErrorSummary($response),
                    errorCode: 'GRAPH_ENTRA_USER_GROUPS_FAILED',
                    statusCode: $response->status(),
                );
            }

            $payload = $response->json();

            foreach (($payload['value'] ?? []) as $group) {
                if (! is_array($group)) {
                    continue;
                }

                $id = trim((string) ($group['id'] ?? ''));
                $displayName = trim((string) ($group['displayName'] ?? ''));

                if ($id === '' || $displayName === '') {
                    continue;
                }

                $groups[] = new EntraUserGroup(
                    id: $id,
                    displayName: $displayName,
                    mail: isset($group['mail']) ? (string) $group['mail'] : null,
                    securityEnabled: isset($group['securityEnabled']) ? (bool) $group['securityEnabled'] : null,
                );
            }

            $url = is_string($payload['@odata.nextLink'] ?? null)
                ? $payload['@odata.nextLink']
                : null;
        }

        return $groups;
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
                message: 'Failed to authenticate Microsoft Graph organization user group sync. '.$this->graphErrorSummary($response),
                errorCode: 'GRAPH_ENTRA_USER_GROUP_AUTH_FAILED',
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
