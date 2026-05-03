<?php

namespace App\Integrations\MicrosoftGraph\Clients;

use Microsoft\Graph\Generated\Users\Item\CalendarView\CalendarViewRequestBuilderGetRequestConfiguration as UserCalendarViewGetRequestConfiguration;
use Microsoft\Graph\Generated\Users\Item\CalendarView\Delta\DeltaRequestBuilderGetRequestConfiguration as UserCalendarViewDeltaGetRequestConfiguration;
use Microsoft\Graph\Generated\Users\Item\Calendars\Item\CalendarView\CalendarViewRequestBuilderGetRequestConfiguration as AccountCalendarViewGetRequestConfiguration;
use Microsoft\Graph\Generated\Users\Item\Calendars\Item\CalendarView\Delta\DeltaRequestBuilderGetRequestConfiguration as AccountCalendarViewDeltaGetRequestConfiguration;

class MicrosoftGraphCalendarRequestConfigurationFactory
{
    public function makeUserCalendarViewConfiguration(
        string $startDateTime,
        string $endDateTime,
        int $top,
    ): UserCalendarViewGetRequestConfiguration {
        $query = UserCalendarViewGetRequestConfiguration::createQueryParameters(
            endDateTime: $endDateTime,
            startDateTime: $startDateTime,
            top: $top,
        );

        return new UserCalendarViewGetRequestConfiguration(
            headers: $this->graphReadHeaders(),
            queryParameters: $query,
        );
    }

    public function makeAccountCalendarViewConfiguration(
        string $startDateTime,
        string $endDateTime,
        int $top,
    ): AccountCalendarViewGetRequestConfiguration {
        $query = AccountCalendarViewGetRequestConfiguration::createQueryParameters(
            endDateTime: $endDateTime,
            startDateTime: $startDateTime,
            top: $top,
        );

        return new AccountCalendarViewGetRequestConfiguration(
            headers: $this->graphReadHeaders(),
            queryParameters: $query,
        );
    }

    public function makeUserCalendarDeltaConfiguration(
        string $startDateTime,
        string $endDateTime,
        int $top,
        ?array $select = null,
    ): UserCalendarViewDeltaGetRequestConfiguration {
        $query = UserCalendarViewDeltaGetRequestConfiguration::createQueryParameters(
            endDateTime: $endDateTime,
            select: $select,
            startDateTime: $startDateTime,
        );

        return new UserCalendarViewDeltaGetRequestConfiguration(
            headers: $this->graphReadHeaders(),
            queryParameters: $query,
        );
    }

    public function makeAccountCalendarDeltaConfiguration(
        string $startDateTime,
        string $endDateTime,
        int $top,
        ?array $select = null,
    ): AccountCalendarViewDeltaGetRequestConfiguration {
        $query = AccountCalendarViewDeltaGetRequestConfiguration::createQueryParameters(
            endDateTime: $endDateTime,
            select: $select,
            startDateTime: $startDateTime,
        );

        return new AccountCalendarViewDeltaGetRequestConfiguration(
            headers: $this->graphReadHeaders(),
            queryParameters: $query,
        );
    }

    /**
     * @return array<string, string>
     */
    private function graphReadHeaders(): array
    {
        $timezone = trim((string) config('app.timezone', 'UTC'));

        if ($timezone === '') {
            return [];
        }

        return ['Prefer' => sprintf('outlook.timezone="%s"', $timezone)];
    }
}
