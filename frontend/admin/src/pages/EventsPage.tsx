import { useMemo } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { adminApi } from '../api/adminApi';
import { EventCalendarView, type EventCalendarMode } from '../features/events/EventCalendarView';
import { EventFilters } from '../features/events/EventFilters';
import { EventTable } from '../features/events/EventTable';
import { ErrorState, LoadingState } from '../features/events/EventStates';
import { PageHeader } from '../shared/components/PageHeader';
import { cn } from '../shared/utils/cn';
import type { AdminEventListFilters } from '../types/admin';

const initialFilters: AdminEventListFilters = {
  page: 1,
  per_page: 25,
  include_deleted: false,
};

type EventViewMode = 'list' | 'calendar';

export function EventsPage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const filters = useMemo(() => filtersFromUrl(searchParams), [searchParams]);
  const viewMode = eventViewFromUrl(searchParams.get('view'));
  const calendarMode = eventCalendarModeFromUrl(searchParams.get('calendar_mode'));
  const calendarDate = searchParams.get('calendar_date') ?? todayInputDate();
  const setFilters = (next: AdminEventListFilters | ((current: AdminEventListFilters) => AdminEventListFilters)) => {
    const resolved = typeof next === 'function' ? next(filters) : next;
    setSearchParams(mergeParams(searchParams, paramsFromFilters(resolved)), { replace: true });
  };
  const setViewMode = (nextView: EventViewMode) => {
    const next = new URLSearchParams(searchParams);
    if (nextView === 'list') {
      next.delete('view');
    } else {
      next.set('view', nextView);
      next.delete('page');
    }
    setSearchParams(next, { replace: true });
  };
  const setCalendarMode = (nextMode: EventCalendarMode) => {
    const next = new URLSearchParams(searchParams);
    next.set('view', 'calendar');
    next.set('calendar_mode', nextMode);
    next.delete('page');
    setSearchParams(next, { replace: true });
  };
  const setCalendarDate = (nextDate: string) => {
    const next = new URLSearchParams(searchParams);
    next.set('view', 'calendar');
    next.set('calendar_date', nextDate);
    next.delete('page');
    setSearchParams(next, { replace: true });
  };
  const events = useQuery({
    queryKey: ['admin-events', filters],
    queryFn: () => adminApi.events(filters),
    enabled: viewMode === 'list',
    placeholderData: keepPreviousData,
  });
  const organization = useQuery({
    queryKey: ['admin-events-organization-options'],
    queryFn: () => adminApi.organization({ per_page: 100 }),
    staleTime: 5 * 60 * 1000,
  });

  return (
    <>
      <PageHeader
        title="Eventos"
        description="Listagem operacional local para suporte, diagnóstico e investigação sem chamada Microsoft Graph ou Entra em leitura."
      />

      <div className="space-y-4">
        <ViewSwitcher viewMode={viewMode} onChange={setViewMode} />

        {viewMode === 'list' ? (
          <>
            <EventFilters
              filters={filters}
              organization={organization.data}
              onChange={setFilters}
            />

            {events.isLoading ? <LoadingState label="Carregando eventos..." /> : null}
            {events.isError ? <ErrorState message={events.error.message} /> : null}
            {events.data ? (
              <EventTable
                data={events.data}
                sort={filters.sort}
                direction={filters.direction}
                onPageChange={(page) => {
                  setFilters((current) => ({ ...current, page }));
                }}
                onPerPageChange={(per_page) => {
                  setFilters((current) => ({ ...current, per_page, page: 1 }));
                }}
                onSortChange={(sort, direction) => {
                  setFilters((current) => ({ ...current, sort, direction, page: 1 }));
                }}
              />
            ) : null}
          </>
        ) : (
          <EventCalendarView
            filters={filters}
            organization={organization.data}
            mode={calendarMode}
            selectedDate={calendarDate}
            onFiltersChange={setFilters}
            onModeChange={setCalendarMode}
            onDateChange={setCalendarDate}
          />
        )}
      </div>
    </>
  );
}

function ViewSwitcher({ viewMode, onChange }: { viewMode: EventViewMode; onChange: (mode: EventViewMode) => void }) {
  return (
    <div className="flex justify-end">
      <div className="inline-flex rounded-md border border-border bg-surface p-1 shadow-sm">
        {[
          ['list', 'Lista'],
          ['calendar', 'Calendário'],
        ].map(([mode, label]) => (
          <button
            key={mode}
            type="button"
            className={cn(
              'rounded px-3 py-1.5 text-sm font-semibold transition',
              viewMode === mode ? 'bg-accent text-white shadow-sm' : 'text-slate-600 hover:bg-slate-50 hover:text-ink',
            )}
            onClick={() => onChange(mode as EventViewMode)}
          >
            {label}
          </button>
        ))}
      </div>
    </div>
  );
}

function filtersFromUrl(params: URLSearchParams): AdminEventListFilters {
  return {
    ...initialFilters,
    owner_email: params.get('owner_email') ?? undefined,
    source_system: params.get('source_system') ?? undefined,
    status: params.get('status') ?? undefined,
    publication_state: params.get('publication_state') ?? undefined,
    operation_state: params.get('operation_state') ?? undefined,
    team_code: params.get('team_code') ?? undefined,
    sector_code: params.get('sector_code') ?? undefined,
    starts_at_from: params.get('starts_at_from') ?? undefined,
    starts_at_to: params.get('starts_at_to') ?? undefined,
    search: params.get('search') ?? undefined,
    include_deleted: params.get('include_deleted') === 'true',
    page: Number(params.get('page') ?? initialFilters.page),
    per_page: Number(params.get('per_page') ?? initialFilters.per_page),
    sort: eventSortFromUrl(params.get('sort')),
    direction: eventDirectionFromUrl(params.get('direction')),
  };
}

function paramsFromFilters(filters: AdminEventListFilters): URLSearchParams {
  const params = new URLSearchParams();
  Object.entries(filters).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '' || (key === 'include_deleted' && value === false)) {
      return;
    }
    params.set(key, String(value));
  });
  return params;
}

function eventSortFromUrl(value: string | null): AdminEventListFilters['sort'] {
  const allowed = ['title', 'owner_email', 'starts_at', 'source_system', 'status', 'event_type', 'publication_state', 'team_name'] as const;

  return allowed.find((item) => item === value) ?? undefined;
}

function eventDirectionFromUrl(value: string | null): AdminEventListFilters['direction'] {
  return value === 'asc' || value === 'desc' ? value : undefined;
}

function eventViewFromUrl(value: string | null): EventViewMode {
  return value === 'calendar' ? 'calendar' : 'list';
}

function eventCalendarModeFromUrl(value: string | null): EventCalendarMode {
  return value === 'day' || value === 'week' || value === 'month' ? value : 'month';
}

function todayInputDate(): string {
  const today = new Date();
  return [
    today.getFullYear(),
    String(today.getMonth() + 1).padStart(2, '0'),
    String(today.getDate()).padStart(2, '0'),
  ].join('-');
}

function mergeParams(current: URLSearchParams, nextFilters: URLSearchParams): URLSearchParams {
  const params = new URLSearchParams(current);
  Array.from(params.keys()).forEach((key) => {
    if (!['view', 'calendar_mode', 'calendar_date'].includes(key)) {
      params.delete(key);
    }
  });
  nextFilters.forEach((value, key) => params.set(key, value));
  return params;
}
