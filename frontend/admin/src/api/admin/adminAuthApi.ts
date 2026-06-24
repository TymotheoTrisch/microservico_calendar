import { httpClient } from '../httpClient';
import { loginResponseSchema, meResponseSchema } from '../../schemas/authSchemas';
import type { AdminChangePasswordInput, AdminLoginInput, AuthSession } from '../../types/auth';
import { throwAdminApiException } from './adminCoreApi';

export const adminAuthApi = {
  async login(input: AdminLoginInput): Promise<AuthSession> {
    try {
      const response = await httpClient.post('/auth/login', input);
      const parsed = loginResponseSchema.parse(response.data);

      return {
        token: parsed.data.token ?? null,
        expiresAt: parsed.data.expires_at,
        user: parsed.data.user,
      };
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async entraLogin(accessToken: string): Promise<AuthSession> {
    try {
      const response = await httpClient.post('/auth/entra-login', { access_token: accessToken });
      const parsed = loginResponseSchema.parse(response.data);

      return {
        token: parsed.data.token ?? null,
        expiresAt: parsed.data.expires_at,
        user: parsed.data.user,
      };
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async refresh(): Promise<AuthSession> {
    try {
      const response = await httpClient.post('/auth/refresh');
      const parsed = loginResponseSchema.parse(response.data);

      return {
        token: parsed.data.token ?? null,
        expiresAt: parsed.data.expires_at,
        user: parsed.data.user,
      };
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async logout(): Promise<void> {
    try {
      await httpClient.post('/auth/logout');
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async changePassword(input: AdminChangePasswordInput): Promise<AuthSession['user']> {
    try {
      const response = await httpClient.post('/auth/change-password', input);
      return meResponseSchema.parse(response.data).data.user;
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async resumeSession(): Promise<AuthSession> {
    try {
      const response = await httpClient.get('/auth/me');
      const parsed = meResponseSchema.parse(response.data);

      if (!parsed.data.expires_at) {
        throw new Error('A Admin API nao retornou a expiracao da sessao atual.');
      }

      return {
        token: null,
        expiresAt: parsed.data.expires_at,
        user: parsed.data.user,
      };
    } catch (error) {
      throwAdminApiException(error);
    }
  },

  async me(): Promise<AuthSession['user']> {
    try {
      const response = await httpClient.get('/auth/me');
      return meResponseSchema.parse(response.data).data.user;
    } catch (error) {
      throwAdminApiException(error);
    }
  },
};
