import { httpClient } from '../httpClient';
import {
  adminCollectionResponseSchema,
  adminJobDetailResponseSchema,
  adminOperationAcceptedResponseSchema,
  adminRecordResponseSchema,
} from '../../schemas/adminSchemas';
import type { AdminCollectionPage, AdminJobDetail, AdminListFilters, AdminOperationAccepted } from '../../types/admin';
import { cleanParams, throwAdminApiException } from './adminCoreApi';

export const adminJobsApi = {
  async jobs(filters: AdminListFilters): Promise<AdminCollectionPage> {
    try {
      const response = await httpClient.get('/jobs', { params: cleanParams(filters) });
      return adminCollectionResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async job(syncJobId: string): Promise<AdminJobDetail> {
    try {
      const response = await httpClient.get(`/jobs/${syncJobId}`);
      return adminJobDetailResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async reprocessJob(syncJobId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/jobs/${syncJobId}/reprocess`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async acknowledgeJob(syncJobId: string): Promise<Record<string, unknown>> {
    try {
      const response = await httpClient.post(`/jobs/${syncJobId}/acknowledge`);
      return adminRecordResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },
};
