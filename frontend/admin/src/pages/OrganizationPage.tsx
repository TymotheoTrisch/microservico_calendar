import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { ErrorState, LoadingState } from '../shared/components/States';

export function OrganizationPage() {
  const query = useQuery({ queryKey: ['admin-organization'], queryFn: adminApi.organization });
  const teams = Array.isArray(query.data?.teams) ? query.data.teams : [];
  const sectors = Array.isArray(query.data?.sectors) ? query.data.sectors : [];

  return (
    <>
      <PageHeader title="Organização" description="Equipes e setores resolvidos localmente a partir dos snapshots das contas." />
      <div className="grid gap-4 xl:grid-cols-2">
        {query.isLoading ? <LoadingState label="Carregando organização..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {query.data ? (
          <>
            <DataTable
              items={teams as Record<string, unknown>[]}
              emptyMessage="Nenhuma equipe resolvida."
              columns={[
                { key: 'name', header: 'Equipe', render: (item) => String(item.team_name ?? item.team_code ?? '-') },
                { key: 'count', header: 'Contas', render: (item) => String(item.accounts_count ?? 0) },
              ]}
            />
            <DataTable
              items={sectors as Record<string, unknown>[]}
              emptyMessage="Nenhum setor resolvido."
              columns={[
                { key: 'name', header: 'Setor', render: (item) => String(item.sector_name ?? item.sector_code ?? '-') },
                { key: 'count', header: 'Contas', render: (item) => String(item.accounts_count ?? 0) },
              ]}
            />
            <div className="xl:col-span-2">
              <JsonPreview title="Resumo de resolução" data={query.data} />
            </div>
          </>
        ) : null}
      </div>
    </>
  );
}
