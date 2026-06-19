import { formatOperationalDateTime } from '../../shared/formatters/dateTime';
import { sourceSystemLabel } from '../../shared/hooks/useSourceSystemOptions';
import { jobTypeOptions } from './jobOptions';
import type { AccountOption, JobRecord } from './jobTypes';

export function calendarAccountOptions(items: Array<Record<string, unknown>>): AccountOption[] {
  return items
    .map((item): AccountOption | null => {
      const id = text(item.id);
      const email = text(item.owner_email);
      return id && email ? { id, email } : null;
    })
    .filter((item): item is AccountOption => item !== null)
    .sort((left, right) => left.email.localeCompare(right.email, 'pt-BR', { numeric: true }));
}

export function accountLabel(value: unknown, options: AccountOption[]): string {
  const id = text(value);
  return options.find((option) => option.id === id)?.email ?? (id || '-');
}

export function isFailedJob(item: JobRecord): boolean {
  return ['failed', 'permanent_error'].includes(text(item.status));
}

export function isAcknowledgedJob(item: JobRecord): boolean {
  return text(item.acknowledged_at) !== '';
}

export function formatJobType(value: unknown): string {
  const raw = text(value);
  const labels = Object.fromEntries(jobTypeOptions.map(([key, label]) => [key, label]));
  return labels[raw] ?? (raw.replace(/_/g, ' ') || '-');
}

export function formatSource(value: unknown): string {
  const raw = text(value);
  return sourceSystemLabel(raw);
}

export function formatDate(value: unknown): string {
  return formatOperationalDateTime(value);
}

export function numberValue(value: unknown): number {
  return typeof value === 'number' ? value : 0;
}

export function text(value: unknown): string {
  return typeof value === 'string' ? value : '';
}
