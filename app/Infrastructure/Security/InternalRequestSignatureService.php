<?php

namespace App\Infrastructure\Security;

use App\Application\DTOs\AuthenticatedConsumer;

class InternalRequestSignatureService
{
    public function matches(AuthenticatedConsumer $consumer, string $providedSignature): bool
    {
        $providedSignature = trim($providedSignature);

        if ($providedSignature === '') {
            return false;
        }

        foreach ($consumer->signingSecrets as $secret) {
            if (hash_equals($secret, $providedSignature)) {
                return true;
            }
        }

        return false;
    }
}
