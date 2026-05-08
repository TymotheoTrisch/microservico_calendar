import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';

export function ConsumersPage() {
  const query = useQuery({ queryKey: ['admin-consumers'], queryFn: adminApi.consumers });
  const items = query.data?.items ?? [];

  return (
    <>
      <PageHeader title="Consumers e grants" description="Leitura operacional dos consumidores externos, escopos, operações e grants persistidos." />
      <div className="space-y-4">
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
            <JsonPreview title="Consumers completos" data={items} />
          </>
        ) : null}
      </div>
    </>
  );
}
