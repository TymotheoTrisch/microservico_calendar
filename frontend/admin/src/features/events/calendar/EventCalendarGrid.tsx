import { useState } from 'react';
import { X } from 'lucide-react';
import type { AdminEventListFilters } from '../../../types/admin';
import { cn } from '../../../shared/utils/cn';
import { calendarBodyMaxHeight, hourHeight, hours, weekDays } from './eventCalendarConstants';
import { fullDateTitle, isSameDate, isSameMonth, monthGrid, toInputDate, weekRange } from './eventCalendarDateUtils';
import { isEventDimmed } from './eventCalendarFilters';
import { eventsForDay, isAllDay, layoutTimedEvents } from './eventCalendarLayout';
import type { CalendarEvent } from './eventCalendarTypes';
import { CalendarEventChip, PositionedEvent } from './EventCalendarEventCard';

export function MonthCalendar({
  anchor,
  events,
  filters,
  hasHighlightFilters,
  onDateChange,
  onOpenEvent,
}: {
  anchor: Date;
  events: CalendarEvent[];
  filters: AdminEventListFilters;
  hasHighlightFilters: boolean;
  onDateChange: (date: string) => void;
  onOpenEvent: (event: CalendarEvent) => void;
}) {
  const [previewDate, setPreviewDate] = useState<string | null>(null);
  const days = monthGrid(anchor);

  return (
    <div className="min-w-[860px] overflow-visible">
      <WeekHeader />
      <div className="grid grid-cols-7 border-t border-border">
        {days.map((day) => {
          const dateKey = toInputDate(day);
          const allEvents = eventsForDay(events, day);
          const dayEvents = allEvents.slice(0, 4);
          const hidden = allEvents.length - dayEvents.length;

          return (
            <div key={day.toISOString()} className={cn('relative min-h-32 border-r border-b border-border p-2 last:border-r-0', !isSameMonth(day, anchor) && 'bg-slate-50/70')}>
              <button
                type="button"
                className={cn('mb-2 rounded px-1.5 py-0.5 text-sm font-semibold text-slate-600 hover:bg-slate-100', isSameDate(day, new Date()) && 'bg-accent text-white hover:bg-accent')}
                onClick={() => onDateChange(toInputDate(day))}
              >
                {day.getDate()}
              </button>
              <div className="space-y-1">
                {dayEvents.map((event) => <CalendarEventChip key={event.id} event={event} compact dimmed={isEventDimmed(event, filters, hasHighlightFilters)} onOpen={onOpenEvent} />)}
                {hidden > 0 ? (
                  <button type="button" className="text-xs font-semibold text-accent" onClick={() => setPreviewDate(previewDate === dateKey ? null : dateKey)}>
                    +{hidden} mais
                  </button>
                ) : null}
              </div>
              {previewDate === dateKey ? (
                <DayEventsPopover
                  day={day}
                  events={allEvents}
                  filters={filters}
                  hasHighlightFilters={hasHighlightFilters}
                  onClose={() => setPreviewDate(null)}
                  onOpenEvent={onOpenEvent}
                />
              ) : null}
            </div>
          );
        })}
      </div>
    </div>
  );
}

export function WeekCalendar({
  anchor,
  events,
  filters,
  hasHighlightFilters,
  onDateChange,
  onOpenEvent,
}: {
  anchor: Date;
  events: CalendarEvent[];
  filters: AdminEventListFilters;
  hasHighlightFilters: boolean;
  onDateChange: (date: string) => void;
  onOpenEvent: (event: CalendarEvent) => void;
}) {
  const days = weekRange(anchor);
  const weekGridColumns = '64px repeat(7, minmax(0, 1fr))';

  return (
    <div className="min-w-0 overflow-hidden">
      <div className="grid border-b border-border bg-slate-50" style={{ gridTemplateColumns: weekGridColumns }}>
        <div />
        {days.map((day) => (
          <button key={day.toISOString()} type="button" className="min-w-0 border-l border-border px-2 py-3 text-left hover:bg-white" onClick={() => onDateChange(toInputDate(day))}>
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{weekDays[day.getDay()]}</p>
            <p className={cn('mt-1 inline-flex h-8 w-8 items-center justify-center rounded-full text-lg font-semibold text-ink', isSameDate(day, new Date()) && 'bg-accent text-white')}>{day.getDate()}</p>
          </button>
        ))}
      </div>
      <AllDayWeekRow days={days} events={events} filters={filters} hasHighlightFilters={hasHighlightFilters} gridColumns={weekGridColumns} onOpenEvent={onOpenEvent} />
      <div className="max-h-[720px] overflow-y-auto" style={{ maxHeight: calendarBodyMaxHeight }}>
        <div className="grid" style={{ gridTemplateColumns: weekGridColumns }}>
          <TimeColumn />
          {days.map((day) => <TimeDayColumn key={day.toISOString()} day={day} events={eventsForDay(events, day)} filters={filters} hasHighlightFilters={hasHighlightFilters} onOpenEvent={onOpenEvent} />)}
        </div>
      </div>
    </div>
  );
}

export function DayCalendar({ anchor, events, filters, hasHighlightFilters, onOpenEvent }: { anchor: Date; events: CalendarEvent[]; filters: AdminEventListFilters; hasHighlightFilters: boolean; onOpenEvent: (event: CalendarEvent) => void }) {
  const dayEvents = eventsForDay(events, anchor);
  const allDay = dayEvents.filter(isAllDay);

  return (
    <div className="min-w-[720px] overflow-x-auto">
      <div className="border-b border-border bg-slate-50 px-4 py-3">
        <p className="text-sm font-semibold text-ink">{fullDateTitle(anchor)}</p>
      </div>
      <AllDaySingleRow events={allDay} filters={filters} hasHighlightFilters={hasHighlightFilters} onOpenEvent={onOpenEvent} />
      <div className="max-h-[720px] overflow-y-auto" style={{ maxHeight: calendarBodyMaxHeight }}>
        <div className="grid grid-cols-[72px_minmax(0,1fr)]">
          <TimeColumn />
          <TimeDayColumn day={anchor} events={dayEvents} filters={filters} hasHighlightFilters={hasHighlightFilters} expanded onOpenEvent={onOpenEvent} />
        </div>
      </div>
    </div>
  );
}

function TimeColumn() {
  return (
    <div className="border-r border-border bg-slate-50">
      {hours.map((hour) => (
        <div key={hour} className="border-b border-border px-2 py-1 text-right text-xs text-slate-500" style={{ height: hourHeight }}>
          {String(hour).padStart(2, '0')}:00
        </div>
      ))}
    </div>
  );
}

function TimeDayColumn({
  day,
  events,
  filters,
  hasHighlightFilters,
  expanded = false,
  onOpenEvent,
}: {
  day: Date;
  events: CalendarEvent[];
  filters: AdminEventListFilters;
  hasHighlightFilters: boolean;
  expanded?: boolean;
  onOpenEvent: (event: CalendarEvent) => void;
}) {
  const positioned = layoutTimedEvents(events.filter((event) => !isAllDay(event)));

  return (
    <div className="relative border-r border-border bg-white" style={{ minHeight: hours.length * hourHeight }}>
      {hours.map((hour) => <div key={`${day.toISOString()}-${hour}`} className="border-b border-border" style={{ height: hourHeight }} />)}
      {positioned.map((item) => (
        <PositionedEvent key={item.event.id} item={item} dimmed={isEventDimmed(item.event, filters, hasHighlightFilters)} expanded={expanded} onOpen={onOpenEvent} />
      ))}
    </div>
  );
}

function WeekHeader() {
  return (
    <div className="grid grid-cols-7 bg-slate-50">
      {weekDays.map((day) => (
        <div key={day} className="border-r border-border px-3 py-2 text-center text-xs font-semibold uppercase tracking-wide text-slate-500 last:border-r-0">
          {day}
        </div>
      ))}
    </div>
  );
}

function AllDayWeekRow({
  days,
  events,
  filters,
  hasHighlightFilters,
  gridColumns,
  onOpenEvent,
}: {
  days: Date[];
  events: CalendarEvent[];
  filters: AdminEventListFilters;
  hasHighlightFilters: boolean;
  gridColumns: string;
  onOpenEvent: (event: CalendarEvent) => void;
}) {
  return (
    <div className="grid border-b border-border bg-slate-50" style={{ gridTemplateColumns: gridColumns }}>
      <div className="border-r border-border px-2 py-2 text-right text-[11px] font-semibold uppercase tracking-wide text-slate-500">
        Dia inteiro
      </div>
      {days.map((day) => {
        const allDayEvents = eventsForDay(events, day).filter(isAllDay);

        return (
          <div key={day.toISOString()} className="min-w-0 min-h-14 border-r border-border p-1 last:border-r-0">
            <div className="space-y-1">
              {allDayEvents.map((event) => <CalendarEventChip key={event.id} event={event} compact dimmed={isEventDimmed(event, filters, hasHighlightFilters)} onOpen={onOpenEvent} />)}
            </div>
          </div>
        );
      })}
    </div>
  );
}

function AllDaySingleRow({ events, filters, hasHighlightFilters, onOpenEvent }: { events: CalendarEvent[]; filters: AdminEventListFilters; hasHighlightFilters: boolean; onOpenEvent: (event: CalendarEvent) => void }) {
  return (
    <div className="grid grid-cols-[72px_minmax(0,1fr)] border-b border-border bg-slate-50">
      <div className="border-r border-border px-2 py-2 text-right text-[11px] font-semibold uppercase tracking-wide text-slate-500">
        Dia inteiro
      </div>
      <div className="min-h-14 p-2">
        <div className="flex flex-wrap gap-1">
          {events.map((event) => <CalendarEventChip key={event.id} event={event} compact dimmed={isEventDimmed(event, filters, hasHighlightFilters)} onOpen={onOpenEvent} />)}
        </div>
      </div>
    </div>
  );
}

function DayEventsPopover({
  day,
  events,
  filters,
  hasHighlightFilters,
  onClose,
  onOpenEvent,
}: {
  day: Date;
  events: CalendarEvent[];
  filters: AdminEventListFilters;
  hasHighlightFilters: boolean;
  onClose: () => void;
  onOpenEvent: (event: CalendarEvent) => void;
}) {
  return (
    <div className="absolute left-2 top-10 z-30 w-80 rounded-lg border border-border bg-white p-3 shadow-xl">
      <div className="mb-3 flex items-start justify-between gap-3">
        <div>
          <p className="text-sm font-semibold text-ink">{fullDateTitle(day)}</p>
          <p className="text-xs text-slate-500">{events.length} evento{events.length === 1 ? '' : 's'}</p>
        </div>
        <button type="button" className="rounded p-1 text-slate-500 hover:bg-slate-100 hover:text-ink" aria-label="Fechar" onClick={onClose}>
          <X className="h-4 w-4" />
        </button>
      </div>
      <div className="max-h-80 space-y-2 overflow-y-auto pr-1">
        {events.map((event) => (
          <CalendarEventChip
            key={event.id}
            event={event}
            dimmed={isEventDimmed(event, filters, hasHighlightFilters)}
            onOpen={onOpenEvent}
          />
        ))}
      </div>
    </div>
  );
}
