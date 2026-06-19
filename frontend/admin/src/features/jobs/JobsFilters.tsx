import type { ReactNode } from 'react';
import { DataListFilterDialog } from '../../shared/components/DataListFilterDialog';
import type { SourceSystemOption } from '../../shared/hooks/useSourceSystemOptions';
import type { AdminListFilters } from '../../types/admin';
import { jobTypeOptions, providerOptions, statusOptions } from './jobOptions';
import type { AccountOption } from './jobTypes';

type JobsFiltersProps = {
  accountOptions: AccountOption[];
  filters: AdminListFilters;
  sourceOptions: SourceSystemOption[];
  onChange: (key: keyof AdminListFilters, value: string) => void;
  onClose: () => void;
  onReset: () => void;
  onStatusChange: (value: string) => void;
};

export function JobsFilters({ accountOptions, filters, sourceOptions, onChange, onClose, onReset, onStatusChange }: JobsFiltersProps) {
  return (
    <DataListFilterDialog title="Filtros de jobs" onClose={onClose} onClear={onReset}>
      <FilterField label="Status">
        <select className="admin-input" value={filters.status ?? ''} onChange={(event) => onStatusChange(event.target.value)}>
          <option value="">Todos</option>
          {statusOptions.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select>
      </FilterField>
      {filters.status === 'failed' ? (
        <FilterField label="Visto">
          <select className="admin-input" value={filters.acknowledgement_status ?? ''} onChange={(event) => onChange('acknowledgement_status', event.target.value)}>
            <option value="">Todos falhos</option>
            <option value="unacknowledged">Nao vistos</option>
            <option value="acknowledged">Vistos</option>
          </select>
        </FilterField>
      ) : null}
      <FilterField label="Tipo">
        <select className="admin-input" value={filters.job_type ?? ''} onChange={(event) => onChange('job_type', event.target.value)}>
          <option value="">Todos</option>
          {selectedFallback(filters.job_type, jobTypeOptions.map(([value]) => value), 'Tipo selecionado')}
          {jobTypeOptions.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select>
      </FilterField>
      <FilterField label="Origem">
        <select className="admin-input" value={filters.source_system ?? ''} onChange={(event) => onChange('source_system', event.target.value)}>
          <option value="">Todas</option>
          {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </select>
      </FilterField>
      <FilterField label="Provider">
        <select className="admin-input" value={filters.provider ?? ''} onChange={(event) => onChange('provider', event.target.value)}>
          <option value="">Todos</option>
          {providerOptions.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select>
      </FilterField>
      <FilterField label="Conta Outlook">
        <select className="admin-input" value={filters.calendar_account_id ?? ''} onChange={(event) => onChange('calendar_account_id', event.target.value)}>
          <option value="">Todas</option>
          {selectedAccountFallback(filters.calendar_account_id, accountOptions)}
          {accountOptions.map((account) => <option key={account.id} value={account.id}>{account.email}</option>)}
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

function selectedFallback(value: string | undefined, options: string[], label: string): ReactNode {
  if (!value || options.includes(value)) {
    return null;
  }

  return <option value={value}>{label}</option>;
}

function selectedAccountFallback(value: string | undefined, options: AccountOption[]): ReactNode {
  if (!value || options.some((option) => option.id === value)) {
    return null;
  }

  return <option value={value}>Conta selecionada</option>;
}
