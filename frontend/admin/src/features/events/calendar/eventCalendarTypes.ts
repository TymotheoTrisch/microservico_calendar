import type { AdminEventListFilters, AdminEventListItem, AdminOrganization } from '../../../types/admin';

export type EventCalendarMode = 'day' | 'week' | 'month';

export type EventCalendarViewProps = {
  filters: AdminEventListFilters;
  organization?: AdminOrganization;
  mode: EventCalendarMode;
  selectedDate: string;
  onFiltersChange: (filters: AdminEventListFilters) => void;
  onModeChange: (mode: EventCalendarMode) => void;
  onDateChange: (date: string) => void;
};

export type CalendarEvent = AdminEventListItem & {
  startDate: Date;
  endDate: Date;
};

export type PositionedCalendarEvent = {
  event: CalendarEvent;
  column: number;
  columns: number;
};

export type OrganizationOption = {
  code: string;
  name: string;
};
