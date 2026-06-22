import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Ban, RefreshCw } from 'lucide-react';
import { adminApi } from '../api/adminApi';
import { DataListFilterDialog } from '../shared/components/DataListFilterDialog';
import { DataListToolbar } from '../shared/components/DataListToolbar';
import { DataTable } from '../shared/components/DataTable';
import { PageHeader } from '../shared/components/PageHeader';
import { Pagination } from '../shared/components/Pagination';
import { StatusBadge } from '../shared/components/StatusBadge';
import { formatOperationalDateTime } from '../shared/formatters/dateTime';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import type { AdminListFilters } from '../types/admin';

const DEFAULT_FILTERS: AdminListFilters = { page: 1, per_page: 25, status: 'active' };

export function SecuritySessionsPage() {
  const queryClient = useQueryClient();
  const [filters, setFilters] = useState<AdminListFilters>(DEFAULT_FILTERS);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const query = useQuery({ queryKey: ['admin-security-sessions', filters], queryFn: () => adminApi.securitySessions(filters) });
  const revokeMutation = useMutation({
    mutationFn: adminApi.revokeSecuritySession,
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['admin-security-sessions'] }),
  });
  const items = query.data?.items ?? [];
  const activeFiltersCount = [filters.status].filter(Boolean).length;

  return (
    <>
      <PageHeader title="Sessoes administrativas" description="Sessoes persistidas do painel com revogacao operacional." />
      <div className="space-y-4">
        <DataListToolbar
          search={filters.search ?? ''}
          searchPlaceholder="Buscar por usuário, status, IP, datas ou sessão..."
          activeFiltersCount={activeFiltersCount}
          onSearchChange={(search) => updateFilters({ search: search || undefined })}
          onClearSearch={() => updateFilters({ search: undefined })}
          onOpenFilters={() => setFiltersOpen(true)}
          actions={(
            <Button type="button" variant="secondary" className="h-9 px-3" disabled={query.isFetching} onClick={() => void query.refetch()}>
              <RefreshCw className={query.isFetching ? 'h-4 w-4 animate-spin' : 'h-4 w-4'} />
              {query.isFetching ? 'Atualizando...' : 'Atualizar'}
            </Button>
          )}
        />
        {query.isLoading ? <LoadingState label="Carregando sessoes..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {revokeMutation.isError ? <ErrorState message={revokeMutation.error.message} /> : null}
        <DataTable
          items={items}
          emptyMessage="Nenhuma sessao administrativa encontrada."
          columns={[
            { key: 'user', header: 'Usuario', sortValue: (item) => String(item.user_email ?? ''), render: (item) => <div><p className="font-medium text-ink">{item.user_email ?? '-'}</p><p className="text-xs text-slate-500">{item.auth_mode === 'entra_calendar_account' ? 'Conta Outlook' : 'Bootstrap local'} · {item.id}</p></div> },
            { key: 'status', header: 'Status', sortValue: (item) => item.revoked_at ? 'revoked' : item.expires_at && new Date(item.expires_at).getTime() < Date.now() ? 'expired' : 'active', render: (item) => <StatusBadge value={item.revoked_at ? 'revoked' : item.expires_at && new Date(item.expires_at).getTime() < Date.now() ? 'expired' : 'active'} /> },
            { key: 'current', header: 'Atual', sortValue: (item) => item.is_current ? 1 : 0, render: (item) => item.is_current ? <StatusBadge value="active" /> : '-' },
            { key: 'issued', header: 'Emitida', sortValue: (item) => String(item.issued_at ?? ''), render: (item) => formatOperationalDateTime(item.issued_at) },
            { key: 'expires', header: 'Expira', sortValue: (item) => String(item.expires_at ?? ''), render: (item) => formatOperationalDateTime(item.expires_at) },
            { key: 'ip', header: 'IP', sortValue: (item) => String(item.ip_address ?? ''), render: (item) => item.ip_address ?? '-' },
            {
              key: 'actions',
              header: 'Acoes',
              sortable: false,
              render: (item) => (
                <Button type="button" variant="danger" className="h-8 px-2" disabled={Boolean(item.revoked_at)} onClick={() => revokeMutation.mutate(item.id)}>
                  <Ban className="h-4 w-4" aria-hidden="true" />
                  Revogar
                </Button>
              ),
            },
          ]}
        />
        {query.data ? (
          <Pagination
            page={query.data.pagination?.page ?? 1}
            lastPage={query.data.pagination?.last_page ?? 1}
            perPage={query.data.pagination?.per_page ?? filters.per_page}
            total={query.data.pagination?.total}
            onPage={(page) => setFilters((current) => ({ ...current, page }))}
            onPerPage={(per_page) => setFilters((current) => ({ ...current, per_page, page: 1 }))}
          />
        ) : null}
      </div>
      {filtersOpen ? (
        <DataListFilterDialog title="Filtros de sessões" onClose={() => setFiltersOpen(false)} onClear={() => setFilters(DEFAULT_FILTERS)}>
          <label className="block">
            <span className="mb-1 block text-xs font-medium text-slate-600">Status</span>
            <select className="admin-input" value={filters.status ?? ''} onChange={(event) => updateFilters({ status: event.target.value || undefined })}>
              <option value="">Todos</option>
              <option value="active">Ativas</option>
              <option value="current">Sessão atual</option>
              <option value="revoked">Revogadas</option>
              <option value="expired">Expiradas</option>
            </select>
          </label>
        </DataListFilterDialog>
      ) : null}
    </>
  );

  function updateFilters(patch: Partial<AdminListFilters>) {
    setFilters((current) => ({ ...current, ...patch, page: 1 }));
  }
}
