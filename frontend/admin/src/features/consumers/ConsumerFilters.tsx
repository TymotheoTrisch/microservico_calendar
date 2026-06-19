import { DataListFilterDialog } from '../../shared/components/DataListFilterDialog';
import type { Dispatch, SetStateAction } from 'react';
import type { AdminListFilters } from '../../types/admin';
import { asAccessMode, updateConsumerFilters } from './consumerFormatters';
import { FilterField } from './ConsumerFormControls';

export function ConsumerFilters({
  filters,
  sourceOptions,
  onChange,
  onClose,
  onClear,
}: {
  filters: AdminListFilters;
  sourceOptions: Array<{ value: string; label: string }>;
  onChange: Dispatch<SetStateAction<AdminListFilters>>;
  onClose: () => void;
  onClear: () => void;
}) {
  return (
    <DataListFilterDialog title="Filtros de consumers" onClose={onClose} onClear={onClear}>
      <FilterField label="Status">
        <select className="admin-input" value={filters.status ?? ''} onChange={(event) => updateConsumerFilters(onChange, { status: event.target.value || undefined })}>
          <option value="">Todos</option>
          <option value="enabled">Ativos</option>
          <option value="disabled">Desabilitados</option>
        </select>
      </FilterField>
      <FilterField label="Origem">
        <select className="admin-input" value={filters.source_system ?? ''} onChange={(event) => updateConsumerFilters(onChange, { source_system: event.target.value || undefined })}>
          <option value="">Todas</option>
          {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </select>
      </FilterField>
      <FilterField label="Alcance">
        <select className="admin-input" value={filters.access_mode ?? ''} onChange={(event) => updateConsumerFilters(onChange, { access_mode: asAccessMode(event.target.value) })}>
          <option value="">Todos</option>
          <option value="all_accounts">Todas as contas</option>
          <option value="grants">Limitado por grants</option>
        </select>
      </FilterField>
    </DataListFilterDialog>
  );
}
