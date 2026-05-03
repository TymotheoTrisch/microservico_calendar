<?php

namespace App\Application\Contracts;

use App\Application\DTOs\AuthenticatedConsumer;

interface InternalConsumerResolverInterface
{
    public function resolve(string $token): ?AuthenticatedConsumer;
}
