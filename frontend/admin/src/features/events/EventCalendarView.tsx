import { useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import type { AdminEventListFilters } from '../../types/admin';
import { ErrorState, LoadingState } from './EventStates';
import { EventModal, EventQuickView } from './calendar/EventCalendarEventPanels';
import { DayCalendar, MonthCalendar, WeekCalendar } from './calendar/EventCalendarGrid';
import { EventCalendarSidebar } from './calendar/EventCalendarSidebar';
import { EventCalendarToolbar } from './calendar/EventCalendarToolbar';
import { loadAllCalendarEvents, toCalendarEvent } from './calendar/eventCalendarData';
import { calendarRange, inputDateToLocalDate, toDateTimeInput } from './calendar/eventCalendarDateUtils';
import { hasCalendarHighlightFilters, organizationOptions } from './calendar/eventCalendarFilters';
import type { CalendarEvent, EventCalendarViewProps } from './calendar/eventCalendarTypes';

export type { EventCalendarMode } from './calendar/eventCalendarTypes';

export function EventCalendarView({
  filters,
  organization,
  mode,
  selectedDate,
  onFiltersChange,
  onModeChange,
  onDateChange,
}: EventCalendarViewProps) {
  const [quickEvent, setQuickEvent] = useState<CalendarEvent | null>(null);
  const [expandedEvent, setExpandedEvent] = useState<CalendarEvent | null>(null);
  const anchor = inputDateToLocalDate(selectedDate);
  const range = calendarRange(anchor, mode);
  const queryFilters: AdminEventListFilters = {
    page: 1,
    per_page: 100,
    include_deleted: filters.include_deleted === true,
    starts_at_from: toDateTimeInput(range.queryStart),
    starts_at_to: toDateTimeInput(range.queryEnd),
    sort: 'starts_at',
    direction: 'asc',
  };
  const events = useQuery({
    queryKey: ['admin-events-calendar', queryFilters],
    queryFn: () => loadAllCalendarEvents(queryFilters),
    placeholderData: keepPreviousData,
  });
  const calendarEvents = (events.data?.items ?? []).map(toCalendarEvent).filter((item): item is CalendarEvent => item !== null);
  const hasHighlightFilters = hasCalendarHighlightFilters(filters);
  const teams = organizationOptions(organization?.teams, 'team_code', 'team_name');
  const sectors = organizationOptions(organization?.sectors, 'sector_code', 'sector_name');

  function update<K extends keyof AdminEventListFilters>(key: K, value: AdminEventListFilters[K]) {
    onFiltersChange({ ...filters, [key]: value, page: 1 });
  }

  function clearCalendarFilters() {
    onFiltersChange({
      page: 1,
      per_page: filters.per_page ?? 25,
      include_deleted: false,
    });
  }

  return (
    <section className="overflow-visible rounded-lg border border-border bg-surface shadow-sm">
      <div className="grid min-h-[720px] lg:grid-cols-[280px_minmax(0,1fr)]">
        <aside className="border-b border-border bg-slate-50/70 p-4 lg:border-b-0 lg:border-r">
          <EventCalendarSidebar
            selectedDate={anchor}
            mode={mode}
            filters={filters}
            teams={teams}
            sectors={sectors}
            onDateChange={onDateChange}
            onFilterChange={update}
            onClear={clearCalendarFilters}
          />
        </aside>

        <div className="min-w-0">
          <EventCalendarToolbar
            anchor={anchor}
            mode={mode}
            total={calendarEvents.length}
            onDateChange={onDateChange}
            onModeChange={onModeChange}
          />

          <div className="border-t border-border">
            {events.isLoading ? <LoadingState label="Carregando calendário..." /> : null}
            {events.isError ? <ErrorState message={events.error.message} /> : null}
            {!events.isLoading && !events.isError ? (
              <>
                {mode === 'month' ? <MonthCalendar anchor={anchor} events={calendarEvents} filters={filters} hasHighlightFilters={hasHighlightFilters} onDateChange={onDateChange} onOpenEvent={setQuickEvent} /> : null}
                {mode === 'week' ? <WeekCalendar anchor={anchor} events={calendarEvents} filters={filters} hasHighlightFilters={hasHighlightFilters} onDateChange={onDateChange} onOpenEvent={setQuickEvent} /> : null}
                {mode === 'day' ? <DayCalendar anchor={anchor} events={calendarEvents} filters={filters} hasHighlightFilters={hasHighlightFilters} onOpenEvent={setQuickEvent} /> : null}
              </>
            ) : null}
          </div>
        </div>
      </div>

      {quickEvent ? (
        <EventQuickView
          event={quickEvent}
          onClose={() => setQuickEvent(null)}
          onExpand={() => {
            setExpandedEvent(quickEvent);
            setQuickEvent(null);
          }}
        />
      ) : null}
      {expandedEvent ? <EventModal event={expandedEvent} onClose={() => setExpandedEvent(null)} /> : null}
    </section>
  );
}
