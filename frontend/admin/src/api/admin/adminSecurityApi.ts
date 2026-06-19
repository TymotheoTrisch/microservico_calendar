import { httpClient } from '../httpClient';
import {
  adminCollectionResponseSchema,
  adminJwtInspectResponseSchema,
  adminRecordResponseSchema,
  adminSecurityRoleResponseSchema,
  adminSecurityRolesResponseSchema,
  adminSecuritySessionsResponseSchema,
} from '../../schemas/adminSchemas';
import type {
  AdminCalendarAccessProfile,
  AdminCollectionPage,
  AdminJwtInspection,
  AdminListFilters,
  AdminSecurityRole,
  AdminSecuritySession,
} from '../../types/admin';
import { cleanParams, throwAdminApiException } from './adminCoreApi';

export type CalendarAccessProfileInput = {
  code: string;
  name: string;
  description?: string | null;
  enabled?: boolean;
  can_read_own: boolean;
  can_write_own: boolean;
  can_read_team: boolean;
  can_write_team: boolean;
  can_read_sector: boolean;
  can_write_sector: boolean;
  can_read_all: boolean;
  can_write_all: boolean;
};

export const adminSecurityApi = {
  async inspectJwt(token: string): Promise<AdminJwtInspection> {
    try {
      const response = await httpClient.post('/security/jwt/inspect', { token });
      return adminJwtInspectResponseSchema.parse(response.data).data as AdminJwtInspection;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async securityRoles(): Promise<AdminSecurityRole[]> {
    try {
      const response = await httpClient.get('/security/roles');
      return adminSecurityRolesResponseSchema.parse(response.data).data.items as AdminSecurityRole[];
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async calendarAccessProfiles(): Promise<AdminCalendarAccessProfile[]> {
    try {
      const response = await httpClient.get('/security/calendar-access-profiles');
      return adminCollectionResponseSchema.parse(response.data).data.items as AdminCalendarAccessProfile[];
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async createCalendarAccessProfile(input: CalendarAccessProfileInput): Promise<AdminCalendarAccessProfile> {
    try {
      const response = await httpClient.post('/security/calendar-access-profiles', input);
      return adminRecordResponseSchema.parse(response.data).data.profile as AdminCalendarAccessProfile;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async updateCalendarAccessProfile(
    id: string,
    input: CalendarAccessProfileInput,
  ): Promise<AdminCalendarAccessProfile> {
    try {
      const response = await httpClient.patch(`/security/calendar-access-profiles/${id}`, input);
      return adminRecordResponseSchema.parse(response.data).data.profile as AdminCalendarAccessProfile;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async updateSecurityRolePermissions(id: string, permissions: string[]): Promise<AdminSecurityRole> {
    try {
      const response = await httpClient.patch(`/security/roles/${id}/permissions`, { permissions });
      return adminSecurityRoleResponseSchema.parse(response.data).data as AdminSecurityRole;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async securitySessions(filters: AdminListFilters = {}): Promise<AdminCollectionPage<AdminSecuritySession>> {
    try {
      const response = await httpClient.get('/security/sessions', { params: cleanParams(filters) });
      return adminSecuritySessionsResponseSchema.parse(response.data).data as AdminCollectionPage<AdminSecuritySession>;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async revokeSecuritySession(id: string): Promise<void> {
    try {
      await httpClient.post(`/security/sessions/${id}/revoke`);
    } catch (error) {
      throwAdminApiException(error);
    }
  },
};
