import { useMemo, useState } from 'react';
import { RefreshCw } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { SyncErrorsDialog } from '../features/sync-status/SyncErrorsDialog';
import { SyncStatusAccountsTable } from '../features/sync-status/SyncStatusAccountsTable';
import { SyncStatusFilters } from '../features/sync-status/SyncStatusFilters';
import { SyncStatusSummary } from '../features/sync-status/SyncStatusSummary';
import {
  accountStatuses,
  activeSyncFilterCount,
  checkpointStatus,
  errorSummary,
  filterOptions,
  formatSource,
  formatSyncDate,
  hasVisibleSyncError,
  lastSuccessfulSync,
  latestJob,
  numberValue,
  organizationName,
  reprocessableJobs,
  summaryRecord,
  syncAccountQueryFilters,
  text,
} from '../features/sync-status/syncStatusFormatters';
import { initialSyncFilters, type SyncFilters } from '../features/sync-status/syncStatusTypes';
import { DataListToolbar } from '../shared/components/DataListToolbar';
import { ExportButtons } from '../shared/components/ExportButtons';
import { PageHeader } from '../shared/components/PageHeader';
import { Pagination } from '../shared/components/Pagination';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';

export function SyncStatusPage() {
  const [filters, setFilters] = useState<SyncFilters>(initialSyncFilters);
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(25);
  const [errorsOpen, setErrorsOpen] = useState(false);
  const [filtersOpen, setFiltersOpen] = useState(false);

  const statusQuery = useQuery({
    queryKey: ['admin-sync-status'],
    queryFn: adminApi.syncStatus,
    staleTime: 30000,
    refetchInterval: 30000,
    refetchIntervalInBackground: false,
  });
  const accountQueryFilters = useMemo(() => syncAccountQueryFilters(filters, page, perPage), [filters, page, perPage]);
  const accountsQuery = useQuery({
    queryKey: ['admin-sync-status-accounts', accountQueryFilters],
    queryFn: () => adminApi.syncStatusAccounts(accountQueryFilters),
    staleTime: 30000,
    refetchInterval: 30000,
    refetchIntervalInBackground: false,
  });

  const accounts = useMemo(() => accountStatuses(accountsQuery.data), [accountsQuery.data]);
  const failedJobs = useMemo(() => reprocessableJobs(accountsQuery.data), [accountsQuery.data]);
  const accountsWithError = useMemo(() => accounts.filter(hasVisibleSyncError), [accounts]);
  const summary = summaryRecord(accountsQuery.data);
  const pagination = accountsQuery.data?.pagination;
  const lastPage = pagination?.last_page ?? 1;
  const providerOptions = useMemo(() => filterOptions(accountsQuery.data, 'providers', formatSource), [accountsQuery.data]);
  const checkpointOptions = useMemo(() => filterOptions(accountsQuery.data, 'checkpoints'), [accountsQuery.data]);
  const teamOptions = useMemo(() => filterOptions(accountsQuery.data, 'teams'), [accountsQuery.data]);
  const sectorOptions = useMemo(() => filterOptions(accountsQuery.data, 'sectors'), [accountsQuery.data]);
  const totalAccounts = numberValue(summary.total ?? pagination?.total);
  const healthyAccounts = numberValue(summary.healthy);
  const pendingAccounts = numberValue(summary.pending ?? statusQuery.data?.pending_jobs);
  const failedAccounts = numberValue(summary.failed ?? statusQuery.data?.failed_jobs);
  const activeFiltersCount = activeSyncFilterCount(filters, ['search']);
  const isLoading = statusQuery.isLoading || accountsQuery.isLoading;
  const isFetching = statusQuery.isFetching || accountsQuery.isFetching;
  const error = statusQuery.error ?? accountsQuery.error;

  return (
    <>
      <PageHeader
        title="Status de sincronização"
        description="Acompanhamento local das contas Outlook, checkpoints e trabalhos de sincronização sem consultar o Microsoft Graph em tempo real."
      />

      {isLoading ? <LoadingState label="Carregando status de sincronização..." /> : null}
      {error ? <ErrorState message={error.message} /> : null}

      {accountsQuery.data ? (
        <div className="space-y-4">
          <DataListToolbar
            search={filters.search}
            activeFiltersCount={activeFiltersCount}
            onSearchChange={(search) => {
              setFilters((current) => ({ ...current, search }));
              setPage(1);
            }}
            onClearSearch={() => {
              setFilters((current) => ({ ...current, search: '' }));
              setPage(1);
            }}
            onOpenFilters={() => setFiltersOpen(true)}
            actions={(
              <>
                <ExportButtons
                  items={accounts}
                  fileName="status-sincronizacao"
                  columns={[
                    { key: 'owner', header: 'Conta Outlook', value: (item) => text(item.owner_email) },
                    { key: 'provider', header: 'Provider', value: (item) => text(item.provider) },
                    { key: 'team', header: 'Equipe', value: (item) => organizationName(item, 'team') },
                    { key: 'sector', header: 'Setor', value: (item) => organizationName(item, 'sector') },
                    { key: 'last_sync', header: 'Último sync', value: (item) => formatSyncDate(lastSuccessfulSync(item)) },
                    { key: 'checkpoint', header: 'Checkpoint', value: (item) => checkpointStatus(item) },
                    { key: 'last_job', header: 'Último trabalho', value: (item) => text(latestJob(item)?.status ?? item.last_job_status) },
                    { key: 'error', header: 'Erro', value: (item) => errorSummary(item) },
                  ]}
                />
                <Button type="button" variant="secondary" disabled={isFetching} onClick={() => {
                  void statusQuery.refetch();
                  void accountsQuery.refetch();
                }}>
                  <RefreshCw className={isFetching ? 'h-4 w-4 animate-spin' : 'h-4 w-4'} />
                  {isFetching ? 'Atualizando...' : 'Atualizar'}
                </Button>
              </>
            )}
          />

          <SyncStatusSummary
            accountsOnPage={accounts.length}
            failedAccounts={failedAccounts}
            healthyAccounts={healthyAccounts}
            pendingAccounts={pendingAccounts}
            totalAccounts={totalAccounts}
            onOpenErrors={() => setErrorsOpen(true)}
          />

          {filtersOpen ? (
            <SyncStatusFilters
              filters={filters}
              providerOptions={providerOptions}
              checkpointOptions={checkpointOptions}
              teamOptions={teamOptions}
              sectorOptions={sectorOptions}
              onChange={setFilters}
              onResetPage={() => setPage(1)}
              onClose={() => setFiltersOpen(false)}
            />
          ) : null}

          <SyncStatusAccountsTable accounts={accounts} onOpenErrors={() => setErrorsOpen(true)} />
          <Pagination
            page={Math.min(page, lastPage)}
            lastPage={lastPage}
            perPage={perPage}
            total={pagination?.total ?? accounts.length}
            onPage={setPage}
            onPerPage={(nextPerPage) => {
              setPerPage(nextPerPage);
              setPage(1);
            }}
          />

          {errorsOpen ? (
            <SyncErrorsDialog
              accounts={accountsWithError}
              jobs={failedJobs}
              onClose={() => setErrorsOpen(false)}
            />
          ) : null}
        </div>
      ) : null}
    </>
  );
}
