import { Link } from 'react-router-dom';
import type { ReactNode } from 'react';
import { ChevronLeft, ChevronRight, ExternalLink } from 'lucide-react';
import type { AdminEventsPage } from '../../types/admin';
import { Button } from '../../shared/components/ui/Button';
import { Card } from '../../shared/components/ui/Card';
import { EventStatusBadge, OperationStateBadge, PublicationStateBadge, SourceSystemBadge } from './EventBadges';
import { EmptyState } from './EventStates';

type EventTableProps = {
  data: AdminEventsPage;
  onPageChange: (page: number) => void;
};

export function EventTable({ data, onPageChange }: EventTableProps) {
  if (data.items.length === 0) {
    return <EmptyState message="Nenhum evento encontrado para os filtros informados." />;
  }

  return (
    <Card className="p-0">
      <div className="overflow-x-auto">
        <table className="min-w-[1120px] w-full border-collapse text-left text-sm">
          <thead className="bg-muted text-xs uppercase text-slate-500">
            <tr>
              <Th>Evento</Th>
              <Th>Owner</Th>
              <Th>Periodo</Th>
              <Th>Source</Th>
              <Th>Status</Th>
              <Th>Publication</Th>
              <Th>Operation</Th>
              <Th>Organizacao</Th>
              <Th />
            </tr>
          </thead>
          <tbody>
            {data.items.map((event) => (
              <tr key={event.id} className="border-t border-border align-top">
                <Td>
                  <div className="max-w-72">
                    <p className="truncate font-medium text-ink">{event.title}</p>
                    <p className="mt-1 truncate text-xs text-slate-500">{event.id}</p>
                    {event.deleted_at ? <p className="mt-1 text-xs font-medium text-danger">soft-deleted</p> : null}
                  </div>
                </Td>
                <Td>
                  <p className="max-w-56 truncate">{event.owner_email ?? 'sem owner'}</p>
                  <p className="mt-1 max-w-56 truncate text-xs text-slate-500">{event.calendar_account_id ?? 'sem conta'}</p>
                </Td>
                <Td>
                  <p>{formatDate(event.starts_at)}</p>
                  <p className="mt-1 text-xs text-slate-500">{formatDate(event.ends_at)}</p>
                </Td>
                <Td>
                  <SourceSystemBadge value={event.source_system} />
                </Td>
                <Td>
                  <EventStatusBadge value={event.status} />
                </Td>
                <Td>
                  <PublicationStateBadge value={event.publication_diagnostics.state} />
                </Td>
                <Td>
                  <OperationStateBadge value={event.publication_diagnostics.operation_state} />
                </Td>
                <Td>
                  <p className="max-w-40 truncate">{event.team_code ?? 'sem equipe'}</p>
                  <p className="mt-1 max-w-40 truncate text-xs text-slate-500">{event.sector_code ?? 'sem setor'}</p>
                </Td>
                <Td>
                  <Link className="inline-flex items-center gap-1 text-sm font-semibold text-accent" to={`/admin/events/${event.id}`}>
                    Abrir
                    <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
                  </Link>
                </Td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-4 py-3 text-sm text-slate-600">
        <span>
          Pagina {data.pagination.page} de {data.pagination.last_page} - {data.pagination.total} eventos
        </span>
        <div className="flex gap-2">
          <Button
            className="h-8 px-2"
            variant="secondary"
            type="button"
            disabled={data.pagination.page <= 1}
            onClick={() => onPageChange(data.pagination.page - 1)}
          >
            <ChevronLeft className="h-4 w-4" aria-hidden="true" />
          </Button>
          <Button
            className="h-8 px-2"
            variant="secondary"
            type="button"
            disabled={data.pagination.page >= data.pagination.last_page}
            onClick={() => onPageChange(data.pagination.page + 1)}
          >
            <ChevronRight className="h-4 w-4" aria-hidden="true" />
          </Button>
        </div>
      </div>
    </Card>
  );
}

function Th({ children }: { children?: ReactNode }) {
  return <th className="px-4 py-3 font-semibold">{children}</th>;
}

function Td({ children }: { children: ReactNode }) {
  return <td className="px-4 py-3 text-slate-700">{children}</td>;
}

function formatDate(value: string | null | undefined): string {
  if (!value) {
    return 'sem data';
  }

  return new Intl.DateTimeFormat('pt-BR', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(new Date(value));
}
