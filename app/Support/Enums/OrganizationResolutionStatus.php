<?php

namespace App\Support\Enums;

enum OrganizationResolutionStatus: string
{
    case RESOLVED = 'resolved';
    case PENDING = 'pending';
}
