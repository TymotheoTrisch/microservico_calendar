import { httpClient } from '../httpClient';
import { adminCollectionResponseSchema, adminRecordResponseSchema } from '../../schemas/adminSchemas';
import type { AdminCollectionPage, AdminListFilters } from '../../types/admin';
import { cleanParams, throwAdminApiException } from './adminCoreApi';

export const adminAuditApi = {
  async auditLogs(filters: AdminListFilters): Promise<AdminCollectionPage> {
    try {
      const response = await httpClient.get('/audit-logs', { params: cleanParams(filters) });
      return adminCollectionResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async auditLog(auditLogId: string): Promise<Record<string, unknown>> {
    try {
      const response = await httpClient.get(`/audit-logs/${auditLogId}`);
      return adminRecordResponseSchema.parse(response.data).data as Record<string, unknown>;
    } catch (error) {
      throwAdminApiException(error);
    }
  },
};
