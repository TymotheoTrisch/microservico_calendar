import { hourHeight } from './eventCalendarConstants';
import { endOfDay, startOfDay } from './eventCalendarDateUtils';
import type { CalendarEvent, PositionedCalendarEvent } from './eventCalendarTypes';

export function eventsForDay(events: CalendarEvent[], day: Date): CalendarEvent[] {
  const start = startOfDay(day);
  const end = endOfDay(day);

  return events
    .filter((event) => event.startDate <= end && event.endDate >= start)
    .sort((a, b) => a.startDate.getTime() - b.startDate.getTime());
}

export function layoutTimedEvents(events: CalendarEvent[]): PositionedCalendarEvent[] {
  const sorted = [...events].sort((a, b) => a.startDate.getTime() - b.startDate.getTime() || a.endDate.getTime() - b.endDate.getTime());
  const groups: CalendarEvent[][] = [];
  let currentGroup: CalendarEvent[] = [];
  let currentEnd = 0;

  sorted.forEach((event) => {
    if (currentGroup.length === 0 || event.startDate.getTime() < currentEnd) {
      currentGroup.push(event);
      currentEnd = Math.max(currentEnd, event.endDate.getTime());
      return;
    }

    groups.push(currentGroup);
    currentGroup = [event];
    currentEnd = event.endDate.getTime();
  });

  if (currentGroup.length > 0) {
    groups.push(currentGroup);
  }

  return groups.flatMap(layoutOverlapGroup);
}

function layoutOverlapGroup(events: CalendarEvent[]): PositionedCalendarEvent[] {
  const columns: CalendarEvent[][] = [];

  return events.map((event) => {
    const columnIndex = columns.findIndex((column) => {
      const last = column[column.length - 1];
      return last.endDate.getTime() <= event.startDate.getTime();
    });
    const resolvedColumn = columnIndex === -1 ? columns.length : columnIndex;

    if (!columns[resolvedColumn]) {
      columns[resolvedColumn] = [];
    }

    columns[resolvedColumn].push(event);

    return {
      event,
      column: resolvedColumn,
      columns: 0,
    };
  }).map((item) => ({
    ...item,
    columns: columns.length,
  }));
}

export function isAllDay(event: CalendarEvent): boolean {
  return event.startDate.getHours() === 0
    && event.startDate.getMinutes() === 0
    && event.endDate.getHours() === 0
    && event.endDate.getMinutes() === 0
    && event.endDate.getTime() - event.startDate.getTime() >= 24 * 60 * 60 * 1000;
}

export function positionedEventStyle(item: PositionedCalendarEvent): { top: number; height: number; left: string; width: string } {
  const event = item.event;
  const startHour = event.startDate.getHours() + event.startDate.getMinutes() / 60;
  const endHour = event.endDate.getHours() + event.endDate.getMinutes() / 60;
  const top = Math.max(0, startHour * hourHeight);
  const height = Math.max(34, (Math.max(endHour, startHour + 0.5) - startHour) * hourHeight);
  const gap = 4;
  const width = `calc(${100 / item.columns}% - ${gap + 2}px)`;
  const left = `calc(${(100 / item.columns) * item.column}% + ${gap / 2}px)`;

  return { top, height, left, width };
}
