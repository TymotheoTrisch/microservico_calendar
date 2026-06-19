import type { QueryClient } from '@tanstack/react-query';
import type { AdminListFilters } from '../../types/admin';
import { text } from './integrationErrorFormatters';
import type { IntegrationErrorRecord } from './integrationErrorTypes';

export function updateSeenItems(queryClient: QueryClient, filters: AdminListFilters, ids: string[], resolvedAt: string | null) {
  const idSet = new Set(ids);

  queryClient.setQueryData(['admin-integration-errors', filters], (current: unknown) => {
    if (!current || typeof current !== 'object' || !('items' in current)) {
      return current;
    }

    const page = current as { items?: IntegrationErrorRecord[]; pagination?: { total?: number } };
    const nextItems = (page.items ?? []).map((item) => {
      if (!idSet.has(text(item.id))) {
        return item;
      }

      return { ...item, resolved_at: resolvedAt };
    });

    if (filters.status === 'open') {
      const remaining = nextItems.filter((item) => !item.resolved_at);

      return {
        ...page,
        items: remaining,
        pagination: page.pagination ? { ...page.pagination, total: Math.max(0, Number(page.pagination.total ?? 0) - ids.length) } : page.pagination,
      };
    }

    return { ...page, items: nextItems };
  });
}

export function activeFilterCount(filters: AdminListFilters, ignored: string[]): number {
  return Object.entries(filters).filter(([key, value]) => !ignored.includes(key) && value !== undefined && value !== null && value !== '').length;
}
