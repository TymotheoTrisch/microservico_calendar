import { httpClient } from './httpClient';
import { toAdminApiException } from './apiErrors';
import {
  adminDashboardResponseSchema,
  adminCollectionResponseSchema,
  adminConsumersResponseSchema,
  adminEntraConfigurationResponseSchema,
  adminEventDetailResponseSchema,
  adminEventTelemetryResponseSchema,
  adminEventsResponseSchema,
  adminHealthResponseSchema,
  adminJwtInspectResponseSchema,
  adminJobDetailResponseSchema,
  adminOperationAcceptedResponseSchema,
  adminOrganizationResponseSchema,
  adminReconciliationActionResponseSchema,
  adminReconciliationAlertResponseSchema,
  adminReconciliationAlertsResponseSchema,
  adminReconciliationAnalyzeResponseSchema,
  adminReconciliationExecutiveSummaryResponseSchema,
  adminReconciliationFindingResponseSchema,
  adminReconciliationFindingsResponseSchema,
  adminSecurityRoleResponseSchema,
  adminSecurityRolesResponseSchema,
  adminSecuritySessionsResponseSchema,
  adminSecurityUserResponseSchema,
  adminSecurityUsersResponseSchema,
  adminSyncStatusResponseSchema,
} from '../schemas/adminSchemas';
import { loginResponseSchema, meResponseSchema } from '../schemas/authSchemas';
import type {
  AdminCollectionPage,
  AdminCalendarAccessProfile,
  AdminConsumer,
  AdminDashboard,
  AdminEntraConfiguration,
  AdminEventDetail,
  AdminEventListFilters,
  AdminEventTelemetry,
  AdminEventsPage,
  AdminHealth,
  AdminJobDetail,
  AdminJwtInspection,
  AdminListFilters,
  AdminOperationAccepted,
  AdminOrganization,
  AdminReconciliationActionResult,
  AdminReconciliationAlert,
  AdminReconciliationExecutiveSummary,
  AdminReconciliationFinding,
  AdminReconciliationPage,
  AdminReconciliationSummary,
  AdminSecurityRole,
  AdminSecuritySession,
  AdminSecurityUser,
  AdminSyncStatus,
} from '../types/admin';
import type { AdminChangePasswordInput, AdminLoginInput, AuthSession } from '../types/auth';

export const adminApi = {
  async login(input: AdminLoginInput): Promise<AuthSession> {
    try {
      const response = await httpClient.post('/auth/login', input);
      const parsed = loginResponseSchema.parse(response.data);

      return {
        token: parsed.data.token,
        expiresAt: parsed.data.expires_at,
        user: parsed.data.user,
      };
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async entraLogin(accessToken: string): Promise<AuthSession> {
    try {
      const response = await httpClient.post('/auth/entra-login', { access_token: accessToken });
      const parsed = loginResponseSchema.parse(response.data);

      return {
        token: parsed.data.token,
        expiresAt: parsed.data.expires_at,
        user: parsed.data.user,
      };
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async refresh(): Promise<AuthSession> {
    try {
      const response = await httpClient.post('/auth/refresh');
      const parsed = loginResponseSchema.parse(response.data);

      return {
        token: parsed.data.token,
        expiresAt: parsed.data.expires_at,
        user: parsed.data.user,
      };
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async logout(): Promise<void> {
    try {
      await httpClient.post('/auth/logout');
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async changePassword(input: AdminChangePasswordInput): Promise<AuthSession['user']> {
    try {
      const response = await httpClient.post('/auth/change-password', input);
      return meResponseSchema.parse(response.data).data.user;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async me(): Promise<AuthSession['user']> {
    try {
      const response = await httpClient.get('/auth/me');
      return meResponseSchema.parse(response.data).data.user;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async dashboard(): Promise<AdminDashboard> {
    try {
      const response = await httpClient.get('/dashboard');
      return adminDashboardResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async health(): Promise<AdminHealth> {
    try {
      const response = await httpClient.get('/health');
      return adminHealthResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async events(filters: AdminEventListFilters): Promise<AdminEventsPage> {
    try {
      const response = await httpClient.get('/events', { params: cleanParams(filters) });
      return adminEventsResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async event(eventId: string): Promise<AdminEventDetail> {
    try {
      const response = await httpClient.get(`/events/${eventId}`);
      return adminEventDetailResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async eventTelemetry(
    eventId: string,
    options: { include_payload?: boolean; include_audit?: boolean; include_errors?: boolean; limit?: number },
  ): Promise<AdminEventTelemetry> {
    try {
      const response = await httpClient.get(`/events/${eventId}/telemetry`, { params: cleanParams(options) });
      return adminEventTelemetryResponseSchema.parse(response.data).data as AdminEventTelemetry;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async syncStatus(): Promise<AdminSyncStatus> {
    try {
      const response = await httpClient.get('/sync-status');
      return adminSyncStatusResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async calendarAccounts(filters: AdminListFilters): Promise<AdminCollectionPage> {
    try {
      const response = await httpClient.get('/calendar-accounts', { params: cleanParams(filters) });
      return adminCollectionResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async jobs(filters: AdminListFilters): Promise<AdminCollectionPage> {
    try {
      const response = await httpClient.get('/jobs', { params: cleanParams(filters) });
      return adminCollectionResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async job(syncJobId: string): Promise<AdminJobDetail> {
    try {
      const response = await httpClient.get(`/jobs/${syncJobId}`);
      return adminJobDetailResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async reprocessJob(syncJobId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/jobs/${syncJobId}/reprocess`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async syncAccountFull(accountId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/calendar-accounts/${accountId}/sync-full`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async syncAccountIncremental(accountId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/calendar-accounts/${accountId}/sync-incremental`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async syncAccountRange(accountId: string, input: { starts_at: string; ends_at: string }): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/calendar-accounts/${accountId}/sync-range`, input);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async recoverAccount(accountId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/calendar-accounts/${accountId}/recover`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async reprocessEvent(eventId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/events/${eventId}/reprocess`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async rehydrateEvent(eventId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/events/${eventId}/rehydrate`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async repairEventPublication(eventId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/events/${eventId}/repair-publication`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async integrationErrors(filters: AdminListFilters): Promise<AdminCollectionPage> {
    try {
      const response = await httpClient.get('/integration-errors', { params: cleanParams(filters) });
      return adminCollectionResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async auditLogs(filters: AdminListFilters): Promise<AdminCollectionPage> {
    try {
      const response = await httpClient.get('/audit-logs', { params: cleanParams(filters) });
      return adminCollectionResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async consumers(filters: AdminListFilters = {}): Promise<AdminCollectionPage<AdminConsumer>> {
    try {
      const response = await httpClient.get('/consumers', { params: cleanParams(filters) });
      return adminConsumersResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async organization(filters: AdminListFilters = {}): Promise<AdminOrganization> {
    try {
      const response = await httpClient.get('/organization', { params: cleanParams(filters) });
      return adminOrganizationResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async entraConfiguration(): Promise<AdminEntraConfiguration> {
    try {
      const response = await httpClient.get('/entra-configuration');
      return adminEntraConfigurationResponseSchema.parse(response.data).data;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async inspectJwt(token: string): Promise<AdminJwtInspection> {
    try {
      const response = await httpClient.post('/security/jwt/inspect', { token });
      return adminJwtInspectResponseSchema.parse(response.data).data as AdminJwtInspection;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async updateCalendarAccountPanelAccess(
    accountId: string,
    input: {
      panel_access_enabled: boolean;
      panel_access_status: 'active' | 'disabled';
      calendar_access_profile: string | null;
      panel_access_notes?: string | null;
    },
  ): Promise<{ message?: string; account: Record<string, unknown>; admin_governance: unknown; revoked_sessions?: number }> {
    try {
      const response = await httpClient.patch(`/calendar-accounts/${accountId}/panel-access`, input);

      return {
        message: response.data.data.message,
        account: response.data.data.account,
        admin_governance: response.data.data.admin_governance,
        revoked_sessions: response.data.data.revoked_sessions,
      };
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async securityUsers(filters: AdminListFilters = {}): Promise<AdminCollectionPage<AdminSecurityUser>> {
    try {
      const response = await httpClient.get('/security/users', { params: cleanParams(filters) });
      return adminSecurityUsersResponseSchema.parse(response.data).data as AdminCollectionPage<AdminSecurityUser>;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async createSecurityUser(input: Record<string, unknown>): Promise<AdminSecurityUser> {
    try {
      const response = await httpClient.post('/security/users', input);
      return adminSecurityUserResponseSchema.parse(response.data).data as AdminSecurityUser;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async updateSecurityUser(id: string, input: Record<string, unknown>): Promise<AdminSecurityUser> {
    try {
      const response = await httpClient.patch(`/security/users/${id}`, input);
      return adminSecurityUserResponseSchema.parse(response.data).data as AdminSecurityUser;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async resetSecurityUserPassword(id: string, input: { password: string; must_change_password?: boolean }): Promise<AdminSecurityUser> {
    try {
      const response = await httpClient.post(`/security/users/${id}/reset-password`, input);
      return adminSecurityUserResponseSchema.parse(response.data).data as AdminSecurityUser;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async setSecurityUserEnabled(id: string, enabled: boolean): Promise<AdminSecurityUser> {
    try {
      const response = await httpClient.post(`/security/users/${id}/${enabled ? 'enable' : 'disable'}`);
      return adminSecurityUserResponseSchema.parse(response.data).data as AdminSecurityUser;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async securityRoles(): Promise<AdminSecurityRole[]> {
    try {
      const response = await httpClient.get('/security/roles');
      return adminSecurityRolesResponseSchema.parse(response.data).data.items as AdminSecurityRole[];
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async calendarAccessProfiles(): Promise<AdminCalendarAccessProfile[]> {
    try {
      const response = await httpClient.get('/security/calendar-access-profiles');
      return adminCollectionResponseSchema.parse(response.data).data.items as AdminCalendarAccessProfile[];
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async updateSecurityRolePermissions(id: string, permissions: string[]): Promise<AdminSecurityRole> {
    try {
      const response = await httpClient.patch(`/security/roles/${id}/permissions`, { permissions });
      return adminSecurityRoleResponseSchema.parse(response.data).data as AdminSecurityRole;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async securitySessions(): Promise<AdminSecuritySession[]> {
    try {
      const response = await httpClient.get('/security/sessions');
      return adminSecuritySessionsResponseSchema.parse(response.data).data.items as AdminSecuritySession[];
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async revokeSecuritySession(id: string): Promise<void> {
    try {
      await httpClient.post(`/security/sessions/${id}/revoke`);
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async reconciliationFindings(filters: AdminListFilters): Promise<AdminReconciliationPage> {
    try {
      const response = await httpClient.get('/reconciliation/findings', { params: cleanParams(filters) });
      return adminReconciliationFindingsResponseSchema.parse(response.data).data as AdminReconciliationPage;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async reconciliationSummary(): Promise<AdminReconciliationExecutiveSummary> {
    try {
      const response = await httpClient.get('/reconciliation/summary');
      return adminReconciliationExecutiveSummaryResponseSchema.parse(response.data).data as AdminReconciliationExecutiveSummary;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async reconciliationAlerts(filters: AdminListFilters = { status: 'open', per_page: 25 }): Promise<AdminReconciliationAlert[]> {
    try {
      const response = await httpClient.get('/reconciliation/alerts', { params: cleanParams(filters) });
      return adminReconciliationAlertsResponseSchema.parse(response.data).data.items as AdminReconciliationAlert[];
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async acknowledgeReconciliationAlert(id: string): Promise<AdminReconciliationAlert> {
    try {
      const response = await httpClient.post(`/reconciliation/alerts/${id}/acknowledge`);
      return adminReconciliationAlertResponseSchema.parse(response.data).data as AdminReconciliationAlert;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async reconciliationFinding(id: string): Promise<AdminReconciliationFinding> {
    try {
      const response = await httpClient.get(`/reconciliation/findings/${id}`);
      return adminReconciliationFindingResponseSchema.parse(response.data).data as AdminReconciliationFinding;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async analyzeReconciliationEvent(eventId: string): Promise<AdminReconciliationSummary> {
    try {
      const response = await httpClient.post(`/reconciliation/events/${eventId}/analyze`);
      const parsed = adminReconciliationAnalyzeResponseSchema.parse(response.data).data;
      return {
        findings: parsed.findings as AdminReconciliationFinding[],
        summary: parsed.summary as AdminReconciliationSummary['summary'],
      };
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async runReconciliationAction(findingId: string): Promise<AdminReconciliationActionResult> {
    try {
      const response = await httpClient.post(`/reconciliation/findings/${findingId}/run-action`);
      return adminReconciliationActionResponseSchema.parse(response.data).data as AdminReconciliationActionResult;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },

  async ignoreReconciliationFinding(findingId: string, reason?: string): Promise<AdminReconciliationFinding> {
    try {
      const response = await httpClient.post(`/reconciliation/findings/${findingId}/ignore`, { reason });
      return adminReconciliationFindingResponseSchema.parse(response.data).data as AdminReconciliationFinding;
    } catch (error) {
      throw toAdminApiException(error);
    }
  },
};

function cleanParams(params: Record<string, unknown>): Record<string, unknown> {
  return Object.fromEntries(
    Object.entries(params).filter(([, value]) => value !== undefined && value !== null && value !== ''),
  );
}
