import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '../../../shared/components/ui/Button';
import { cn } from '../../../shared/utils/cn';
import { moveAnchor, rangeTitle, toInputDate } from './eventCalendarDateUtils';
import type { EventCalendarMode } from './eventCalendarTypes';
import { IconButton } from './EventCalendarControls';

export function EventCalendarToolbar({
  anchor,
  mode,
  total,
  onDateChange,
  onModeChange,
}: {
  anchor: Date;
  mode: EventCalendarMode;
  total: number;
  onDateChange: (date: string) => void;
  onModeChange: (mode: EventCalendarMode) => void;
}) {
  return (
    <header className="flex flex-col gap-3 px-4 py-3 xl:flex-row xl:items-center xl:justify-between">
      <div className="min-w-0">
        <div className="flex items-center gap-2 text-xs font-medium text-slate-500">
          <CalendarDays className="h-4 w-4" />
          {total} evento{total === 1 ? '' : 's'} no período
        </div>
        <h2 className="mt-1 truncate text-xl font-semibold text-ink">{rangeTitle(anchor, mode)}</h2>
      </div>

      <div className="flex flex-wrap items-center gap-2">
        <div className="inline-flex rounded-md border border-border bg-slate-50 p-1">
          {[
            ['day', 'Dia'],
            ['week', 'Semana'],
            ['month', 'Mês'],
          ].map(([value, label]) => (
            <button
              key={value}
              type="button"
              className={cn(
                'rounded px-3 py-1.5 text-sm font-semibold transition',
                mode === value ? 'bg-white text-ink shadow-sm' : 'text-slate-500 hover:text-ink',
              )}
              onClick={() => onModeChange(value as EventCalendarMode)}
            >
              {label}
            </button>
          ))}
        </div>
        <Button type="button" variant="secondary" className="h-9 px-3" onClick={() => onDateChange(toInputDate(new Date()))}>
          Hoje
        </Button>
        <IconButton label="Período anterior" onClick={() => onDateChange(toInputDate(moveAnchor(anchor, mode, -1)))}>
          <ChevronLeft className="h-4 w-4" />
        </IconButton>
        <IconButton label="Próximo período" onClick={() => onDateChange(toInputDate(moveAnchor(anchor, mode, 1)))}>
          <ChevronRight className="h-4 w-4" />
        </IconButton>
      </div>
    </header>
  );
}
