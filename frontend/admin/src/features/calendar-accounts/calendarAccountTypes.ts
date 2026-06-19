import type { AdminCalendarAccessProfile, AdminCollectionPage, AdminListFilters } from '../../types/admin';

export type CalendarAccountItem = AdminCollectionPage['items'][number];

export type CalendarAccountOption = {
  email: string;
};

export type CreateCalendarAccountInput = {
  owner_email: string;
  sync_enabled: boolean;
  panel_access_enabled: boolean;
  calendar_access_profile: string;
  panel_access_notes: string | null;
};

export type CalendarAccountActionType = 'full' | 'incremental' | 'recover';

export type CalendarAccountRangeInput = {
  starts_at: string;
  ends_at: string;
};

export type CalendarAccountsFiltersValue = AdminListFilters;

export type CalendarAccessProfileOption = AdminCalendarAccessProfile;
