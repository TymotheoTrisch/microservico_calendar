import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { PageHeader } from '../shared/components/PageHeader';
import { ErrorState, LoadingState } from '../shared/components/States';

export function SecurityRolesPage() {
  const query = useQuery({ queryKey: ['admin-security-roles'], queryFn: adminApi.securityRoles });

  return (
    <>
      <PageHeader title="Roles e permissoes" description="Catalogo local de roles administrativas e permissoes efetivas." />
      <div className="space-y-4">
        {query.isLoading ? <LoadingState label="Carregando roles..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        <DataTable
          items={query.data ?? []}
          emptyMessage="Nenhuma role administrativa encontrada. Execute admin:sync-roles."
          columns={[
            { key: 'name', header: 'Role', render: (item) => <div><p className="font-medium text-ink">{item.name}</p><p className="text-xs text-slate-500">{item.display_name}</p></div> },
            { key: 'description', header: 'Descricao', render: (item) => item.description },
            { key: 'permissions', header: 'Permissoes', render: (item) => <span className="text-xs">{item.permissions.join(', ')}</span> },
          ]}
        />
      </div>
    </>
  );
}
