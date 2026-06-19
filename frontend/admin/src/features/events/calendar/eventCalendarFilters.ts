import type { AdminEventListFilters } from '../../../types/admin';
import type { CalendarEvent, OrganizationOption } from './eventCalendarTypes';

export function organizationOptions(items: unknown, codeKey: string, nameKey: string): OrganizationOption[] {
  if (!Array.isArray(items)) return [];

  return items.flatMap((item): OrganizationOption[] => {
    if (!item || typeof item !== 'object') return [];
    const record = item as Record<string, unknown>;
    const code = typeof record[codeKey] === 'string' ? record[codeKey] : '';
    if (code === '') return [];
    const name = typeof record[nameKey] === 'string' && record[nameKey] !== '' ? record[nameKey] : code;
    return [{ code, name }];
  });
}

export function hasCalendarHighlightFilters(filters: AdminEventListFilters): boolean {
  return Boolean(
    filters.search
    || filters.owner_email
    || filters.source_system
    || filters.status
    || filters.publication_state
    || filters.operation_state
    || filters.team_code
    || filters.sector_code,
  );
}

export function isEventDimmed(event: CalendarEvent, filters: AdminEventListFilters, hasHighlightFilters: boolean): boolean {
  return hasHighlightFilters && !eventMatchesHighlightFilters(event, filters);
}

function eventMatchesHighlightFilters(event: CalendarEvent, filters: AdminEventListFilters): boolean {
  if (filters.search && !calendarSearchText(event).includes(filters.search.toLowerCase())) {
    return false;
  }

  if (filters.owner_email && !String(event.owner_email ?? '').toLowerCase().includes(filters.owner_email.toLowerCase())) {
    return false;
  }

  if (filters.source_system && event.source_system !== filters.source_system) {
    return false;
  }

  if (filters.status && event.status !== filters.status) {
    return false;
  }

  if (filters.publication_state && event.publication_diagnostics.state !== filters.publication_state) {
    return false;
  }

  if (filters.operation_state && event.publication_diagnostics.operation_state !== filters.operation_state) {
    return false;
  }

  if (filters.team_code && event.team_code !== filters.team_code) {
    return false;
  }

  if (filters.sector_code && event.sector_code !== filters.sector_code) {
    return false;
  }

  return true;
}

function calendarSearchText(event: CalendarEvent): string {
  return [
    event.title,
    event.owner_email,
    event.calendar_account_id,
    event.source_system,
    event.status,
    event.event_type,
    event.team_name,
    event.team_code,
    event.sector_name,
    event.sector_code,
    event.publication_diagnostics.state,
    event.publication_diagnostics.operation_state,
  ].filter(Boolean).join(' ').toLowerCase();
}
