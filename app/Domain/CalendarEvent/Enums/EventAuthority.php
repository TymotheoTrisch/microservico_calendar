<?php

namespace App\Domain\CalendarEvent\Enums;

enum EventAuthority: string
{
    case INTERNAL_SYSTEM = 'internal_system';
    case MICROSOFT_GRAPH_PRECEDENCE = 'microsoft_graph_precedence';
    case INTERNAL_OPTIONAL_PUBLICATION = 'internal_optional_publication';
    case EXTERNAL_SOURCE = 'external_source';
}
