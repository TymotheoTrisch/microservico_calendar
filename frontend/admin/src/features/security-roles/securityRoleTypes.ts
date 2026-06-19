import type { AdminCalendarAccessProfile } from '../../types/admin';

export type CalendarProfileFormInput = {
  code: string;
  name: string;
  description?: string | null;
  enabled: boolean;
  can_read_own: boolean;
  can_write_own: boolean;
  can_read_team: boolean;
  can_write_team: boolean;
  can_read_sector: boolean;
  can_write_sector: boolean;
  can_read_all: boolean;
  can_write_all: boolean;
};

export type SecurityRoleDialogState =
  | { mode: 'create'; profile: AdminCalendarAccessProfile }
  | { mode: 'edit'; profile: AdminCalendarAccessProfile };

export type SecurityRoleFilters = {
  status: string;
  scope: string;
};
