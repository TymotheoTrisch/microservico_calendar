import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { AuditLogDetails } from '../features/audit-logs/AuditLogDetails';
import { AuditLogsFilters } from '../features/audit-logs/AuditLogsFilters';
import { AuditLogsTable } from '../features/audit-logs/AuditLogsTable';
import { formatDate, formatDuration, formatEntityType, formatOperation, formatStatus, text } from '../features/audit-logs/auditLogFormatters';
import { activeFilterCount } from '../features/audit-logs/auditLogsState';
import type { AuditRecord } from '../features/audit-logs/auditLogTypes';
import { DataListToolbar } from '../shared/components/DataListToolbar';
import { ExportButtons } from '../shared/components/ExportButtons';
import { PageHeader } from '../shared/components/PageHeader';
import { Pagination } from '../shared/components/Pagination';
import { ErrorState, LoadingState } from '../shared/components/States';
import { sourceSystemSelectOptions, useSourceSystemOptions } from '../shared/hooks/useSourceSystemOptions';
import type { AdminListFilters } from '../types/admin';

const DEFAULT_FILTERS: AdminListFilters = { page: 1, per_page: 25 };

export function AuditLogsPage() {
  const [filters, setFilters] = useState<AdminListFilters>(DEFAULT_FILTERS);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [selectedLog, setSelectedLog] = useState<AuditRecord | null>(null);
  const query = useQuery({
    queryKey: ['admin-audit-logs', filters],
    queryFn: () => adminApi.auditLogs(filters),
    staleTime: 15000,
  });
  const items = useMemo(() => query.data?.items ?? [], [query.data?.items]);
  const availableSourceOptions = useSourceSystemOptions();
  const sourceOptions = sourceSystemSelectOptions(availableSourceOptions, filters.source_system);
  const activeFilters = activeFilterCount(filters, ['search', 'page', 'per_page']);

  function updateFilter(patch: Partial<AdminListFilters>) {
    setFilters((current) => ({ ...current, ...patch, page: 1 }));
  }

  return (
    <>
      <PageHeader title="Auditoria" description="Rastreabilidade local por requisição, operação, entidade e resultado." />
      <div className="space-y-4">
        <DataListToolbar
          search={filters.search ?? ''}
          activeFiltersCount={activeFilters}
          onSearchChange={(search) => updateFilter({ search: search || undefined })}
          onClearSearch={() => updateFilter({ search: undefined })}
          onOpenFilters={() => setFiltersOpen(true)}
        />

        {query.isLoading ? <LoadingState label="Carregando auditoria..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}

        {query.data ? (
          <>
            <div className="flex justify-end">
              <ExportButtons
                items={items}
                fileName="auditoria"
                columns={[
                  { key: 'time', header: 'Data', value: (item) => formatDate(item.created_at) },
                  { key: 'operation', header: 'Operação', value: (item) => formatOperation(item.operation_type) },
                  { key: 'status', header: 'Status', value: (item) => formatStatus(item.status) },
                  { key: 'entity', header: 'Entidade', value: (item) => `${formatEntityType(item.entity_type)}: ${text(item.entity_id)}` },
                  { key: 'duration', header: 'Duração', value: (item) => formatDuration(item.duration_ms) },
                  { key: 'request', header: 'ID da requisição', value: (item) => text(item.request_id) },
                  { key: 'correlation', header: 'ID de correlação', value: (item) => text(item.correlation_id) },
                ]}
              />
            </div>
            <AuditLogsTable items={items} onOpenDetails={setSelectedLog} />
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
        <AuditLogsFilters
          filters={filters}
          sourceOptions={sourceOptions}
          onChange={updateFilter}
          onClose={() => setFiltersOpen(false)}
          onReset={() => setFilters(DEFAULT_FILTERS)}
        />
      ) : null}
      {selectedLog ? <AuditLogDetails log={selectedLog} onClose={() => setSelectedLog(null)} /> : null}
    </>
  );
}
