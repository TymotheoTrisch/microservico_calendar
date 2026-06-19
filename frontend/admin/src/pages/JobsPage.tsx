import { useMemo, useState } from 'react';
import { RefreshCw } from 'lucide-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { JobsFilters } from '../features/jobs/JobsFilters';
import { JobsSummary } from '../features/jobs/JobsSummary';
import { JobsTable } from '../features/jobs/JobsTable';
import { accountLabel, calendarAccountOptions, formatDate, formatJobType, formatSource, numberValue, text } from '../features/jobs/jobFormatters';
import { activeFilterCount } from '../features/jobs/jobsState';
import { DataListToolbar } from '../shared/components/DataListToolbar';
import { ExportButtons } from '../shared/components/ExportButtons';
import { PageHeader } from '../shared/components/PageHeader';
import { Pagination } from '../shared/components/Pagination';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { sourceSystemSelectOptions, useSourceSystemOptions } from '../shared/hooks/useSourceSystemOptions';
import type { AdminListFilters } from '../types/admin';

const DEFAULT_FILTERS: AdminListFilters = { page: 1, per_page: 25 };

export function JobsPage() {
  const [filters, setFilters] = useState<AdminListFilters>(DEFAULT_FILTERS);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const queryClient = useQueryClient();
  const query = useQuery({
    queryKey: ['admin-jobs', filters],
    queryFn: () => adminApi.jobs(filters),
    staleTime: 15000,
    refetchInterval: 30000,
    refetchIntervalInBackground: false,
  });
  const accountsQuery = useQuery({
    queryKey: ['admin-jobs-account-options'],
    queryFn: () => adminApi.calendarAccounts({ page: 1, per_page: 100 }),
    staleTime: 5 * 60 * 1000,
  });
  const reprocess = useMutation({
    mutationFn: adminApi.reprocessJob,
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-sync-status'] });
    },
  });
  const acknowledge = useMutation({
    mutationFn: adminApi.acknowledgeJob,
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-sync-status'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-dashboard'] });
    },
  });
  const items = useMemo(() => query.data?.items ?? [], [query.data?.items]);
  const accountOptions = useMemo(() => calendarAccountOptions(accountsQuery.data?.items ?? []), [accountsQuery.data?.items]);
  const availableSourceOptions = useSourceSystemOptions();
  const sourceOptions = sourceSystemSelectOptions(availableSourceOptions, filters.source_system);
  const summary = query.data?.summary ?? {};
  const total = query.data?.pagination?.total ?? items.length;
  const activeFiltersCount = activeFilterCount(filters, ['search', 'page', 'per_page']);

  function updateFilter(key: keyof AdminListFilters, value: string) {
    setFilters((current) => ({ ...current, [key]: value, page: 1 }));
  }

  function updateStatusFilter(value: string) {
    setFilters((current) => {
      const next: AdminListFilters = { ...current, status: value, page: 1 };
      if (value !== 'failed') {
        next.acknowledgement_status = undefined;
      }
      return next;
    });
  }

  return (
    <>
      <PageHeader title="Jobs" description="Monitor operacional de trabalhos de sincronização, publicação Graph e reprocessamento controlado." />
      <div className="space-y-4">
        <DataListToolbar
          search={filters.search ?? ''}
          activeFiltersCount={activeFiltersCount}
          onSearchChange={(search) => setFilters((current) => ({ ...current, search: search || undefined, page: 1 }))}
          onClearSearch={() => setFilters((current) => ({ ...current, search: undefined, page: 1 }))}
          onOpenFilters={() => setFiltersOpen(true)}
          actions={(
            <>
              <ExportButtons
                items={items}
                fileName="jobs"
                columns={[
                  { key: 'id', header: 'Trabalho', value: (item) => text(item.id) },
                  { key: 'type', header: 'Tipo', value: (item) => formatJobType(item.job_type) },
                  { key: 'status', header: 'Status', value: (item) => text(item.status) },
                  { key: 'source', header: 'Origem', value: (item) => formatSource(item.source_system) },
                  { key: 'provider', header: 'Provider', value: (item) => formatSource(item.provider) },
                  { key: 'account', header: 'Conta Outlook', value: (item) => accountLabel(item.calendar_account_id, accountOptions) },
                  { key: 'processed', header: 'Processados', value: (item) => numberValue(item.processed_count) },
                  { key: 'failed', header: 'Falhas', value: (item) => numberValue(item.failed_count) },
                  { key: 'error', header: 'Erro', value: (item) => text(item.error_code) },
                  { key: 'updated', header: 'Atualizado', value: (item) => formatDate(item.updated_at) },
                ]}
              />
              <Button type="button" variant="secondary" disabled={query.isFetching} onClick={() => void query.refetch()}>
                <RefreshCw className={query.isFetching ? 'h-4 w-4 animate-spin' : 'h-4 w-4'} />
                {query.isFetching ? 'Atualizando...' : 'Atualizar'}
              </Button>
            </>
          )}
        />

        <JobsSummary items={items} reprocessPending={reprocess.isPending} summary={summary} total={total} />

        {query.isLoading ? <LoadingState label="Carregando jobs..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {reprocess.isError ? <ErrorState message={reprocess.error.message} /> : null}
        {acknowledge.isError ? <ErrorState message={acknowledge.error.message} /> : null}
        {reprocess.isSuccess ? <div className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">Reprocessamento solicitado.</div> : null}
        {acknowledge.isSuccess ? <div className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">Job marcado como visto.</div> : null}

        {query.data ? (
          <>
            <JobsTable
              acknowledgePending={acknowledge.isPending}
              acknowledgedJobId={acknowledge.variables}
              accountOptions={accountOptions}
              items={items}
              onAcknowledge={(jobId) => acknowledge.mutate(jobId)}
              onReprocess={(jobId) => reprocess.mutate(jobId)}
              reprocessPending={reprocess.isPending}
            />
            <Pagination
              page={query.data.pagination?.page ?? 1}
              lastPage={query.data.pagination?.last_page ?? 1}
              perPage={query.data.pagination?.per_page ?? filters.per_page}
              total={query.data.pagination?.total}
              onPage={(page) => setFilters((current) => ({ ...current, page }))}
              onPerPage={(per_page) => setFilters((current) => ({ ...current, per_page, page: 1 }))}
            />
          </>
        ) : null}
      </div>
      {filtersOpen ? (
        <JobsFilters
          accountOptions={accountOptions}
          filters={filters}
          sourceOptions={sourceOptions}
          onChange={updateFilter}
          onClose={() => setFiltersOpen(false)}
          onReset={() => setFilters(DEFAULT_FILTERS)}
          onStatusChange={updateStatusFilter}
        />
      ) : null}
    </>
  );
}
