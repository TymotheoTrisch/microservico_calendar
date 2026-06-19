import { formatOperationalDateTime } from '../../shared/formatters/dateTime';
import type { AdminListFilters } from '../../types/admin';

export function updateReconciliationFilters(
  setFilters: React.Dispatch<React.SetStateAction<AdminListFilters>>,
  patch: AdminListFilters,
) {
  setFilters((current) => ({ ...current, ...patch, page: 1 }));
}

export function activeReconciliationFilterCount(filters: AdminListFilters, ignored: string[]): number {
  return Object.entries(filters).filter(([key, value]) => !ignored.includes(key) && value !== undefined && value !== null && value !== '').length;
}

export function translateAction(value?: string | null): string {
  const labels: Record<string, string> = {
    reprocess_failed_job: 'Reprocessar job falho',
    rehydrate_event: 'Reidratar evento',
    run_range_sync: 'Executar sync por intervalo',
    mark_requires_manual_review: 'Revisão manual',
    refresh_publication_diagnostics: 'Atualizar diagnóstico',
    none: 'Nenhuma ação',
  };

  return value ? labels[value] ?? value : '-';
}

export function translateStatus(value?: string | null): string {
  const labels: Record<string, string> = {
    open: 'Aberto',
    running_action: 'Executando ação',
    resolved: 'Resolvido',
    ignored: 'Ignorado',
    failed_repair: 'Reparo falhou',
    reopened: 'Reaberto',
  };

  return value ? labels[value] ?? value : '-';
}

export function translateSeverity(value?: string | null): string {
  const labels: Record<string, string> = {
    critical: 'Crítica',
    error: 'Erro',
    warning: 'Atenção',
    info: 'Informação',
  };

  return value ? labels[value] ?? value : '-';
}

export function formatReconciliationJobType(value: unknown): string {
  const labels: Record<string, string> = {
    sync_full_account: 'Sync completo',
    sync_incremental_account: 'Sync incremental',
    sync_range_account: 'Sync por intervalo',
    sync_recover_account: 'Recuperação de sync',
    sync_account_archive: 'Arquivamento de conta',
    sync_job_reprocess: 'Reprocessamento',
  };
  const key = String(value ?? '');
  return labels[key] ?? (key || 'Job');
}

export function formatReconciliationDate(value: unknown): string {
  return formatOperationalDateTime(value);
}
