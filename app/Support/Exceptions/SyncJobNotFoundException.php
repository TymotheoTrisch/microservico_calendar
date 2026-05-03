<?php

namespace App\Support\Exceptions;

use RuntimeException;

class SyncJobNotFoundException extends RuntimeException
{
    public function __construct(string $syncJobId)
    {
        parent::__construct("Sync job {$syncJobId} was not found.");
    }
}
