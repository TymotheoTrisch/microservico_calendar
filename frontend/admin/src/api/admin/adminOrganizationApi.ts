import { httpClient } from '../httpClient';
import { adminEntraConfigurationResponseSchema, adminOrganizationResponseSchema } from '../../schemas/adminSchemas';
import type { AdminEntraConfiguration, AdminListFilters, AdminOrganization } from '../../types/admin';
import { cleanParams, throwAdminApiException } from './adminCoreApi';

export const adminOrganizationApi = {
  async organization(filters: AdminListFilters = {}): Promise<AdminOrganization> {
    try {
      const response = await httpClient.get('/organization', { params: cleanParams(filters) });
      return adminOrganizationResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async entraConfiguration(): Promise<AdminEntraConfiguration> {
    try {
      const response = await httpClient.get('/entra-configuration');
      return adminEntraConfigurationResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },
};
