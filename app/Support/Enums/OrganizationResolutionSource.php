<?php

namespace App\Support\Enums;

enum OrganizationResolutionSource: string
{
    case PAYLOAD_OVERRIDE = 'payload_override';
    case DATABASE_PROVIDER = 'database_provider';
    case ENTRA_GROUP = 'entra_group';
    case UNRESOLVED = 'unresolved';
}
