import type { ReactNode } from 'react';
import { DataListFilterDialog } from '../../shared/components/DataListFilterDialog';
import type { SourceSystemOption } from '../../shared/hooks/useSourceSystemOptions';
import type { AdminListFilters } from '../../types/admin';
import { entityOptions, operationOptions, providerOptions } from './auditLogOptions';
import { asDurationStatus } from './auditLogsState';

type AuditLogsFiltersProps = {
  filters: AdminListFilters;
  sourceOptions: SourceSystemOption[];
  onChange: (patch: Partial<AdminListFilters>) => void;
  onClose: () => void;
  onReset: () => void;
};

export function AuditLogsFilters({ filters, sourceOptions, onChange, onClose, onReset }: AuditLogsFiltersProps) {
  return (
    <DataListFilterDialog title="Filtros de auditoria" onClose={onClose} onClear={onReset}>
      <FilterField label="Status">
        <select className="admin-input" value={filters.status ?? ''} onChange={(event) => onChange({ status: event.target.value || undefined })}>
          <option value="">Todos</option>
          <option value="success">Sucesso</option>
          <option value="failed">Falha</option>
          <option value="blocked">Bloqueado</option>
        </select>
      </FilterField>
      <FilterField label="Duração">
        <select className="admin-input" value={filters.duration_status ?? ''} onChange={(event) => onChange({ duration_status: asDurationStatus(event.target.value) })}>
          <option value="">Todas</option>
          <option value="measured">Medida</option>
          <option value="not_measured">Não medida</option>
        </select>
      </FilterField>
      <FilterField label="Origem">
        <SelectFilter value={filters.source_system ?? ''} options={sourceOptions} placeholder="Todas" onChange={(source_system) => onChange({ source_system })} />
      </FilterField>
      <FilterField label="Provedor">
        <SelectFilter value={filters.provider ?? ''} options={providerOptions} placeholder="Todos" onChange={(provider) => onChange({ provider })} />
      </FilterField>
      <FilterField label="Tipo da entidade">
        <SelectFilter value={filters.entity_type ?? ''} options={entityOptions} placeholder="Todos" onChange={(entity_type) => onChange({ entity_type })} />
      </FilterField>
      <FilterField label="Operação">
        <SelectFilter value={filters.operation_type ?? ''} options={operationOptions} placeholder="Todas" onChange={(operation_type) => onChange({ operation_type })} />
      </FilterField>
      <FilterField label="ID da entidade">
        <input className="admin-input" placeholder="UUID ou referência" value={filters.entity_id ?? ''} onChange={(event) => onChange({ entity_id: event.target.value || undefined })} />
      </FilterField>
      <FilterField label="ID da requisição">
        <input className="admin-input" placeholder="UUID da requisição" value={filters.request_id ?? ''} onChange={(event) => onChange({ request_id: event.target.value || undefined })} />
      </FilterField>
      <FilterField label="ID de correlação">
        <input className="admin-input" placeholder="UUID de correlação" value={filters.correlation_id ?? ''} onChange={(event) => onChange({ correlation_id: event.target.value || undefined })} />
      </FilterField>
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
