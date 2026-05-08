import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { FilterBar } from '../shared/components/FilterBar';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import type { AdminListFilters } from '../types/admin';

export function CalendarAccountsPage() {
  const [filters, setFilters] = useState<AdminListFilters>({ page: 1, per_page: 25 });
  const [rangeAccountId, setRangeAccountId] = useState<string | null>(null);
  const [rangeInput, setRangeInput] = useState({ starts_at: '', ends_at: '' });
  const [feedback, setFeedback] = useState<string | null>(null);
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ['admin-calendar-accounts', filters], queryFn: () => adminApi.calendarAccounts(filters) });
  const action = useMutation({
    mutationFn: (input: { type: 'full' | 'incremental' | 'range' | 'recover'; accountId: string; starts_at?: string; ends_at?: string }) => {
      if (input.type === 'full') return adminApi.syncAccountFull(input.accountId);
      if (input.type === 'incremental') return adminApi.syncAccountIncremental(input.accountId);
      if (input.type === 'recover') return adminApi.recoverAccount(input.accountId);
      return adminApi.syncAccountRange(input.accountId, { starts_at: input.starts_at ?? '', ends_at: input.ends_at ?? '' });
    },
    onSuccess: async (result) => {
      setFeedback(`${result.operation}: ${result.status}. ${result.sync_job_id ? `Job ${result.sync_job_id}.` : ''} ${result.next_step ?? ''}`);
      await queryClient.invalidateQueries({ queryKey: ['admin-calendar-accounts'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-sync-status'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
    },
  });
  const items = useMemo(() => query.data?.items ?? [], [query.data?.items]);
  const pagination = query.data?.pagination;

  return (
    <>
      <PageHeader title="Contas de calendário" description="Contas locais usadas para sincronização Microsoft Graph, snapshots de equipe/setor e checkpoints." />
      <div className="space-y-4">
        <FilterBar
          search={filters.search}
          onSearchChange={(search) => setFilters((current) => ({ ...current, search, page: 1 }))}
          onClear={() => setFilters({ page: 1, per_page: 25 })}
        >
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="owner_email" value={filters.owner_email ?? ''} onChange={(event) => setFilters((current) => ({ ...current, owner_email: event.target.value, page: 1 }))} />
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="team_code" value={filters.team_code ?? ''} onChange={(event) => setFilters((current) => ({ ...current, team_code: event.target.value, page: 1 }))} />
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="sector_code" value={filters.sector_code ?? ''} onChange={(event) => setFilters((current) => ({ ...current, sector_code: event.target.value, page: 1 }))} />
        </FilterBar>
        {query.isLoading ? <LoadingState label="Carregando contas..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {action.isError ? <ErrorState message={action.error.message} /> : null}
        {feedback ? <div className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{feedback}</div> : null}
        {query.data ? (
          <>
            <DataTable
              items={items}
              emptyMessage="Nenhuma conta encontrada."
              columns={[
                { key: 'owner', header: 'Responsável', render: (item) => String(item.owner_email ?? '-') },
                { key: 'source', header: 'Origem', render: (item) => <StatusBadge value={item.source_system} /> },
                { key: 'sync', header: 'Sync', render: (item) => <StatusBadge value={item.sync_enabled ? 'enabled' : 'disabled'} /> },
                { key: 'team', header: 'Equipe', render: (item) => String(item.team_name ?? item.team_code ?? '-') },
                { key: 'sector', header: 'Setor', render: (item) => String(item.sector_name ?? item.sector_code ?? '-') },
                { key: 'org', header: 'Organização', render: (item) => <StatusBadge value={item.organization_resolution_status} /> },
                { key: 'last', header: 'Último sync', render: (item) => String(item.last_synced_at ?? '-') },
                {
                  key: 'actions',
                  header: 'Ações',
                  render: (item) => {
                    const accountId = String(item.id ?? '');

                    if (!accountId) {
                      return '-';
                    }

                    return (
                      <div className="flex flex-wrap gap-2">
                        <Button className="h-8 px-2" type="button" variant="secondary" disabled={action.isPending} onClick={() => runAccountAction('incremental', accountId)}>
                          Incremental
                        </Button>
                        <Button className="h-8 px-2" type="button" variant="secondary" disabled={action.isPending} onClick={() => runAccountAction('full', accountId)}>
                          Completa
                        </Button>
                        <Button className="h-8 px-2" type="button" variant="secondary" disabled={action.isPending} onClick={() => setRangeAccountId(accountId)}>
                          Intervalo
                        </Button>
                        <Button className="h-8 px-2" type="button" variant="danger" disabled={action.isPending} onClick={() => runAccountAction('recover', accountId)}>
                          Recuperar
                        </Button>
                      </div>
                    );
                  },
                },
              ]}
            />
            {rangeAccountId ? (
              <div className="rounded-md border border-border bg-surface p-4 shadow-panel">
                <div className="flex flex-wrap items-end gap-3">
                  <div>
                    <p className="text-sm font-semibold text-ink">Sincronizar intervalo</p>
                    <p className="mt-1 text-xs text-slate-500">
                      Conta <span className="font-mono">{rangeAccountId}</span>
                    </p>
                  </div>
                  <input
                    className="h-10 rounded-md border border-border px-3 text-sm"
                    type="datetime-local"
                    value={rangeInput.starts_at}
                    onChange={(event) => setRangeInput((current) => ({ ...current, starts_at: event.target.value }))}
                  />
                  <input
                    className="h-10 rounded-md border border-border px-3 text-sm"
                    type="datetime-local"
                    value={rangeInput.ends_at}
                    onChange={(event) => setRangeInput((current) => ({ ...current, ends_at: event.target.value }))}
                  />
                  <Button type="button" disabled={action.isPending || !rangeInput.starts_at || !rangeInput.ends_at} onClick={() => submitRange()}>
                    Executar
                  </Button>
                  <Button type="button" variant="secondary" onClick={() => setRangeAccountId(null)}>
                    Cancelar
                  </Button>
                </div>
              </div>
            ) : null}
            <Pagination page={pagination?.page ?? 1} lastPage={pagination?.last_page ?? 1} onPage={(page) => setFilters((current) => ({ ...current, page }))} />
          </>
        ) : null}
      </div>
    </>
  );

  function runAccountAction(type: 'full' | 'incremental' | 'recover', accountId: string) {
    const labels = {
      full: 'sincronização completa',
      incremental: 'sincronização incremental',
      recover: 'recuperação da conta',
    };

    if (window.confirm(`Confirmar ${labels[type]}?`)) {
      action.mutate({ type, accountId });
    }
  }

  function submitRange() {
    if (!rangeAccountId) return;

    action.mutate({
      type: 'range',
      accountId: rangeAccountId,
      starts_at: new Date(rangeInput.starts_at).toISOString(),
      ends_at: new Date(rangeInput.ends_at).toISOString(),
    });
    setRangeAccountId(null);
  }
}

function Pagination({ page, lastPage, onPage }: { page: number; lastPage: number; onPage: (page: number) => void }) {
  return (
    <div className="flex items-center justify-end gap-2">
      <Button variant="secondary" disabled={page <= 1} onClick={() => onPage(page - 1)}>Anterior</Button>
      <span className="text-sm text-slate-600">Página {page} de {lastPage}</span>
      <Button variant="secondary" disabled={page >= lastPage} onClick={() => onPage(page + 1)}>Próxima</Button>
    </div>
  );
}
