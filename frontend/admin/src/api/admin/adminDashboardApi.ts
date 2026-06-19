import { httpClient } from '../httpClient';
import { adminDashboardResponseSchema, adminHealthResponseSchema } from '../../schemas/adminSchemas';
import type { AdminDashboard, AdminHealth } from '../../types/admin';
import { throwAdminApiException } from './adminCoreApi';

export const adminDashboardApi = {
  async dashboard(): Promise<AdminDashboard> {
    try {
      const response = await httpClient.get('/dashboard');
      return adminDashboardResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async health(): Promise<AdminHealth> {
    try {
      const response = await httpClient.get('/health');
      return adminHealthResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },
};
