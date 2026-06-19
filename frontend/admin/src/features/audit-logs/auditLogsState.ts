import type { AdminListFilters } from '../../types/admin';

export function activeFilterCount(filters: AdminListFilters, ignored: string[]): number {
  return Object.entries(filters).filter(([key, value]) => !ignored.includes(key) && value !== undefined && value !== null && value !== '').length;
}

export function asDurationStatus(value: string): AdminListFilters['duration_status'] {
  return value === 'measured' || value === 'not_measured' ? value : undefined;
}
