import { DataListFilterDialog } from '../../shared/components/DataListFilterDialog';
import type { SecurityRoleFilters } from './securityRoleTypes';

type SecurityRolesFiltersProps = {
  filters: SecurityRoleFilters;
  onChange: (filters: SecurityRoleFilters) => void;
  onClear: () => void;
  onClose: () => void;
};

export function SecurityRolesFilters({ filters, onChange, onClear, onClose }: SecurityRolesFiltersProps) {
  return (
    <DataListFilterDialog title="Filtros de perfis" onClose={onClose} onClear={onClear}>
      <label className="block text-sm font-semibold text-ink">
        Status
        <select
          className="admin-input mt-1"
          value={filters.status}
          onChange={(event) => onChange({ ...filters, status: event.target.value })}
        >
          <option value="enabled">Ativos</option>
          <option value="disabled">Desativados</option>
          <option value="">Todos</option>
        </select>
      </label>
      <label className="block text-sm font-semibold text-ink">
        Escopo
        <select
          className="admin-input mt-1"
          value={filters.scope}
          onChange={(event) => onChange({ ...filters, scope: event.target.value })}
        >
          <option value="">Todos</option>
          <option value="own">Própria conta</option>
          <option value="team">Equipe</option>
          <option value="sector">Setor</option>
          <option value="global">Global</option>
          <option value="read">Com leitura</option>
          <option value="write">Com escrita</option>
        </select>
      </label>
    </DataListFilterDialog>
  );
}
