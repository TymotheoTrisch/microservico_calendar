import { httpClient } from './httpClient';
import { toAdminApiException } from './apiErrors';
import { adminDashboardResponseSchema, adminHealthResponseSchema } from '../schemas/adminSchemas';
import { loginResponseSchema, meResponseSchema } from '../schemas/authSchemas';
import type { AdminDashboard, AdminHealth } from '../types/admin';
import type { AdminLoginInput, AuthSession } from '../types/auth';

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

  async logout(): Promise<void> {
    try {
      await httpClient.post('/auth/logout');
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
};
