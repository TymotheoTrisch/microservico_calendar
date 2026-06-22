import { Link } from 'react-router-dom';
import { ExternalLink } from 'lucide-react';
import type { AdminEventListFilters, AdminEventsPage } from '../../types/admin';
import { EventStatusBadge, PublicationStateBadge, SourceSystemBadge } from './EventBadges';
import { EmptyState } from './EventStates';
import { Pagination } from '../../shared/components/Pagination';
import { formatOperationalDateTime } from '../../shared/formatters/dateTime';
import { DataTable } from '../../shared/components/DataTable';
import { ExportButtons } from '../../shared/components/ExportButtons';

type EventTableProps = {
  data: AdminEventsPage;
  sort?: AdminEventListFilters['sort'];
  direction?: AdminEventListFilters['direction'];
  onPageChange: (page: number) => void;
  onPerPageChange: (perPage: number) => void;
  onSortChange: (sort: NonNullable<AdminEventListFilters['sort']>, direction: NonNullable<AdminEventListFilters['direction']>) => void;
};

export function EventTable({ data, sort, direction, onPageChange, onPerPageChange, onSortChange }: EventTableProps) {
  if (data.items.length === 0) {
    return <EmptyState message="Nenhum evento encontrado para os filtros informados." />;
  }

  return (
    <div className="space-y-3">
      <div className="flex justify-end">
        <ExportButtons
          items={data.items}
          fileName="eventos"
          columns={[
            { key: 'title', header: 'Título', value: (event) => event.title },
            { key: 'owner_email', header: 'Responsável', value: (event) => event.owner_email },
            { key: 'starts_at', header: 'Início', value: (event) => formatDate(event.starts_at) },
            { key: 'ends_at', header: 'Fim', value: (event) => formatDate(event.ends_at) },
            { key: 'source_system', header: 'Origem', value: (event) => event.source_system },
            { key: 'status', header: 'Status', value: (event) => event.status },
          ]}
        />
      </div>
      <DataTable
        items={data.items}
        rowKey={(event) => event.id}
        emptyMessage="Nenhum evento encontrado."
        sort={sort ? { key: sort, direction: direction ?? 'asc' } : null}
        onSortChange={(nextSort) => {
          onSortChange(nextSort.key as NonNullable<AdminEventListFilters['sort']>, nextSort.direction);
        }}
        columns={[
          { key: 'title', header: 'Evento', sortKey: 'title', render: (event) => (
                  <div className="max-w-72">
                    <p className="truncate font-medium text-ink">{event.title}</p>
                    <p className="mt-1 truncate text-xs text-slate-500">{event.id}</p>
                    {event.deleted_at ? <p className="mt-1 text-xs font-medium text-danger">soft-deleted</p> : null}
                  </div>
          ) },
          { key: 'owner_email', header: 'Responsável', sortKey: 'owner_email', render: (event) => (
                  <p className="max-w-56 truncate">{event.owner_email ?? 'sem owner'}</p>
          ) },
          { key: 'starts_at', header: 'Período', sortKey: 'starts_at', render: (event) => (
                <div>
                  <p>{formatDate(event.starts_at)}</p>
                  <p className="mt-1 text-xs text-slate-500">{formatDate(event.ends_at)}</p>
                </div>
          ) },
          { key: 'source', header: 'Origem', sortKey: 'source_system', render: (event) => <SourceSystemBadge value={event.source_system} /> },
          { key: 'status', header: 'Status', sortKey: 'status', render: (event) => <EventStatusBadge value={event.status} /> },
          { key: 'event_type', header: 'Tipo', sortKey: 'event_type', render: (event) => <span className="text-sm text-ink">{formatEventType(event.event_type)}</span> },
          { key: 'publication', header: 'Publicação', sortKey: 'publication_state', render: (event) => <PublicationStateBadge value={event.publication_diagnostics.state} /> },
          { key: 'organization', header: 'Organização', sortKey: 'team_name', render: (event) => (
                <div>
                  <p className="max-w-44 truncate">{organizationLabel(event.team_name, event.team_code, 'sem equipe')}</p>
                  <p className="mt-1 max-w-44 truncate text-xs text-slate-500">{organizationLabel(event.sector_name, event.sector_code, 'sem setor')}</p>
                </div>
          ) },
          { key: 'actions', header: '', sortable: false, render: (event) => (
                  <Link className="inline-flex items-center gap-1 text-sm font-semibold text-accent" to={`/admin/events/${event.id}`}>
                    Abrir
                    <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                  </Link>
          ) },
        ]}
      />

      <div>
        <Pagination page={data.pagination.page} lastPage={data.pagination.last_page} total={data.pagination.total} perPage={data.pagination.per_page} onPage={onPageChange} onPerPage={onPerPageChange} />
      </div>
    </div>
  );
}

function formatDate(value: string | null | undefined): string {
  return formatOperationalDateTime(value);
}

function organizationLabel(name: string | null, code: string | null, fallback: string): string {
  if (name && code && name !== code) {
    return `${name} (${code})`;
  }

  return name ?? code ?? fallback;
}

function formatEventType(value: string): string {
  const labels: Record<string, string> = {
    home_office: 'Home Office',
    personal_event: 'Evento pessoal',
    blackout_period: 'Bloqueio',
    holiday: 'Feriado',
  };

  return labels[value] ?? value;
}
