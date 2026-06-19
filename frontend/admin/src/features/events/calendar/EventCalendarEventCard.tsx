import { Clock } from 'lucide-react';
import { cn } from '../../../shared/utils/cn';
import { displayEventTitle, eventOwnerLabel, eventTimeRange, eventTone } from './eventCalendarFormatters';
import { positionedEventStyle } from './eventCalendarLayout';
import type { CalendarEvent, PositionedCalendarEvent } from './eventCalendarTypes';

export function PositionedEvent({ item, dimmed, expanded, onOpen }: { item: PositionedCalendarEvent; dimmed: boolean; expanded: boolean; onOpen: (event: CalendarEvent) => void }) {
  const event = item.event;

  return (
    <button
      type="button"
      className={cn(
        'absolute overflow-hidden rounded-md border px-2 py-1 text-left text-xs shadow-sm transition hover:z-20 hover:shadow-md',
        eventTone(event),
        dimmed && 'border-slate-200 bg-white text-slate-400 opacity-60 shadow-none',
      )}
      style={positionedEventStyle(item)}
      onClick={() => onOpen(event)}
      title={`${displayEventTitle(event)}\n${eventTimeRange(event)}\n${eventOwnerLabel(event)}`}
    >
      <p className="truncate font-semibold">{displayEventTitle(event)}</p>
      <p className="mt-0.5 truncate opacity-80">{eventTimeRange(event)}</p>
      {expanded ? <p className="mt-1 truncate opacity-80">{eventOwnerLabel(event)}</p> : null}
    </button>
  );
}

export function CalendarEventChip({
  event,
  compact = false,
  dimmed = false,
  onOpen,
}: {
  event: CalendarEvent;
  compact?: boolean;
  dimmed?: boolean;
  onOpen: (event: CalendarEvent) => void;
}) {
  return (
    <button
      type="button"
      className={cn(
        'relative block w-full min-w-0 rounded-md border px-2 py-1 text-left text-xs transition hover:z-20 hover:shadow-sm',
        eventTone(event),
        dimmed && 'border-slate-200 bg-white text-slate-400 opacity-60',
      )}
      onClick={() => onOpen(event)}
      title={`${displayEventTitle(event)}\n${eventTimeRange(event)}\n${eventOwnerLabel(event)}`}
    >
      <div className="flex min-w-0 items-center gap-1">
        <span className="h-1.5 w-1.5 shrink-0 rounded-full bg-current" />
        <span className="truncate font-semibold">{displayEventTitle(event)}</span>
      </div>
      {!compact ? (
        <div className="mt-1 flex min-w-0 items-center gap-2 opacity-80">
          <Clock className="h-3 w-3 shrink-0" />
          <span className="truncate">{eventTimeRange(event)}</span>
        </div>
      ) : (
        <p className="mt-0.5 truncate opacity-80">{eventTimeRange(event)}</p>
      )}
      <p className="mt-0.5 truncate opacity-75">{eventOwnerLabel(event)}</p>
    </button>
  );
}
