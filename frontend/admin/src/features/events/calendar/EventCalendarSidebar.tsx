import { ChevronLeft, ChevronRight, Search } from 'lucide-react';
import type { AdminEventListFilters } from '../../../types/admin';
import { sourceSystemSelectOptions, useSourceSystemOptions } from '../../../shared/hooks/useSourceSystemOptions';
import { cn } from '../../../shared/utils/cn';
import { weekDays } from './eventCalendarConstants';
import { addMonths, isSameDate, isSameMonth, isSameWeek, monthGrid, monthTitle, toInputDate } from './eventCalendarDateUtils';
import type { EventCalendarMode, OrganizationOption } from './eventCalendarTypes';
import { CalendarSelect, IconButton } from './EventCalendarControls';

export function EventCalendarSidebar({
  selectedDate,
  mode,
  filters,
  teams,
  sectors,
  onDateChange,
  onFilterChange,
  onClear,
}: {
  selectedDate: Date;
  mode: EventCalendarMode;
  filters: AdminEventListFilters;
  teams: OrganizationOption[];
  sectors: OrganizationOption[];
  onDateChange: (date: string) => void;
  onFilterChange: <K extends keyof AdminEventListFilters>(key: K, value: AdminEventListFilters[K]) => void;
  onClear: () => void;
}) {
  const miniDays = monthGrid(selectedDate);
  const availableSourceOptions = useSourceSystemOptions();
  const sourceOptions = sourceSystemSelectOptions(availableSourceOptions, filters.source_system);

  return (
    <div className="space-y-5">
      <div>
        <div className="flex items-center justify-between gap-3">
          <div>
            <p className="text-sm font-semibold text-ink">{monthTitle(selectedDate)}</p>
            <p className="text-xs text-slate-500">Selecione o período</p>
          </div>
          <div className="flex gap-1">
            <IconButton label="Mês anterior" onClick={() => onDateChange(toInputDate(addMonths(selectedDate, -1)))}>
              <ChevronLeft className="h-4 w-4" />
            </IconButton>
            <IconButton label="Próximo mês" onClick={() => onDateChange(toInputDate(addMonths(selectedDate, 1)))}>
              <ChevronRight className="h-4 w-4" />
            </IconButton>
          </div>
        </div>

        <div className="mt-3 grid grid-cols-7 gap-1 text-center text-xs">
          {weekDays.map((day) => (
            <span key={day} className="py-1 font-semibold text-slate-500">{day.slice(0, 1)}</span>
          ))}
          {miniDays.map((day) => (
            <button
              key={day.toISOString()}
              type="button"
              className={cn(
                'rounded-md py-1.5 text-xs font-medium transition hover:bg-white',
                !isSameMonth(day, selectedDate) && 'text-slate-400',
                isSameDate(day, selectedDate) && 'bg-accent text-white hover:bg-accent',
                mode === 'week' && isSameWeek(day, selectedDate) && !isSameDate(day, selectedDate) && 'bg-teal-50 text-teal-800',
              )}
              onClick={() => onDateChange(toInputDate(day))}
            >
              {day.getDate()}
            </button>
          ))}
        </div>
      </div>

      <div className="space-y-3 border-t border-border pt-4">
        <div className="flex items-center justify-between gap-3">
          <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Filtros do calendário</p>
          <button type="button" className="text-xs font-semibold text-accent hover:text-teal-800" onClick={onClear}>
            Limpar
          </button>
        </div>
        <div className="relative">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            className="admin-input !pl-10"
            value={filters.search ?? ''}
            onChange={(event) => onFilterChange('search', event.target.value)}
            placeholder="Pesquisar evento..."
          />
        </div>
        <CalendarSelect label="Origem" value={filters.source_system ?? ''} onChange={(value) => onFilterChange('source_system', value)}>
          <option value="">Todas</option>
          {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </CalendarSelect>
        <CalendarSelect label="Status" value={filters.status ?? ''} onChange={(value) => onFilterChange('status', value)}>
          <option value="">Todos</option>
          <option value="active">Ativo</option>
          <option value="cancelled">Cancelado</option>
        </CalendarSelect>
        <CalendarSelect label="Publicação" value={filters.publication_state ?? ''} onChange={(value) => onFilterChange('publication_state', value)}>
          <option value="">Todas</option>
          <option value="updated">Atualizado</option>
          <option value="pending">Pendente</option>
          <option value="failed">Falhou</option>
          <option value="not_applicable">Não aplicável</option>
        </CalendarSelect>
        <CalendarSelect label="Equipe" value={filters.team_code ?? ''} onChange={(value) => onFilterChange('team_code', value)}>
          <option value="">Todas</option>
          {selectedFallback(filters.team_code, teams)}
          {teams.map((team) => <option key={team.code} value={team.code}>{team.name}</option>)}
        </CalendarSelect>
        <CalendarSelect label="Setor" value={filters.sector_code ?? ''} onChange={(value) => onFilterChange('sector_code', value)}>
          <option value="">Todos</option>
          {selectedFallback(filters.sector_code, sectors)}
          {sectors.map((sector) => <option key={sector.code} value={sector.code}>{sector.name}</option>)}
        </CalendarSelect>
      </div>
    </div>
  );
}

function selectedFallback(value: string | undefined, options: OrganizationOption[]) {
  if (!value || options.some((option) => option.code === value)) {
    return null;
  }

  return <option value={value}>{value}</option>;
}
