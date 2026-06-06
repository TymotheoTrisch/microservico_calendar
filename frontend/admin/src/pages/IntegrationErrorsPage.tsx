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

export function IntegrationErrorsPage() {
  const [filters, setFilters] = useState<AdminListFilters>({ page: 1, per_page: 25 });
  const query = useQuery({ queryKey: ['admin-integration-errors', filters], queryFn: () => adminApi.integrationErrors(filters) });
  const items = useMemo(() => query.data?.items ?? [], [query.data?.items]);

  return (
    <>
      <PageHeader title="Erros de integração" description="Falhas locais registradas nas integrações, com mensagens e payloads sanitizados." />
      <div className="space-y-4">
        <FilterBar search={filters.search} onSearchChange={(search) => setFilters((current) => ({ ...current, search, page: 1 }))} onClear={() => setFilters({ page: 1, per_page: 25 })}>
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="error_code" value={filters.error_code ?? ''} onChange={(event) => setFilters((current) => ({ ...current, error_code: event.target.value, page: 1 }))} />
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="entity_id" value={filters.entity_id ?? ''} onChange={(event) => setFilters((current) => ({ ...current, entity_id: event.target.value, page: 1 }))} />
          <select className="h-10 rounded-md border border-border px-3 text-sm" value={filters.retryable === undefined ? '' : String(filters.retryable)} onChange={(event) => setFilters((current) => ({ ...current, retryable: event.target.value === '' ? undefined : event.target.value === 'true', page: 1 }))}>
            <option value="">Retentável?</option>
            <option value="true">Sim</option>
            <option value="false">Não</option>
          </select>
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="operation_type" value={filters.operation_type ?? ''} onChange={(event) => setFilters((current) => ({ ...current, operation_type: event.target.value, page: 1 }))} />
        </FilterBar>
        {query.isLoading ? <LoadingState label="Carregando erros..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {query.data ? (
          <>
            <DataTable
              items={items}
              emptyMessage="Nenhum erro de integração encontrado."
              columns={[
                { key: 'time', header: 'Ocorrido em', render: (item) => formatOperationalDateTime(item.occurred_at) },
                { key: 'operation', header: 'Operação', render: (item) => String(item.operation_type ?? '-') },
                { key: 'entity', header: 'Entidade', render: (item) => `${String(item.entity_type ?? '-')}:${String(item.entity_id ?? '-')}` },
                { key: 'code', header: 'Código', render: (item) => String(item.error_code ?? '-') },
                { key: 'retryable', header: 'Retentável', render: (item) => <StatusBadge value={item.retryable ? 'retrying' : 'not_applicable'} /> },
              ]}
            />
            {items[0] ? <JsonPreview title="Ver payload técnico do erro mais recente" data={items[0]} /> : null}
          </>
        ) : null}
      </div>
    </>
  );
}
