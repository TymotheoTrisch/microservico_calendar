import { httpClient } from '../httpClient';
import { adminCollectionResponseSchema, adminConsumersResponseSchema, adminRecordResponseSchema } from '../../schemas/adminSchemas';
import type { AdminCollectionPage, AdminConsumer, AdminConsumerCredential, AdminListFilters } from '../../types/admin';
import { cleanParams, throwAdminApiException } from './adminCoreApi';

export const adminConsumersApi = {
  async consumers(filters: AdminListFilters = {}): Promise<AdminCollectionPage<AdminConsumer>> {
    try {
      const response = await httpClient.get('/consumers', { params: cleanParams(filters) });
      return adminConsumersResponseSchema.parse(response.data).data as AdminCollectionPage<AdminConsumer>;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async updateConsumer(
    consumerId: string,
    input: {
      display_name: string;
      entra_app_id: string;
      source_system: string;
      enabled: boolean;
      allow_all_accounts: boolean;
      description?: string | null;
      scopes: string[];
      operations: string[];
      grants: Array<{ grant_type: string; grant_value: string }>;
    },
  ): Promise<AdminConsumer> {
    try {
      const response = await httpClient.patch(`/consumers/${consumerId}`, input);
      return adminRecordResponseSchema.parse(response.data).data.consumer as AdminConsumer;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async createConsumer(input: {
    consumer_id: string;
    display_name: string;
    entra_app_id?: string | null;
    source_system: string;
    enabled: boolean;
    allow_all_accounts: boolean;
    description?: string | null;
    scopes: string[];
    operations: string[];
    grants: Array<{ grant_type: string; grant_value: string }>;
  }): Promise<AdminConsumer> {
    try {
      const response = await httpClient.post('/consumers', input);
      return adminRecordResponseSchema.parse(response.data).data.consumer as AdminConsumer;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async consumerCredentials(consumerId: string): Promise<AdminConsumerCredential[]> {
    try {
      const response = await httpClient.get(`/consumers/${consumerId}/credentials`);
      return adminCollectionResponseSchema.parse(response.data).data.items as AdminConsumerCredential[];
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async createConsumerCredential(
    consumerId: string,
    input: { name?: string | null; expires_at?: string | null },
  ): Promise<{ credential: AdminConsumerCredential; client_secret: string; warning: string }> {
    try {
      const response = await httpClient.post(`/consumers/${consumerId}/credentials`, input);
      const data = adminRecordResponseSchema.parse(response.data).data;

      return data as { credential: AdminConsumerCredential; client_secret: string; warning: string };
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async revokeConsumerCredential(consumerId: string, credentialId: string, reason?: string): Promise<AdminConsumerCredential> {
    try {
      const response = await httpClient.post(`/consumers/${consumerId}/credentials/${credentialId}/revoke`, { reason });
      return adminRecordResponseSchema.parse(response.data).data.credential as AdminConsumerCredential;
    } catch (error) {
      throwAdminApiException(error);
    }
  },
};
