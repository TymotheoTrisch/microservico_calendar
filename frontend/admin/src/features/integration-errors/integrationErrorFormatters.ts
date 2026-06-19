import { formatOperationalDateTime } from '../../shared/formatters/dateTime';
import { sourceSystemLabel } from '../../shared/hooks/useSourceSystemOptions';
import { entityOptions, operationOptions, providerOptions } from './integrationErrorOptions';
import type { IntegrationErrorRecord } from './integrationErrorTypes';

export function resolutionStatus(item: IntegrationErrorRecord): string {
  return item.resolved_at ? 'seen' : 'open';
}

export function relatedAccount(item: IntegrationErrorRecord): { id?: string; owner_email?: string; display_name?: string } | null {
  const value = item.related_account;

  return value && typeof value === 'object' && !Array.isArray(value)
    ? value as { id?: string; owner_email?: string; display_name?: string }
    : null;
}

export function accountLabel(item: IntegrationErrorRecord): string {
  const account = relatedAccount(item);

  if (!account) {
    return '-';
  }

  return [account.display_name, account.owner_email].filter(Boolean).join(' · ') || '-';
}

export function entitySortValue(item: IntegrationErrorRecord): string {
  const account = relatedAccount(item);

  return account?.display_name || account?.owner_email || text(item.entity_id);
}

export function formatOperation(value: unknown): string {
  const raw = text(value);
  return Object.fromEntries(operationOptions)[raw] ?? (raw.replace(/_/g, ' ') || '-');
}

export function formatEntityType(value: unknown): string {
  const raw = text(value);
  return Object.fromEntries(entityOptions)[raw] ?? (raw.replace(/_/g, ' ') || '-');
}

export function formatSource(value: unknown): string {
  const raw = text(value);
  return sourceSystemLabel(raw);
}

export function formatProvider(value: unknown): string {
  const raw = text(value);
  return Object.fromEntries(providerOptions)[raw] ?? (raw.replace(/_/g, ' ') || '-');
}

export function formatDate(value: unknown): string {
  return formatOperationalDateTime(value);
}

export function text(value: unknown): string {
  return typeof value === 'string' ? value : '';
}
