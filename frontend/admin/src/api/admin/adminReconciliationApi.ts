import { httpClient } from '../httpClient';
import {
  adminReconciliationActionResponseSchema,
  adminReconciliationAlertResponseSchema,
  adminReconciliationAlertsResponseSchema,
  adminReconciliationAnalyzeResponseSchema,
  adminReconciliationExecutiveSummaryResponseSchema,
  adminReconciliationFindingResponseSchema,
  adminReconciliationFindingsResponseSchema,
} from '../../schemas/adminSchemas';
import type {
  AdminListFilters,
  AdminReconciliationActionResult,
  AdminReconciliationAlert,
  AdminReconciliationExecutiveSummary,
  AdminReconciliationFinding,
  AdminReconciliationPage,
  AdminReconciliationSummary,
} from '../../types/admin';
import { cleanParams, throwAdminApiException } from './adminCoreApi';

export const adminReconciliationApi = {
  async reconciliationFindings(filters: AdminListFilters): Promise<AdminReconciliationPage> {
    try {
      const response = await httpClient.get('/reconciliation/findings', { params: cleanParams(filters) });
      return adminReconciliationFindingsResponseSchema.parse(response.data).data as AdminReconciliationPage;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async reconciliationSummary(): Promise<AdminReconciliationExecutiveSummary> {
    try {
      const response = await httpClient.get('/reconciliation/summary');
      return adminReconciliationExecutiveSummaryResponseSchema.parse(response.data).data as AdminReconciliationExecutiveSummary;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async reconciliationAlerts(filters: AdminListFilters = { status: 'open', per_page: 25 }): Promise<AdminReconciliationAlert[]> {
    try {
      const response = await httpClient.get('/reconciliation/alerts', { params: cleanParams(filters) });
      return adminReconciliationAlertsResponseSchema.parse(response.data).data.items as AdminReconciliationAlert[];
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async acknowledgeReconciliationAlert(id: string): Promise<AdminReconciliationAlert> {
    try {
      const response = await httpClient.post(`/reconciliation/alerts/${id}/acknowledge`);
      return adminReconciliationAlertResponseSchema.parse(response.data).data as AdminReconciliationAlert;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async reconciliationFinding(id: string): Promise<AdminReconciliationFinding> {
    try {
      const response = await httpClient.get(`/reconciliation/findings/${id}`);
      return adminReconciliationFindingResponseSchema.parse(response.data).data as AdminReconciliationFinding;
    } catch (error) {
      throwAdminApiException(error);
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
      throwAdminApiException(error);
    }
  },

  async runReconciliationAction(findingId: string): Promise<AdminReconciliationActionResult> {
    try {
      const response = await httpClient.post(`/reconciliation/findings/${findingId}/run-action`);
      return adminReconciliationActionResponseSchema.parse(response.data).data as AdminReconciliationActionResult;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async ignoreReconciliationFinding(findingId: string, reason?: string): Promise<AdminReconciliationFinding> {
    try {
      const response = await httpClient.post(`/reconciliation/findings/${findingId}/ignore`, { reason });
      return adminReconciliationFindingResponseSchema.parse(response.data).data as AdminReconciliationFinding;
    } catch (error) {
      throwAdminApiException(error);
    }
  },
};
