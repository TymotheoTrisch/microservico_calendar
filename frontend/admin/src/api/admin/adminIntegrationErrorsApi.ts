import { httpClient } from '../httpClient';
import { adminCollectionResponseSchema, adminRecordResponseSchema } from '../../schemas/adminSchemas';
import type { AdminCollectionPage, AdminListFilters } from '../../types/admin';
import { cleanParams, throwAdminApiException } from './adminCoreApi';

export const adminIntegrationErrorsApi = {
  async integrationErrors(filters: AdminListFilters): Promise<AdminCollectionPage> {
    try {
      const response = await httpClient.get('/integration-errors', { params: cleanParams(filters) });
      return adminCollectionResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async resolveIntegrationError(errorId: string): Promise<{ id: string; resolved_at: string | null; message?: string }> {
    try {
      const response = await httpClient.post(`/integration-errors/${errorId}/resolve`);
      return adminRecordResponseSchema.parse(response.data).data as { id: string; resolved_at: string | null; message?: string };
    } catch (error) {
      throwAdminApiException(error);
    }
  },
};
