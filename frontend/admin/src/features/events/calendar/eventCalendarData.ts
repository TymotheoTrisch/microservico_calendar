import { adminApi } from '../../../api/adminApi';
import type { AdminEventListFilters, AdminEventListItem, AdminEventsPage } from '../../../types/admin';
import type { CalendarEvent } from './eventCalendarTypes';

export async function loadAllCalendarEvents(filters: AdminEventListFilters): Promise<AdminEventsPage> {
  const firstPage = await adminApi.events(filters);
  const items = [...firstPage.items];
  const lastPage = firstPage.pagination.last_page;

  if (lastPage > 1) {
    const pages = await Promise.all(
      Array.from({ length: lastPage - 1 }, (_, index) => adminApi.events({ ...filters, page: index + 2 })),
    );
    pages.forEach((page) => items.push(...page.items));
  }

  return {
    ...firstPage,
    items,
    pagination: {
      ...firstPage.pagination,
      page: 1,
      per_page: items.length,
      total: items.length,
      last_page: 1,
    },
  };
}

export function toCalendarEvent(event: AdminEventListItem): CalendarEvent | null {
  const startDate = new Date(event.starts_at);
  const endDate = new Date(event.ends_at);

  if (Number.isNaN(startDate.getTime())) {
    return null;
  }

  return {
    ...event,
    startDate,
    endDate: Number.isNaN(endDate.getTime()) ? startDate : endDate,
  };
}
