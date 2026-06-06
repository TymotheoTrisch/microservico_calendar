import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { DataTable } from '../shared/components/DataTable';
import { FilterBar } from '../shared/components/FilterBar';
import { PageHeader } from '../shared/components/PageHeader';
import { ErrorState, LoadingState } from '../shared/components/States';
import type { AdminListFilters } from '../types/admin';

export function OrganizationPage() {
  const [filters, setFilters] = useState<AdminListFilters>({ page: 1, per_page: 100 });
  const query = useQuery({ queryKey: ['admin-organization', filters], queryFn: () => adminApi.organization(filters) });
  const teams = Array.isArray(query.data?.teams) ? query.data.teams : [];
  const sectors = Array.isArray(query.data?.sectors) ? query.data.sectors : [];

  return (
    <>
      <PageHeader title="Organização" description="Equipes e setores resolvidos localmente a partir dos snapshots das contas." />
      <div className="space-y-4">
        <FilterBar search={filters.search} onSearchChange={(search) => setFilters((current) => ({ ...current, search, page: 1 }))} onClear={() => setFilters({ page: 1, per_page: 100 })}>
          <select className="h-10 rounded-md border border-border px-3 text-sm" value={filters.organization_resolution_status ?? ''} onChange={(event) => setFilters((current) => ({ ...current, organization_resolution_status: event.target.value, page: 1 }))}>
            <option value="">Todas as resoluções</option>
            <option value="resolved">Resolvido</option>
            <option value="pending">Pendente</option>
            <option value="conflict">Conflito</option>
          </select>
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="team_code" value={filters.team_code ?? ''} onChange={(event) => setFilters((current) => ({ ...current, team_code: event.target.value, page: 1 }))} />
          <input className="h-10 rounded-md border border-border px-3 text-sm" placeholder="sector_code" value={filters.sector_code ?? ''} onChange={(event) => setFilters((current) => ({ ...current, sector_code: event.target.value, page: 1 }))} />
        </FilterBar>
        {query.isLoading ? <LoadingState label="Carregando organização..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {query.data ? (
          <div className="grid gap-4 xl:grid-cols-2">
            <DataTable
              items={teams as Record<string, unknown>[]}
              emptyMessage="Nenhuma equipe resolvida."
              columns={[
                { key: 'name', header: 'Equipe', render: (item) => String(item.team_name ?? item.team_code ?? '-') },
                { key: 'count', header: 'Contas', render: (item) => String(item.accounts_count ?? 0) },
              ]}
            />
            <DataTable
              items={sectors as Record<string, unknown>[]}
              emptyMessage="Nenhum setor resolvido."
              columns={[
                { key: 'name', header: 'Setor', render: (item) => String(item.sector_name ?? item.sector_code ?? '-') },
                { key: 'count', header: 'Contas', render: (item) => String(item.accounts_count ?? 0) },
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
    </>
  );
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
