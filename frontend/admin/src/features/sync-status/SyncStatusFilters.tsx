import type { ReactNode } from 'react';
import { DataListFilterDialog } from '../../shared/components/DataListFilterDialog';
import type { SelectOption, SyncFilters } from './syncStatusTypes';
import { initialSyncFilters } from './syncStatusTypes';

type SyncStatusFiltersProps = {
  filters: SyncFilters;
  providerOptions: SelectOption[];
  checkpointOptions: SelectOption[];
  teamOptions: SelectOption[];
  sectorOptions: SelectOption[];
  onChange: (filters: SyncFilters) => void;
  onResetPage: () => void;
  onClose: () => void;
};

export function SyncStatusFilters({
  checkpointOptions,
  filters,
  onChange,
  onClose,
  onResetPage,
  providerOptions,
  sectorOptions,
  teamOptions,
}: SyncStatusFiltersProps) {
  const updateFilter = (key: keyof SyncFilters, value: string) => {
    onChange({ ...filters, [key]: value });
    onResetPage();
  };

  return (
    <DataListFilterDialog title="Filtros de sincronização" onClose={onClose} onClear={() => {
      onChange(initialSyncFilters);
      onResetPage();
    }}>
      <FilterField label="Provider">
        <select className="admin-input" value={filters.provider} onChange={(event) => updateFilter('provider', event.target.value)}>
          <option value="">Todos</option>
          {providerOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </select>
      </FilterField>
      <FilterField label="Sync">
        <select className="admin-input" value={filters.syncEnabled} onChange={(event) => updateFilter('syncEnabled', event.target.value)}>
          <option value="">Todas as contas</option>
          <option value="enabled">Sync ativo</option>
          <option value="disabled">Sync desativado</option>
        </select>
      </FilterField>
      <FilterField label="Estado">
        <select className="admin-input" value={filters.syncState} onChange={(event) => updateFilter('syncState', event.target.value)}>
          <option value="">Todos</option>
          <option value="ok">Sem atenção</option>
          <option value="attention">Com atenção</option>
          <option value="failed">Com falha</option>
          <option value="resync">Requer resync</option>
        </select>
      </FilterField>
      <FilterField label="Checkpoint">
        <select className="admin-input" value={filters.checkpointStatus} onChange={(event) => updateFilter('checkpointStatus', event.target.value)}>
          <option value="">Todos</option>
          {checkpointOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </select>
      </FilterField>
      <FilterField label="Equipe">
        <select className="admin-input" value={filters.teamCode} onChange={(event) => updateFilter('teamCode', event.target.value)}>
          <option value="">Todas</option>
          {teamOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </select>
      </FilterField>
      <FilterField label="Setor">
        <select className="admin-input" value={filters.sectorCode} onChange={(event) => updateFilter('sectorCode', event.target.value)}>
          <option value="">Todos</option>
          {sectorOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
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
