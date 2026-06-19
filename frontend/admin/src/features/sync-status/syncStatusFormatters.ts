import { formatOperationalDateTime } from '../../shared/formatters/dateTime';
import type { SelectOption, SyncFilters, SyncRecord } from './syncStatusTypes';

export function activeSyncFilterCount(filters: SyncFilters, ignored: string[]): number {
  return Object.entries(filters).filter(([key, value]) => !ignored.includes(key) && value !== '').length;
}

export function syncAccountQueryFilters(filters: SyncFilters, page: number, perPage: number): Record<string, unknown> {
  return {
    page,
    per_page: perPage,
    search: filters.search,
    provider: filters.provider,
    sync_enabled: filters.syncEnabled,
    sync_state: filters.syncState,
    checkpoint_status: filters.checkpointStatus,
    team_code: filters.teamCode,
    sector_code: filters.sectorCode,
  };
}

export function accountStatuses(data: { items?: SyncRecord[] } | undefined): SyncRecord[] {
  return Array.isArray(data?.items) ? data.items : [];
}

export function reprocessableJobs(data: SyncRecord | undefined): SyncRecord[] {
  return Array.isArray(data?.reprocessable_jobs) ? data.reprocessable_jobs as SyncRecord[] : [];
}

export function summaryRecord(data: SyncRecord | undefined): SyncRecord {
  return recordValue(data?.summary) ?? {};
}

export function hasSyncAttention(item: SyncRecord): boolean {
  if (item.sync_enabled === false) {
    return false;
  }

  const status = checkpointStatus(item);
  return hasFailure(item)
    || item.requires_resync === true
    || ['expired', 'reset', 'invalid_account', 'failed'].includes(status);
}

export function hasVisibleSyncError(item: SyncRecord): boolean {
  return hasSyncAttention(item) || hasHistoricalFailure(item);
}

export function hasHistoricalFailure(item: SyncRecord): boolean {
  if (item.sync_enabled !== false) {
    return false;
  }

  const job = latestJob(item);
  const status = text(job?.status ?? item.last_job_status);

  return isFailedJobStatus(status)
    || Boolean(text(item.last_sync_error_code || item.last_job_error_code) || text(item.last_sync_error_message || item.last_job_error_message));
}

export function hasFailure(item: SyncRecord): boolean {
  const job = latestJob(item);
  const status = text(job?.status ?? item.last_job_status);

  if (isFailedJobStatus(status)) {
    return true;
  }

  return job === null && Boolean(text(item.last_sync_error_code || item.last_job_error_code) || text(item.last_sync_error_message || item.last_job_error_message));
}

export function errorCode(item: SyncRecord): string {
  const job = latestJob(item);
  if (job !== null && !isFailedJobStatus(text(job.status))) {
    return '';
  }

  return text(job?.error_code || item.last_sync_error_code || item.last_job_error_code);
}

export function errorMessage(item: SyncRecord): string {
  const job = latestJob(item);
  if (job !== null && !isFailedJobStatus(text(job.status))) {
    return '';
  }

  return text(job?.error_message || item.last_sync_error_message || item.last_job_error_message);
}

export function errorSummary(item: SyncRecord): string {
  return [errorCode(item), errorMessage(item)].filter(Boolean).join(' - ');
}

export function checkpointStatus(item: SyncRecord): string {
  return text(item.checkpoint_status || checkpoint(item)?.checkpoint_status || 'unknown');
}

export function checkpoint(item: SyncRecord): SyncRecord | null {
  return recordValue(item.checkpoint);
}

export function latestJob(item: SyncRecord): SyncRecord | null {
  return recordValue(item.latest_job);
}

export function recordValue(value: unknown): SyncRecord | null {
  return value && typeof value === 'object' && !Array.isArray(value) ? value as SyncRecord : null;
}

export function lastSuccessfulSync(item: SyncRecord): unknown {
  return item.last_successful_sync_at || item.last_synced_at;
}

export function organizationName(item: SyncRecord, kind: 'team' | 'sector'): string {
  const name = kind === 'team' ? item.team_name : item.sector_name;
  const code = kind === 'team' ? item.team_code : item.sector_code;

  return text(name || code) || (kind === 'team' ? 'Sem equipe' : 'Sem setor');
}

export function filterOptions(data: SyncRecord | undefined, key: string, labelFormatter?: (value: unknown) => string): SelectOption[] {
  const options = recordValue(data?.filter_options);
  const values = Array.isArray(options?.[key]) ? options[key] as SyncRecord[] : [];

  return values
    .map((item): SelectOption | null => {
      const value = text(item.value);
      const label = text(item.label) || labelFormatter?.(value) || value;
      return value !== '' ? { value, label } : null;
    })
    .filter((option): option is SelectOption => option !== null);
}

export function formatJobType(value: unknown): string {
  const raw = text(value);
  const labels: Record<string, string> = {
    sync_full_account: 'Sincronização completa',
    sync_incremental_account: 'Sincronização incremental',
    sync_range_account: 'Sincronização por intervalo',
    sync_recover_account: 'Recuperação da conta',
    graph_calendar_global_create: 'Publicação de evento',
    graph_calendar_global_update: 'Atualização de evento',
    graph_calendar_global_delete: 'Exclusão de evento',
  };

  return labels[raw] ?? (raw.replace(/_/g, ' ') || '-');
}

export function formatSource(value: unknown): string {
  const raw = text(value);
  const labels: Record<string, string> = {
    calendar_global: 'Calendar Global',
    home_office: 'Home Office',
    microsoft_graph: 'Microsoft Graph',
  };

  return labels[raw] ?? (raw || '-');
}

export function formatSyncDate(value: unknown): string {
  return formatOperationalDateTime(value);
}

export function isFailedJobStatus(status: string): boolean {
  return status === 'failed' || status === 'permanent_error';
}

export function numberValue(value: unknown): number {
  return typeof value === 'number' ? value : 0;
}

export function text(value: unknown): string {
  return typeof value === 'string' ? value : '';
}
