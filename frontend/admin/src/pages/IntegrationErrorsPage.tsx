import { useMemo, useState } from 'react';
import { RefreshCw } from 'lucide-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { IntegrationErrorDetails } from '../features/integration-errors/IntegrationErrorDetails';
import { IntegrationErrorsFilters } from '../features/integration-errors/IntegrationErrorsFilters';
import { IntegrationErrorsSummary } from '../features/integration-errors/IntegrationErrorsSummary';
import { IntegrationErrorsTable } from '../features/integration-errors/IntegrationErrorsTable';
import { formatDate, formatEntityType, formatOperation, formatProvider, formatSource, resolutionStatus, text } from '../features/integration-errors/integrationErrorFormatters';
import { activeFilterCount, updateSeenItems } from '../features/integration-errors/integrationErrorsState';
import type { IntegrationErrorRecord } from '../features/integration-errors/integrationErrorTypes';
import { DataListToolbar } from '../shared/components/DataListToolbar';
import { ExportButtons } from '../shared/components/ExportButtons';
import { PageHeader } from '../shared/components/PageHeader';
import { Pagination } from '../shared/components/Pagination';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { sourceSystemSelectOptions, useSourceSystemOptions } from '../shared/hooks/useSourceSystemOptions';
import type { AdminListFilters } from '../types/admin';

const DEFAULT_FILTERS: AdminListFilters = { page: 1, per_page: 25, status: 'open' };

export function IntegrationErrorsPage() {
  const queryClient = useQueryClient();
  const [filters, setFilters] = useState<AdminListFilters>(DEFAULT_FILTERS);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [selectedError, setSelectedError] = useState<IntegrationErrorRecord | null>(null);
  const query = useQuery({
    queryKey: ['admin-integration-errors', filters],
    queryFn: () => adminApi.integrationErrors(filters),
    staleTime: 15000,
  });
  const items = useMemo(() => query.data?.items ?? [], [query.data?.items]);
  const availableSourceOptions = useSourceSystemOptions();
  const sourceOptions = sourceSystemSelectOptions(availableSourceOptions, filters.source_system);
  const total = query.data?.pagination?.total ?? items.length;
  const activeFiltersCount = activeFilterCount(filters, ['search', 'page', 'per_page']);
  const resolveError = useMutation({
    mutationFn: adminApi.resolveIntegrationError,
    onSuccess: async (result) => {
      updateSeenItems(queryClient, filters, [result.id], result.resolved_at);
      await queryClient.invalidateQueries({ queryKey: ['admin-integration-errors'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-audit-logs'] });
    },
  });
  const resolvePage = useMutation({
    mutationFn: async (errorIds: string[]) => {
      await Promise.all(errorIds.map((id) => adminApi.resolveIntegrationError(id)));
      return errorIds;
    },
    onSuccess: async (errorIds) => {
      updateSeenItems(queryClient, filters, errorIds, new Date().toISOString());
      await queryClient.invalidateQueries({ queryKey: ['admin-integration-errors'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-audit-logs'] });
    },
  });
  const unresolvedIds = items
    .filter((item) => !item.resolved_at)
    .map((item) => text(item.id))
    .filter(Boolean);

  function updateFilters(patch: Partial<AdminListFilters>) {
    setFilters((current) => ({ ...current, ...patch, page: 1 }));
  }

  return (
    <>
      <PageHeader title="Erros de integração" description="Diagnóstico operacional de falhas sanitizadas, resolução e possibilidade de nova tentativa." />

      <div className="space-y-4">
        <DataListToolbar
          search={filters.search ?? ''}
          activeFiltersCount={activeFiltersCount}
          onSearchChange={(search) => updateFilters({ search: search || undefined })}
          onClearSearch={() => updateFilters({ search: undefined })}
          onOpenFilters={() => setFiltersOpen(true)}
          actions={(
            <>
              <ExportButtons
                items={items}
                fileName="erros-integracao"
                columns={[
                  { key: 'occurred_at', header: 'Ocorrido em', value: (item) => formatDate(item.occurred_at) },
                  { key: 'status', header: 'Situação', value: (item) => resolutionStatus(item) },
                  { key: 'code', header: 'Código', value: (item) => text(item.error_code) },
                  { key: 'message', header: 'Mensagem', value: (item) => text(item.error_message) },
                  { key: 'operation', header: 'Operação', value: (item) => formatOperation(item.operation_type) },
                  { key: 'entity', header: 'Entidade', value: (item) => `${formatEntityType(item.entity_type)}: ${text(item.entity_id)}` },
                  { key: 'origin', header: 'Origem', value: (item) => formatSource(item.source_system) },
                  { key: 'provider', header: 'Provider', value: (item) => formatProvider(item.provider) },
                  { key: 'retryable', header: 'Permite nova tentativa', value: (item) => item.retryable === true ? 'Sim' : 'Não' },
                ]}
              />
              <Button type="button" variant="secondary" disabled={query.isFetching} onClick={() => void query.refetch()}>
                <RefreshCw className={query.isFetching ? 'h-4 w-4 animate-spin' : 'h-4 w-4'} />
                {query.isFetching ? 'Atualizando...' : 'Atualizar'}
              </Button>
              <Button
                type="button"
                variant="secondary"
                disabled={unresolvedIds.length === 0 || resolvePage.isPending}
                onClick={() => {
                  if (window.confirm(`Marcar ${unresolvedIds.length} erro(s) desta página como visto(s)?`)) {
                    resolvePage.mutate(unresolvedIds);
                  }
                }}
              >
                {resolvePage.isPending ? 'Marcando...' : 'Marcar página vista'}
              </Button>
            </>
          )}
        />

        <IntegrationErrorsSummary total={total} items={items} />

        {filtersOpen ? (
          <IntegrationErrorsFilters
            filters={filters}
            sourceOptions={sourceOptions}
            onChange={updateFilters}
            onReset={setFilters}
            onClose={() => setFiltersOpen(false)}
          />
        ) : null}

        {query.isLoading ? <LoadingState label="Carregando erros de integração..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {resolveError.isError ? <ErrorState message={resolveError.error.message} /> : null}
        {resolvePage.isError ? <ErrorState message={resolvePage.error.message} /> : null}
        {resolveError.isSuccess || resolvePage.isSuccess ? <div className="rounded-md border border-teal-200 bg-teal-50 px-3 py-2 text-sm text-teal-700">Registro marcado como visto.</div> : null}

        {query.data ? (
          <>
            <IntegrationErrorsTable
              items={items}
              resolving={resolveError.isPending || resolvePage.isPending}
              onOpenDetails={setSelectedError}
              onResolve={(id) => resolveError.mutate(id)}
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

      {selectedError ? <IntegrationErrorDetails error={selectedError} onClose={() => setSelectedError(null)} /> : null}
    </>
  );
}
