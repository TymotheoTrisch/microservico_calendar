<?php

namespace App\Support\Enums;

enum SyncJobType: string
{
    case SYNC_FULL_ACCOUNT = 'sync_full_account';
    case SYNC_INCREMENTAL_ACCOUNT = 'sync_incremental_account';
    case SYNC_RANGE_ACCOUNT = 'sync_range_account';
    case GRAPH_EVENT_CREATE = 'graph_event_create';
    case GRAPH_EVENT_UPDATE = 'graph_event_update';
    case GRAPH_EVENT_DELETE = 'graph_event_delete';
    case GRAPH_EVENT_RESPOND = 'graph_event_respond';
    case GRAPH_EVENT_CANCEL = 'graph_event_cancel';
    case GRAPH_EVENT_FORWARD = 'graph_event_forward';

    /**
     * @return array<int, string>
     */
    public static function graphEventValues(): array
    {
        return [
            self::GRAPH_EVENT_CREATE->value,
            self::GRAPH_EVENT_UPDATE->value,
            self::GRAPH_EVENT_DELETE->value,
            self::GRAPH_EVENT_RESPOND->value,
            self::GRAPH_EVENT_CANCEL->value,
            self::GRAPH_EVENT_FORWARD->value,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function reprocessableValues(): array
    {
        return [
            self::SYNC_FULL_ACCOUNT->value,
            self::SYNC_INCREMENTAL_ACCOUNT->value,
            self::SYNC_RANGE_ACCOUNT->value,
            ...self::graphEventValues(),
        ];
    }
}
