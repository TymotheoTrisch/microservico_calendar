import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { ReconciliationAlerts } from '../features/reconciliation/ReconciliationAlerts';
import { ReconciliationFilters } from '../features/reconciliation/ReconciliationFilters';
import { ReconciliationSummary } from '../features/reconciliation/ReconciliationSummary';
import { ReconciliationTable } from '../features/reconciliation/ReconciliationTable';
import {
  activeReconciliationFilterCount,
  updateReconciliationFilters,
} from '../features/reconciliation/reconciliationFormatters';
import { defaultReconciliationFilters, knownFindingCodes } from '../features/reconciliation/reconciliationOptions';
import { DataListToolbar } from '../shared/components/DataListToolbar';
import { ErrorState, LoadingState } from '../shared/components/States';
import { PageHeader } from '../shared/components/PageHeader';
import { Pagination } from '../shared/components/Pagination';
import { sourceSystemSelectOptions, useSourceSystemOptions } from '../shared/hooks/useSourceSystemOptions';
import type { AdminListFilters } from '../types/admin';

export function ReconciliationPage() {
  const [filters, setFilters] = useState<AdminListFilters>(defaultReconciliationFilters);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const queryClient = useQueryClient();
  const query = useQuery({
    queryKey: ['admin-reconciliation-findings', filters],
    queryFn: () => adminApi.reconciliationFindings(filters),
  });
  const summary = useQuery({
    queryKey: ['admin-reconciliation-summary'],
    queryFn: adminApi.reconciliationSummary,
  });
  const alerts = useQuery({
    queryKey: ['admin-reconciliation-alerts'],
    queryFn: () => adminApi.reconciliationAlerts({ status: 'open', per_page: 10 }),
  });
  const action = useMutation<unknown, Error, { id: string; type: 'run' | 'ignore' }>({
    mutationFn: (input) =>
      input.type === 'run' ? adminApi.runReconciliationAction(input.id) : adminApi.ignoreReconciliationFinding(input.id, 'Ignorado pelo painel administrativo.'),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-findings'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-summary'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-alerts'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-event-telemetry'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
    },
  });
  const acknowledgeAlert = useMutation<unknown, Error, string>({
    mutationFn: (id) => adminApi.acknowledgeReconciliationAlert(id),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-alerts'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-summary'] });
    },
  });

  const items = useMemo(() => query.data?.items ?? [], [query.data?.items]);
  const findingCodes = useMemo(
    () => Array.from(new Set([...knownFindingCodes, ...(summary.data?.top_finding_codes.map((item) => item.finding_code) ?? [])])).sort(),
    [summary.data?.top_finding_codes],
  );
  const availableSourceOptions = useSourceSystemOptions();
  const sourceOptions = sourceSystemSelectOptions(availableSourceOptions, filters.source_system);
  const activeFiltersCount = activeReconciliationFilterCount(filters, ['search', 'page', 'per_page']);

  return (
    <>
      <PageHeader
        title="Reconciliação"
        description="Achados operacionais locais para eventos Calendar Global, ações seguras e revisão manual controlada."
      />

      <div className="space-y-4">
        {summary.data ? <ReconciliationSummary summary={summary.data} /> : null}
        {alerts.data && alerts.data.length > 0 ? (
          <ReconciliationAlerts alerts={alerts.data} pending={acknowledgeAlert.isPending} onAcknowledge={(id) => acknowledgeAlert.mutate(id)} />
        ) : null}

        <DataListToolbar
          search={filters.search ?? ''}
          activeFiltersCount={activeFiltersCount}
          onSearchChange={(search) => updateReconciliationFilters(setFilters, { search: search || undefined })}
          onClearSearch={() => updateReconciliationFilters(setFilters, { search: undefined })}
          onOpenFilters={() => setFiltersOpen(true)}
        />
        {filtersOpen ? (
          <ReconciliationFilters
            filters={filters}
            findingCodes={findingCodes}
            sourceOptions={sourceOptions}
            onChange={setFilters}
            onClose={() => setFiltersOpen(false)}
          />
        ) : null}

        {query.isLoading ? <LoadingState label="Carregando avisos de reconciliação..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {action.isError ? <ErrorState message={action.error.message} /> : null}
        {action.isSuccess ? <div className="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700">Ação registrada.</div> : null}

        {query.data ? (
          <>
            <ReconciliationTable
              items={items}
              pending={action.isPending}
              onAction={(id, type) => action.mutate({ id, type })}
            />
            <Pagination
              page={query.data.pagination.page}
              lastPage={query.data.pagination.last_page}
              perPage={query.data.pagination.per_page}
              total={query.data.pagination.total}
              onPage={(page) => setFilters((current) => ({ ...current, page }))}
              onPerPage={(per_page) => setFilters((current) => ({ ...current, per_page, page: 1 }))}
            />
          </>
        ) : null}
      </div>
    </>
  );
}
