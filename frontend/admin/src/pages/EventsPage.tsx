import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { adminApi } from '../api/adminApi';
import { EventFilters } from '../features/events/EventFilters';
import { EventTable } from '../features/events/EventTable';
import { ErrorState, LoadingState } from '../features/events/EventStates';
import { PageHeader } from '../shared/components/PageHeader';
import type { AdminEventListFilters } from '../types/admin';

const initialFilters: AdminEventListFilters = {
  page: 1,
  per_page: 25,
  sort: 'starts_at',
  direction: 'desc',
  include_deleted: false,
};

export function EventsPage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const [filters, setFiltersState] = useState<AdminEventListFilters>(() => filtersFromUrl(searchParams));
  const setFilters = (next: AdminEventListFilters | ((current: AdminEventListFilters) => AdminEventListFilters)) => {
    setFiltersState((current) => {
      const resolved = typeof next === 'function' ? next(current) : next;
      setSearchParams(paramsFromFilters(resolved), { replace: true });
      return resolved;
    });
  };
  const queryKey = useMemo(() => ['admin-events', filters], [filters]);
  const events = useQuery({
    queryKey,
    queryFn: () => adminApi.events(filters),
  });

  return (
    <>
      <PageHeader
        title="Eventos"
        description="Listagem operacional local para suporte, diagnostics e investigacao sem chamada Microsoft Graph ou Entra em leitura."
      />

      <div className="space-y-4">
        <EventFilters filters={filters} onChange={setFilters} />

        {events.isLoading ? <LoadingState label="Carregando eventos..." /> : null}
        {events.isError ? <ErrorState message={events.error.message} /> : null}
        {events.data ? (
          <EventTable
            data={events.data}
            onPageChange={(page) => {
              setFilters((current) => ({ ...current, page }));
            }}
          />
        ) : null}
      </div>
    </>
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
