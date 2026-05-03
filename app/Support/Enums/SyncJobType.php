<?php

namespace App\Support\Enums;

enum SyncJobType: string
{
    case SYNC_FULL_ACCOUNT = 'sync_full_account';
    case SYNC_INCREMENTAL_ACCOUNT = 'sync_incremental_account';
    case SYNC_RANGE_ACCOUNT = 'sync_range_account';
}
