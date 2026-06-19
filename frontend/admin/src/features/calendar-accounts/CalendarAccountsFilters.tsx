import type { ReactNode } from 'react';
import { DataListFilterDialog } from '../../shared/components/DataListFilterDialog';
import type { AdminListFilters } from '../../types/admin';
import type { OrganizationSelectOption } from '../../shared/utils/organizationOptions';
import type { CalendarAccountOption } from './calendarAccountTypes';

type CalendarAccountsFiltersProps = {
  filters: AdminListFilters;
  ownerEmailOptions: CalendarAccountOption[];
  teams: OrganizationSelectOption[];
  sectors: OrganizationSelectOption[];
  onChange: (filters: AdminListFilters) => void;
  onClose: () => void;
};

const defaultFilters: AdminListFilters = { page: 1, per_page: 25, status: 'active' };

export function CalendarAccountsFilters({
  filters,
  onChange,
  onClose,
  ownerEmailOptions,
  sectors,
  teams,
}: CalendarAccountsFiltersProps) {
  return (
    <DataListFilterDialog title="Filtros de contas" onClose={onClose} onClear={() => onChange(defaultFilters)}>
      <FilterField label="Status do cadastro">
        <select className="admin-input" value={filters.status ?? 'active'} onChange={(event) => onChange({ ...filters, status: event.target.value || undefined, page: 1 })}>
          <option value="active">Ativas</option>
          <option value="inactive">Inativas</option>
          <option value="">Todas</option>
        </select>
      </FilterField>
      <FilterField label="Email">
        <select className="admin-input" value={filters.owner_email ?? ''} onChange={(event) => onChange({ ...filters, owner_email: event.target.value || undefined, page: 1 })}>
          <option value="">Todos</option>
          {selectedAccountFallback(filters.owner_email ?? '', ownerEmailOptions)}
          {ownerEmailOptions.map((option) => (
            <option key={option.email} value={option.email}>
              {option.email}
            </option>
          ))}
        </select>
      </FilterField>
      <FilterField label="Equipe">
        <select className="admin-input" value={filters.team_code ?? ''} onChange={(event) => onChange({ ...filters, team_code: event.target.value || undefined, page: 1 })}>
          <option value="">Todas</option>
          {selectedOrganizationFallback(filters.team_code ?? '', teams, 'Equipe selecionada')}
          {teams.map((team) => (
            <option key={team.code} value={team.code}>
              {team.name}
            </option>
          ))}
        </select>
      </FilterField>
      <FilterField label="Setor">
        <select className="admin-input" value={filters.sector_code ?? ''} onChange={(event) => onChange({ ...filters, sector_code: event.target.value || undefined, page: 1 })}>
          <option value="">Todos</option>
          {selectedOrganizationFallback(filters.sector_code ?? '', sectors, 'Setor selecionado')}
          {sectors.map((sector) => (
            <option key={sector.code} value={sector.code}>
              {sector.name}
            </option>
          ))}
        </select>
      </FilterField>
    </DataListFilterDialog>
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

function selectedAccountFallback(value: string, options: CalendarAccountOption[]): ReactNode {
  if (value === '' || options.some((option) => option.email === value)) {
    return null;
  }

  return <option value={value}>{value}</option>;
}

function selectedOrganizationFallback(value: string, options: OrganizationSelectOption[], label: string): ReactNode {
  if (value === '' || options.some((option) => option.code === value)) {
    return null;
  }

  return <option value={value}>{label}</option>;
}
