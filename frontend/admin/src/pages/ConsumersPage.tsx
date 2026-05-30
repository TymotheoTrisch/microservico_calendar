import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { FilterBar } from '../shared/components/FilterBar';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';
import type { AdminListFilters } from '../types/admin';

export function ConsumersPage() {
  const [filters, setFilters] = useState<AdminListFilters>({ page: 1, per_page: 25 });
  const query = useQuery({ queryKey: ['admin-consumers', filters], queryFn: () => adminApi.consumers(filters) });
  const items = query.data?.items ?? [];

  return (
    <>
      <PageHeader title="Consumers e grants" description="Leitura operacional dos consumidores externos, escopos, operações e grants persistidos." />
      <div className="space-y-4">
        <FilterBar search={filters.search} onSearchChange={(search) => setFilters((current) => ({ ...current, search, page: 1 }))} onClear={() => setFilters({ page: 1, per_page: 25 })}>
          <select className="h-10 rounded-md border border-border px-3 text-sm" value={filters.status ?? ''} onChange={(event) => setFilters((current) => ({ ...current, status: event.target.value, page: 1 }))}>
            <option value="">Todos os status</option>
            <option value="enabled">Ativo</option>
            <option value="disabled">Desabilitado</option>
          </select>
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="source_system" value={filters.source_system ?? ''} onChange={(event) => setFilters((current) => ({ ...current, source_system: event.target.value, page: 1 }))} />
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="consumer_id" value={filters.consumer_id ?? ''} onChange={(event) => setFilters((current) => ({ ...current, consumer_id: event.target.value, page: 1 }))} />
        </FilterBar>
        {query.isLoading ? <LoadingState label="Carregando consumers..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {query.data ? (
          <>
            <DataTable
              items={items}
              emptyMessage="Nenhum consumer encontrado. Execute consumers:sync-from-config --apply no backend."
              columns={[
                { key: 'id', header: 'Consumer', render: (item) => String(item.consumer_id ?? '-') },
                { key: 'source', header: 'Origem', render: (item) => <StatusBadge value={item.source_system} /> },
                { key: 'enabled', header: 'Status', render: (item) => <StatusBadge value={item.enabled ? 'enabled' : 'disabled'} /> },
                { key: 'all', header: 'Todas as contas', render: (item) => String(item.allow_all_accounts ? 'Sim' : 'Não') },
                { key: 'scopes', header: 'Scopes', render: (item) => Array.isArray(item.scopes) ? item.scopes.join(', ') : '-' },
              ]}
            />
          </>
        ) : null}
      </div>
    </>
  );
}
