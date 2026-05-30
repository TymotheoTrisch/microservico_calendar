import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { PageHeader } from '../shared/components/PageHeader';
import { ErrorState, LoadingState } from '../shared/components/States';

export function SecurityRolesPage() {
  const query = useQuery({ queryKey: ['admin-security-roles'], queryFn: adminApi.securityRoles });
  const profilesQuery = useQuery({ queryKey: ['admin-calendar-access-profiles'], queryFn: adminApi.calendarAccessProfiles });

  return (
    <>
      <PageHeader title="Roles e permissoes" description="Roles tecnicas do painel ficam separadas dos perfis de calendario das Contas Outlook." />
      <div className="space-y-4">
        {query.isLoading ? <LoadingState label="Carregando roles..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {profilesQuery.isLoading ? <LoadingState label="Carregando perfis de calendario..." /> : null}
        {profilesQuery.isError ? <ErrorState message={profilesQuery.error.message} /> : null}
        <section className="space-y-2">
          <div>
            <h2 className="text-sm font-semibold text-ink">Roles tecnicas do painel</h2>
            <p className="text-sm text-slate-600">Controlam bootstrap local, seguranca e operacao administrativa. Nao sao perfis de Conta Outlook.</p>
          </div>
        <DataTable
          items={query.data ?? []}
          emptyMessage="Nenhuma role administrativa encontrada. Execute admin:sync-roles."
          columns={[
            { key: 'name', header: 'Role', render: (item) => <div><p className="font-medium text-ink">{item.name}</p><p className="text-xs text-slate-500">{item.display_name}</p></div> },
            { key: 'description', header: 'Descricao', render: (item) => item.description },
            { key: 'permissions', header: 'Permissoes', render: (item) => <span className="text-xs">{item.permissions.join(', ')}</span> },
          ]}
        />
        </section>
        <section className="space-y-2">
          <div>
            <h2 className="text-sm font-semibold text-ink">Perfis de calendario das Contas Outlook</h2>
            <p className="text-sm text-slate-600">Controlam leitura e operacao sobre propria conta, equipe, setor ou todos os calendarios quando a Conta Outlook entra via Entra ID.</p>
          </div>
          <DataTable
            items={profilesQuery.data ?? []}
            emptyMessage="Nenhum perfil de calendario encontrado."
            columns={[
              { key: 'name', header: 'Perfil de calendario', render: (item) => <div><p className="font-medium text-ink">{item.name}</p><p className="font-mono text-xs text-slate-500">{item.code}</p></div> },
              { key: 'description', header: 'Descricao', render: (item) => item.description ?? '-' },
              { key: 'scope', header: 'Escopo', render: (item) => calendarScope(item) },
            ]}
          />
        </section>
      </div>
    </>
  );
}

function calendarScope(item: Record<string, unknown>): string {
  const scopes = [];

  if (item.can_read_own || item.can_write_own) scopes.push('propria conta');
  if (item.can_read_team || item.can_write_team) scopes.push('equipe');
  if (item.can_read_sector || item.can_write_sector) scopes.push('setor');
  if (item.can_read_all || item.can_write_all) scopes.push('todos os calendarios');

  return scopes.length > 0 ? scopes.join(', ') : 'sem escopo';
}
