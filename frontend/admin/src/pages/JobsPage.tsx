import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { FilterBar } from '../shared/components/FilterBar';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { formatOperationalDateTime } from '../shared/formatters/dateTime';
import type { AdminListFilters } from '../types/admin';

export function JobsPage() {
  const [filters, setFilters] = useState<AdminListFilters>({ page: 1, per_page: 25 });
  const queryClient = useQueryClient();
  const query = useQuery({ queryKey: ['admin-jobs', filters], queryFn: () => adminApi.jobs(filters) });
  const reprocess = useMutation({
    mutationFn: adminApi.reprocessJob,
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-sync-status'] });
    },
  });
  const items = useMemo(() => query.data?.items ?? [], [query.data?.items]);

  return (
    <>
      <PageHeader title="Jobs" description="Monitor operacional de sincronização, publicação Graph e reprocessamento controlado." />
      <div className="space-y-4">
        <FilterBar search={filters.search} onSearchChange={(search) => setFilters((current) => ({ ...current, search, page: 1 }))} onClear={() => setFilters({ page: 1, per_page: 25 })}>
          <select className="h-10 rounded-md border border-border px-3 text-sm" value={filters.status ?? ''} onChange={(event) => setFilters((current) => ({ ...current, status: event.target.value, page: 1 }))}>
            <option value="">Todos os status</option>
            <option value="pending">Pendente</option>
            <option value="queued">Na fila</option>
            <option value="processing">Processando</option>
            <option value="running">Em execução</option>
            <option value="completed">Concluído</option>
            <option value="failed">Falhou</option>
          </select>
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="job_type" value={filters.job_type ?? ''} onChange={(event) => setFilters((current) => ({ ...current, job_type: event.target.value, page: 1 }))} />
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="calendar_account_id" value={filters.calendar_account_id ?? ''} onChange={(event) => setFilters((current) => ({ ...current, calendar_account_id: event.target.value, page: 1 }))} />
        </FilterBar>
        {query.isLoading ? <LoadingState label="Carregando jobs..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {reprocess.isError ? <ErrorState message={reprocess.error.message} /> : null}
        {reprocess.isSuccess ? <div className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">Reprocessamento solicitado.</div> : null}
        {query.data ? (
          <>
            <DataTable
              items={items}
              emptyMessage="Nenhum job encontrado."
              columns={[
                {
                  key: 'id',
                  header: 'Job',
                  render: (item) =>
                    item.id ? (
                      <Link className="font-mono text-xs font-semibold text-accent hover:underline" to={`/admin/jobs/${String(item.id)}`}>
                        {String(item.id)}
                      </Link>
                    ) : (
                      '-'
                    ),
                },
                { key: 'type', header: 'Tipo', render: (item) => String(item.job_type ?? '-') },
                { key: 'status', header: 'Status', render: (item) => <StatusBadge value={item.status} /> },
                { key: 'account', header: 'Conta', render: (item) => <span className="font-mono text-xs">{String(item.calendar_account_id ?? '-')}</span> },
                { key: 'error', header: 'Erro', render: (item) => String(item.error_code ?? '-') },
                { key: 'updated', header: 'Atualizado', render: (item) => formatOperationalDateTime(item.updated_at) },
                {
                  key: 'actions',
                  header: 'Ações',
                  render: (item) =>
                    item.status === 'failed' && item.id ? (
                      <Button
                        className="h-8 px-2"
                        type="button"
                        onClick={() => {
                          if (window.confirm('Confirmar reprocessamento deste job falho?')) {
                            reprocess.mutate(String(item.id));
                          }
                        }}
                        disabled={reprocess.isPending}
                      >
                        Reprocessar
                      </Button>
                    ) : (
                      '-'
                    ),
                },
              ]}
            />
            {items[0] ? <JsonPreview title="Ver payload técnico do job mais recente" data={items[0]} /> : null}
          </>
        ) : null}
      </div>
    </>
  );
}
