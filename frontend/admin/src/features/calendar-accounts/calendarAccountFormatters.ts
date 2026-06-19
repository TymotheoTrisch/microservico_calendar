import { formatOperationalDateTime } from '../../shared/formatters/dateTime';
import type { AdminCollectionPage, AdminListFilters } from '../../types/admin';
import type { CalendarAccountOption } from './calendarAccountTypes';

export function formatCalendarAccountDate(value: unknown): string {
  return formatOperationalDateTime(value);
}

export function accountEmailOptions(page: AdminCollectionPage | undefined): CalendarAccountOption[] {
  const emails = new Set<string>();

  page?.items.forEach((item) => {
    const email = typeof item.owner_email === 'string' ? item.owner_email : '';
    if (email !== '') {
      emails.add(email);
    }
  });

  return Array.from(emails)
    .sort((a, b) => a.localeCompare(b))
    .map((email) => ({ email }));
}

export function activeCalendarAccountFilterCount(filters: AdminListFilters): number {
  return Object.entries(filters).filter(([key, value]) => {
    if (['search', 'page', 'per_page'].includes(key)) return false;
    if (key === 'status' && value === 'active') return false;
    return value !== undefined && value !== null && value !== '';
  }).length;
}
