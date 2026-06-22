import { useMemo, useState, type ReactNode } from 'react';
import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { DataListFilterDialog } from '../shared/components/DataListFilterDialog';
import { DataListToolbar } from '../shared/components/DataListToolbar';
import { DataTable } from '../shared/components/DataTable';
import { PageHeader } from '../shared/components/PageHeader';
import { ErrorState, LoadingState } from '../shared/components/States';
import { organizationSelectOptions, type OrganizationSelectOption } from '../shared/utils/organizationOptions';
import type { AdminListFilters } from '../types/admin';

export function OrganizationPage() {
  const [filters, setFilters] = useState<AdminListFilters>({ page: 1, per_page: 100 });
  const [filtersOpen, setFiltersOpen] = useState(false);
  const query = useQuery({
    queryKey: ['admin-organization', filters],
    queryFn: () => adminApi.organization(filters),
    staleTime: 30000,
  });
  const optionsQuery = useQuery({
    queryKey: ['admin-organization-filter-options'],
    queryFn: () => adminApi.organization({ per_page: 100 }),
    staleTime: 5 * 60 * 1000,
  });
  const teams = Array.isArray(query.data?.teams) ? query.data.teams : [];
  const sectors = Array.isArray(query.data?.sectors) ? query.data.sectors : [];
  const teamOptions = useMemo(() => organizationSelectOptions(optionsQuery.data?.teams, 'team_code', 'team_name'), [optionsQuery.data?.teams]);
  const sectorOptions = useMemo(() => organizationSelectOptions(optionsQuery.data?.sectors, 'sector_code', 'sector_name'), [optionsQuery.data?.sectors]);
  const activeFiltersCount = activeFilterCount(filters, ['search', 'page', 'per_page']);

  return (
    <>
      <PageHeader title="Organização" description="Equipes e setores resolvidos localmente a partir dos snapshots das contas." />
      <div className="space-y-4">
        <DataListToolbar
          search={filters.search ?? ''}
          activeFiltersCount={activeFiltersCount}
          onSearchChange={(search) => setFilters((current) => ({ ...current, search: search || undefined, page: 1 }))}
          onClearSearch={() => setFilters((current) => ({ ...current, search: undefined, page: 1 }))}
          onOpenFilters={() => setFiltersOpen(true)}
        />
        {query.isLoading ? <LoadingState label="Carregando organização..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {query.data ? (
          <div className="grid gap-4 xl:grid-cols-2">
            <DataTable
              items={teams as Record<string, unknown>[]}
              emptyMessage="Nenhuma equipe resolvida."
              columns={[
                { key: 'name', header: 'Equipe', sortValue: (item) => String(item.team_name ?? item.team_code ?? ''), render: (item) => String(item.team_name ?? item.team_code ?? '-') },
                { key: 'count', header: 'Contas', sortValue: (item) => typeof item.accounts_count === 'number' ? item.accounts_count : 0, render: (item) => String(item.accounts_count ?? 0) },
              ]}
            />
            <DataTable
              items={sectors as Record<string, unknown>[]}
              emptyMessage="Nenhum setor resolvido."
              columns={[
                { key: 'name', header: 'Setor', sortValue: (item) => String(item.sector_name ?? item.sector_code ?? ''), render: (item) => String(item.sector_name ?? item.sector_code ?? '-') },
                { key: 'count', header: 'Contas', sortValue: (item) => typeof item.accounts_count === 'number' ? item.accounts_count : 0, render: (item) => String(item.accounts_count ?? 0) },
              ]}
            />
            <section className="rounded-md border border-border bg-surface p-4 xl:col-span-2">
              <p className="text-sm font-semibold text-ink">Resumo de resolução</p>
              <div className="mt-3 grid gap-3 sm:grid-cols-3">
                <Metric label="Resolvidas" value={resolutionValue(query.data, 'resolved')} />
                <Metric label="Pendentes" value={resolutionValue(query.data, 'pending')} />
                <Metric label="Conflitos" value={resolutionValue(query.data, 'conflict')} />
              </div>
            </section>
          </div>
        ) : null}
      </div>
      {filtersOpen ? (
        <DataListFilterDialog title="Filtros de organização" onClose={() => setFiltersOpen(false)} onClear={() => setFilters({ page: 1, per_page: 100 })}>
          <FilterField label="Resolução">
            <select className="admin-input" value={filters.organization_resolution_status ?? ''} onChange={(event) => setFilters((current) => ({ ...current, organization_resolution_status: event.target.value || undefined, page: 1 }))}>
              <option value="">Todas as resoluções</option>
              <option value="resolved">Resolvido</option>
              <option value="pending">Pendente</option>
              <option value="conflict">Conflito</option>
            </select>
          </FilterField>
          <FilterField label="Equipe">
            <select className="admin-input" value={filters.team_code ?? ''} onChange={(event) => setFilters((current) => ({ ...current, team_code: event.target.value || undefined, page: 1 }))}>
              <option value="">Todas</option>
              {selectedOrganizationFallback(filters.team_code, teamOptions, 'Equipe selecionada')}
              {teamOptions.map((team) => (
                <option key={team.code} value={team.code}>
                  {team.name}
                </option>
              ))}
            </select>
          </FilterField>
          <FilterField label="Setor">
            <select className="admin-input" value={filters.sector_code ?? ''} onChange={(event) => setFilters((current) => ({ ...current, sector_code: event.target.value || undefined, page: 1 }))}>
              <option value="">Todos</option>
              {selectedOrganizationFallback(filters.sector_code, sectorOptions, 'Setor selecionado')}
              {sectorOptions.map((sector) => (
                <option key={sector.code} value={sector.code}>
                  {sector.name}
                </option>
              ))}
            </select>
          </FilterField>
        </DataListFilterDialog>
      ) : null}
    </>
  );
}

function FilterField({ label, children }: { label: string; children: ReactNode }) {
  return (
    <label className="block">
      <span className="mb-1 block text-xs font-medium text-slate-600">{label}</span>
      {children}
    </label>
  );
}

function selectedOrganizationFallback(value: string | undefined, options: OrganizationSelectOption[], label: string): ReactNode {
  if (!value || options.some((option) => option.code === value)) {
    return null;
  }

  return <option value={value}>{label}</option>;
}

function activeFilterCount(filters: AdminListFilters, ignored: string[]): number {
  return Object.entries(filters).filter(([key, value]) => !ignored.includes(key) && value !== undefined && value !== null && value !== '').length;
}

function Metric({ label, value }: { label: string; value: number }) {
  return (
    <div className="rounded-md border border-border bg-muted px-3 py-2">
      <p className="text-xs text-slate-500">{label}</p>
      <p className="text-lg font-semibold text-ink">{value}</p>
    </div>
  );
}

function resolutionValue(data: Record<string, unknown>, key: string): number {
  const resolution = data.resolution;

  if (!resolution || typeof resolution !== 'object') return 0;

  const value = (resolution as Record<string, unknown>)[key];

  return typeof value === 'number' ? value : 0;
}
