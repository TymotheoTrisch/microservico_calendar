import { httpClient } from '../httpClient';
import {
  adminEventDetailResponseSchema,
  adminEventTelemetryResponseSchema,
  adminEventsResponseSchema,
  adminOperationAcceptedResponseSchema,
} from '../../schemas/adminSchemas';
import type {
  AdminEventDetail,
  AdminEventListFilters,
  AdminEventTelemetry,
  AdminEventsPage,
  AdminOperationAccepted,
} from '../../types/admin';
import { cleanParams, throwAdminApiException } from './adminCoreApi';

export const adminEventsApi = {
  async events(filters: AdminEventListFilters): Promise<AdminEventsPage> {
    try {
      const response = await httpClient.get('/events', { params: cleanParams(filters) });
      return adminEventsResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async event(eventId: string): Promise<AdminEventDetail> {
    try {
      const response = await httpClient.get(`/events/${eventId}`);
      return adminEventDetailResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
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
      throwAdminApiException(error);
    }
  },

  async reprocessEvent(eventId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/events/${eventId}/reprocess`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async rehydrateEvent(eventId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/events/${eventId}/rehydrate`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async repairEventPublication(eventId: string): Promise<AdminOperationAccepted> {
    try {
      const response = await httpClient.post(`/events/${eventId}/repair-publication`);
      return adminOperationAcceptedResponseSchema.parse(response.data).data;
    } catch (error) {
      throwAdminApiException(error);
    }
  },
};
