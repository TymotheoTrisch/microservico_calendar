<?php

namespace App\Application\Contracts;

use App\Application\DTOs\ReadinessCheckResult;

interface ReadinessProbeInterface
{
    public function check(): ReadinessCheckResult;
}
