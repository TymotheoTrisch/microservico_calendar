import type { ReactNode } from 'react';
import { DataListFilterDialog } from '../../shared/components/DataListFilterDialog';
import { Button } from '../../shared/components/ui/Button';
import type { SourceSystemOption } from '../../shared/hooks/useSourceSystemOptions';
import type { AdminListFilters } from '../../types/admin';
import { entityOptions, operationOptions, providerOptions } from './integrationErrorOptions';

type IntegrationErrorsFiltersProps = {
  filters: AdminListFilters;
  sourceOptions: SourceSystemOption[];
  onChange: (patch: Partial<AdminListFilters>) => void;
  onReset: (filters: AdminListFilters) => void;
  onClose: () => void;
};

export function IntegrationErrorsFilters({ filters, sourceOptions, onChange, onReset, onClose }: IntegrationErrorsFiltersProps) {
  return (
    <DataListFilterDialog title="Filtros de erros" onClose={onClose} onClear={() => onReset({ page: 1, per_page: 25, status: 'open' })}>
      <FilterField label="Situação">
        <select className="admin-input" value={filters.status ?? ''} onChange={(event) => onChange({ status: event.target.value || undefined })}>
          <option value="">Todas</option>
          <option value="open">Pendentes</option>
          <option value="resolved">Resolvidos</option>
        </select>
      </FilterField>
      <FilterField label="Permite nova tentativa">
        <select
          className="admin-input"
          value={filters.retryable === undefined ? '' : String(filters.retryable)}
          onChange={(event) => onChange({ retryable: event.target.value === '' ? undefined : event.target.value === 'true' })}
        >
          <option value="">Todos</option>
          <option value="true">Sim</option>
          <option value="false">Não</option>
        </select>
      </FilterField>
      <FilterField label="Origem">
        <SelectFilter value={filters.source_system ?? ''} options={sourceOptions} placeholder="Todas" onChange={(source_system) => onChange({ source_system })} />
      </FilterField>
      <FilterField label="Provider">
        <SelectFilter value={filters.provider ?? ''} options={providerOptions} placeholder="Todos" onChange={(provider) => onChange({ provider })} />
      </FilterField>
      <FilterField label="Operação">
        <SelectFilter value={filters.operation_type ?? ''} options={operationOptions} placeholder="Todas" onChange={(operation_type) => onChange({ operation_type })} />
      </FilterField>
      <FilterField label="Tipo da entidade">
        <SelectFilter value={filters.entity_type ?? ''} options={entityOptions} placeholder="Todos" onChange={(entity_type) => onChange({ entity_type })} />
      </FilterField>
      <FilterField label="Código do erro">
        <input className="admin-input" placeholder="Ex.: GRAPH_ERROR" value={filters.error_code ?? ''} onChange={(event) => onChange({ error_code: event.target.value || undefined })} />
      </FilterField>
      <FilterField label="ID da entidade">
        <input className="admin-input" placeholder="UUID ou referência" value={filters.entity_id ?? ''} onChange={(event) => onChange({ entity_id: event.target.value || undefined })} />
      </FilterField>
      <div className="flex flex-wrap items-end gap-2">
        <Button type="button" variant="secondary" onClick={() => onReset({ page: 1, per_page: filters.per_page, status: 'open' })}>Pendentes</Button>
        <Button type="button" variant="secondary" onClick={() => onReset({ page: 1, per_page: filters.per_page, status: 'open', retryable: true })}>Retentáveis</Button>
      </div>
    </DataListFilterDialog>
  );
}

function FilterField({ label, children }: { label: string; children: ReactNode }) {
  return <label className="block"><span className="mb-1 block text-xs font-medium text-slate-600">{label}</span>{children}</label>;
}

function SelectFilter({ value, options, placeholder, onChange }: { value: string; options: ReadonlyArray<readonly [string, string]> | SourceSystemOption[]; placeholder: string; onChange: (value: string | undefined) => void }) {
  const normalizedOptions = options.map(optionPair);

  return (
    <select className="admin-input" value={value} onChange={(event) => onChange(event.target.value || undefined)}>
      <option value="">{placeholder}</option>
      {value && !normalizedOptions.some(([option]) => option === value) ? <option value={value}>Valor selecionado</option> : null}
      {normalizedOptions.map(([option, label]) => <option key={option} value={option}>{label}</option>)}
    </select>
  );
}

function optionPair(option: readonly [string, string] | SourceSystemOption): readonly [string, string] {
  return isOptionTuple(option) ? [option[0], option[1]] : [option.value, option.label];
}

function isOptionTuple(option: readonly [string, string] | SourceSystemOption): option is readonly [string, string] {
  return Array.isArray(option);
}
