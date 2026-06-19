import { httpClient } from '../httpClient';
import { adminCollectionResponseSchema, adminSyncStatusResponseSchema } from '../../schemas/adminSchemas';
import type { AdminCollectionPage, AdminListFilters, AdminSyncStatus } from '../../types/admin';
import { cleanParams, throwAdminApiException } from './adminCoreApi';

export const adminSyncStatusApi = {
  async syncStatus(): Promise<AdminSyncStatus> {
    try {
      const response = await httpClient.get('/sync-status');
      return adminSyncStatusResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async syncStatusAccounts(filters: AdminListFilters): Promise<AdminCollectionPage> {
    try {
      const response = await httpClient.get('/sync-status/accounts', { params: cleanParams(filters) });
      return adminCollectionResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },
};
