import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { FilterBar } from '../shared/components/FilterBar';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';
import { formatOperationalDateTime } from '../shared/formatters/dateTime';
import type { AdminListFilters } from '../types/admin';

export function AuditLogsPage() {
  const [filters, setFilters] = useState<AdminListFilters>({ page: 1, per_page: 25 });
  const query = useQuery({ queryKey: ['admin-audit-logs', filters], queryFn: () => adminApi.auditLogs(filters) });
  const items = useMemo(() => query.data?.items ?? [], [query.data?.items]);

  return (
    <>
      <PageHeader title="Auditoria" description="Rastreabilidade local por request_id, entidade, operação e resultado." />
      <div className="space-y-4">
        <FilterBar search={filters.search} onSearchChange={(search) => setFilters((current) => ({ ...current, search, page: 1 }))} onClear={() => setFilters({ page: 1, per_page: 25 })}>
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="request_id" value={filters.request_id ?? ''} onChange={(event) => setFilters((current) => ({ ...current, request_id: event.target.value, page: 1 }))} />
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="operation_type" value={filters.operation_type ?? ''} onChange={(event) => setFilters((current) => ({ ...current, operation_type: event.target.value, page: 1 }))} />
          <select className="h-10 rounded-md border border-border px-3 text-sm" value={filters.status ?? ''} onChange={(event) => setFilters((current) => ({ ...current, status: event.target.value, page: 1 }))}>
            <option value="">Todos os status</option>
            <option value="success">Sucesso</option>
            <option value="failed">Falha</option>
            <option value="blocked">Bloqueado</option>
          </select>
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="entity_id" value={filters.entity_id ?? ''} onChange={(event) => setFilters((current) => ({ ...current, entity_id: event.target.value, page: 1 }))} />
        </FilterBar>
        {query.isLoading ? <LoadingState label="Carregando auditoria..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {query.data ? (
          <>
            <DataTable
              items={items}
              emptyMessage="Nenhum log de auditoria encontrado."
              columns={[
                { key: 'time', header: 'Data', render: (item) => formatOperationalDateTime(item.created_at) },
                { key: 'operation', header: 'Operação', render: (item) => String(item.operation_type ?? '-') },
                { key: 'entity', header: 'Entidade', render: (item) => `${String(item.entity_type ?? '-')}:${String(item.entity_id ?? '-')}` },
                { key: 'status', header: 'Status', render: (item) => <StatusBadge value={item.status} /> },
                { key: 'request', header: 'Request ID', render: (item) => <span className="font-mono text-xs">{String(item.request_id ?? '-')}</span> },
              ]}
            />
            {items[0] ? <JsonPreview title="Ver payload técnico do log mais recente" data={items[0]} /> : null}
          </>
        ) : null}
      </div>
    </>
  );
}
