import type { ReactNode } from 'react';
import { DataListFilterDialog } from '../../shared/components/DataListFilterDialog';
import { Button } from '../../shared/components/ui/Button';
import type { AdminListFilters } from '../../types/admin';
import type { SourceSystemOption } from '../../shared/hooks/useSourceSystemOptions';
import { defaultReconciliationFilters } from './reconciliationOptions';
import { translateAction, translateSeverity, translateStatus } from './reconciliationFormatters';

type ReconciliationFiltersProps = {
  filters: AdminListFilters;
  findingCodes: string[];
  sourceOptions: SourceSystemOption[];
  onChange: (filters: AdminListFilters) => void;
  onClose: () => void;
};

export function ReconciliationFilters({
  filters,
  findingCodes,
  onChange,
  onClose,
  sourceOptions,
}: ReconciliationFiltersProps) {
  const updateFilters = (patch: AdminListFilters) => onChange({ ...filters, ...patch, page: 1 });

  return (
    <DataListFilterDialog title="Filtros de reconciliação" onClose={onClose} onClear={() => onChange(defaultReconciliationFilters)}>
      <FilterField label="Status">
        <SelectFilter value={filters.status ?? ''} options={['open', 'running_action', 'resolved', 'ignored', 'failed_repair', 'reopened']} placeholder="Todos" formatter={translateStatus} onChange={(status) => updateFilters({ status })} />
      </FilterField>
      <FilterField label="Origem">
        <select className="admin-input" value={filters.source_system ?? ''} onChange={(event) => updateFilters({ source_system: event.target.value || undefined })}>
          <option value="">Todas</option>
          {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </select>
      </FilterField>
      <FilterField label="Severidade">
        <SelectFilter value={filters.severity ?? ''} options={['critical', 'error', 'warning', 'info']} placeholder="Todas" formatter={translateSeverity} onChange={(severity) => updateFilters({ severity })} />
      </FilterField>
      <FilterField label="Código do aviso">
        <SelectFilter value={filters.finding_code ?? ''} options={findingCodes} placeholder="Todos" onChange={(finding_code) => updateFilters({ finding_code })} />
      </FilterField>
      <FilterField label="Ação recomendada">
        <SelectFilter value={filters.recommended_action ?? ''} options={['reprocess_failed_job', 'rehydrate_event', 'run_range_sync', 'mark_requires_manual_review', 'refresh_publication_diagnostics', 'none']} placeholder="Todas" formatter={translateAction} onChange={(recommended_action) => updateFilters({ recommended_action })} />
      </FilterField>
      <FilterField label="Tipo de atendimento">
        <select
          className="admin-input"
          value={filters.only_auto_repairable ? 'auto' : filters.manual_review_only ? 'manual' : ''}
          onChange={(event) => {
            const value = event.target.value;
            updateFilters({
              only_auto_repairable: value === 'auto' ? true : undefined,
              manual_review_only: value === 'manual' ? true : undefined,
            });
          }}
        >
          <option value="">Todos</option>
          <option value="auto">Auto-repairável</option>
          <option value="manual">Revisão manual</option>
        </select>
      </FilterField>
      <div className="flex flex-wrap items-end gap-2">
        <Button type="button" variant="secondary" onClick={() => updateFilters({ status: 'open', severity: 'critical', only_auto_repairable: undefined, manual_review_only: undefined })}>
          Críticos
        </Button>
        <Button type="button" variant="secondary" onClick={() => updateFilters({ status: 'open', severity: undefined, only_auto_repairable: true, manual_review_only: undefined })}>
          Auto-repair
        </Button>
      </div>
    </DataListFilterDialog>
  );
}

function FilterField({ label, children }: { label: string; children: ReactNode }) {
  return (
    <label className="space-y-1">
      <span className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</span>
      {children}
    </label>
  );
}

function SelectFilter({ value, options, placeholder, formatter = (item: string) => item, onChange }: { value: string; options: string[]; placeholder: string; formatter?: (value: string) => string; onChange: (value: string | undefined) => void }) {
  return (
    <select className="admin-input" value={value} onChange={(event) => onChange(event.target.value || undefined)}>
      <option value="">{placeholder}</option>
      {Array.from(new Set(options.filter(Boolean))).map((option) => (
        <option key={option} value={option}>
          {formatter(option)}
        </option>
      ))}
    </select>
  );
}
