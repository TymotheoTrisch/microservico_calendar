import { useState, type ReactNode } from 'react';
import type { AdminEventListFilters, AdminOrganization } from '../../types/admin';
import { DataListFilterDialog } from '../../shared/components/DataListFilterDialog';
import { DataListToolbar } from '../../shared/components/DataListToolbar';
import { sourceSystemSelectOptions, useSourceSystemOptions } from '../../shared/hooks/useSourceSystemOptions';
import { organizationSelectOptions, type OrganizationSelectOption } from '../../shared/utils/organizationOptions';

type EventFiltersProps = {
  filters: AdminEventListFilters;
  organization?: AdminOrganization;
  onChange: (filters: AdminEventListFilters) => void;
};

export function EventFilters({ filters, organization, onChange }: EventFiltersProps) {
  const [filtersOpen, setFiltersOpen] = useState(false);
  function update<K extends keyof AdminEventListFilters>(key: K, value: AdminEventListFilters[K]) {
    onChange({ ...filters, [key]: value, page: 1 });
  }

  function clear() {
    onChange({ page: 1, per_page: filters.per_page ?? 25 });
  }

  const teams = organizationSelectOptions(organization?.teams, 'team_code', 'team_name');
  const sectors = organizationSelectOptions(organization?.sectors, 'sector_code', 'sector_name');
  const availableSourceOptions = useSourceSystemOptions();
  const sourceOptions = sourceSystemSelectOptions(availableSourceOptions, filters.source_system);
  const activeFiltersCount = [
    filters.owner_email,
    filters.source_system,
    filters.status,
    filters.publication_state,
    filters.operation_state,
    filters.team_code,
    filters.sector_code,
    filters.starts_at_from,
    filters.starts_at_to,
    filters.include_deleted === true ? 'include_deleted' : '',
  ].filter(Boolean).length;

  return (
    <>
      <DataListToolbar
        search={filters.search ?? ''}
        activeFiltersCount={activeFiltersCount}
        onSearchChange={(search) => update('search', search)}
        onClearSearch={() => update('search', undefined)}
        onOpenFilters={() => setFiltersOpen(true)}
      />
      {filtersOpen ? (
        <DataListFilterDialog title="Filtros de eventos" onClose={() => setFiltersOpen(false)} onClear={clear}>
          <Field label="Email responsável">
            <input className="admin-input" type="email" value={filters.owner_email ?? ''} onChange={(event) => update('owner_email', event.target.value)} />
          </Field>
          <Field label="Sistema de origem">
            <select className="admin-input" value={filters.source_system ?? ''} onChange={(event) => update('source_system', event.target.value)}>
              <option value="">Todos</option>
              {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
            </select>
          </Field>
          <Field label="Status">
            <select className="admin-input" value={filters.status ?? ''} onChange={(event) => update('status', event.target.value)}>
              <option value="">Todos</option>
              <option value="active">Ativo</option>
              <option value="cancelled">Cancelado</option>
            </select>
          </Field>
          <Field label="Publicação">
            <select className="admin-input" value={filters.publication_state ?? ''} onChange={(event) => update('publication_state', event.target.value)}>
              <option value="">Todas</option>
              <option value="linked">Vinculado</option>
              <option value="updated">Atualizado</option>
              <option value="pending">Pendente</option>
              <option value="processing">Processando</option>
              <option value="failed">Falhou</option>
              <option value="retrying">Tentando novamente</option>
              <option value="deleted">Excluído</option>
              <option value="not_applicable">Não aplicável</option>
            </select>
          </Field>
          <Field label="Operação Graph">
            <select className="admin-input" value={filters.operation_state ?? ''} onChange={(event) => update('operation_state', event.target.value)}>
              <option value="">Todas</option>
              <option value="pending">Pendente</option>
              <option value="processing">Processando</option>
              <option value="failed">Falhou</option>
              <option value="retrying">Tentando novamente</option>
            </select>
          </Field>
          <Field label="Equipe">
            <select className="admin-input" value={filters.team_code ?? ''} onChange={(event) => update('team_code', event.target.value)}>
              <option value="">Todas</option>
              {selectedFallback(filters.team_code, teams)}
              {teams.map((team) => (
                <option key={team.code} value={team.code}>
                  {team.name}
                </option>
              ))}
            </select>
          </Field>
          <Field label="Setor">
            <select className="admin-input" value={filters.sector_code ?? ''} onChange={(event) => update('sector_code', event.target.value)}>
              <option value="">Todos</option>
              {selectedFallback(filters.sector_code, sectors)}
              {sectors.map((sector) => (
                <option key={sector.code} value={sector.code}>
                  {sector.name}
                </option>
              ))}
            </select>
          </Field>
          <Field label="Inicia de">
            <input className="admin-input" type="datetime-local" value={filters.starts_at_from ?? ''} onChange={(event) => update('starts_at_from', event.target.value)} />
          </Field>
          <Field label="Inicia até">
            <input className="admin-input" type="datetime-local" value={filters.starts_at_to ?? ''} onChange={(event) => update('starts_at_to', event.target.value)} />
          </Field>
          <label className="flex items-end gap-2 pb-2 text-sm text-ink">
            <input
              type="checkbox"
              checked={filters.include_deleted === true}
              onChange={(event) => update('include_deleted', event.target.checked)}
            />
            Incluir excluídos
          </label>
        </DataListFilterDialog>
      ) : null}
    </>
  );
}

function selectedFallback(value: string | undefined, options: OrganizationSelectOption[]): ReactNode {
  if (!value || options.some((option) => option.code === value)) {
    return null;
  }

  return <option value={value}>Selecionado</option>;
}

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <label className="block">
      <span className="mb-1 block text-xs font-medium text-slate-600">{label}</span>
      {children}
    </label>
  );
}
