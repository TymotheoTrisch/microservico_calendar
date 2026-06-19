import { httpClient } from '../httpClient';
import {
  adminCollectionResponseSchema,
  adminOperationAcceptedResponseSchema,
  adminRecordResponseSchema,
} from '../../schemas/adminSchemas';
import type { AdminCollectionPage, AdminListFilters, AdminOperationAccepted } from '../../types/admin';
import { cleanParams, throwAdminApiException } from './adminCoreApi';

export const adminCalendarAccountsApi = {
  async calendarAccounts(filters: AdminListFilters): Promise<AdminCollectionPage> {
    try {
      const response = await httpClient.get('/calendar-accounts', {
        params: cleanParams({
          include_governance: false,
          include_panel_access: false,
          ...filters,
        }),
      });
      return adminCollectionResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async calendarAccountOptions(filters: AdminListFilters = {}): Promise<AdminCollectionPage> {
    try {
      const response = await httpClient.get('/calendar-accounts/options', { params: cleanParams({ per_page: 100, ...filters }) });
      return adminCollectionResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async createCalendarAccount(input: {
    owner_email: string;
    sync_enabled: boolean;
    panel_access_enabled: boolean;
    calendar_access_profile: string;
    panel_access_notes?: string | null;
  }): Promise<{ message?: string; account: Record<string, unknown>; initial_sync: AdminOperationAccepted }> {
    try {
      const response = await httpClient.post('/calendar-accounts', input);
      const data = adminRecordResponseSchema.parse(response.data).data;

      return {
        message: data.message as string | undefined,
        account: data.account as Record<string, unknown>,
        initial_sync: data.initial_sync as AdminOperationAccepted,
      };
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async syncAccountFull(accountId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/calendar-accounts/${accountId}/sync-full`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async syncAccountIncremental(accountId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/calendar-accounts/${accountId}/sync-incremental`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async syncAccountRange(accountId: string, input: { starts_at: string; ends_at: string }): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/calendar-accounts/${accountId}/sync-range`, input);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async recoverAccount(accountId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/calendar-accounts/${accountId}/recover`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async updateCalendarAccountRegistration(
    accountId: string,
    input: {
      sync_enabled: boolean;
      panel_access_enabled: boolean;
      calendar_access_profile: string;
      panel_access_notes?: string | null;
    },
  ): Promise<{ message?: string; account: Record<string, unknown>; admin_governance: unknown; revoked_sessions?: number }> {
    try {
      const response = await httpClient.patch(`/calendar-accounts/${accountId}`, input);

      return {
        message: response.data.data.message,
        account: response.data.data.account,
        admin_governance: response.data.data.admin_governance,
        revoked_sessions: response.data.data.revoked_sessions,
      };
    } catch (error) {
      throwAdminApiException(error);
    }
  },
};
