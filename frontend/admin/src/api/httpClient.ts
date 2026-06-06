import axios, { AxiosError } from 'axios';
import { ZodError } from 'zod';
import { clearSession, getStoredSession, storeSession } from '../auth/authStorage';
import type { AdminApiError } from '../types/api';
import { loginResponseSchema } from '../schemas/authSchemas';

const baseURL = import.meta.env.VITE_ADMIN_API_BASE_URL ?? 'http://localhost:48080/api/admin';

export const httpClient = axios.create({
  baseURL,
  timeout: 10000,
  headers: {
    Accept: 'application/json',
  },
});

httpClient.interceptors.request.use((config) => {
  const token = getStoredSession()?.token;

  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }

  return config;
});

let refreshPromise: Promise<string | null> | null = null;

httpClient.interceptors.response.use(
  (response) => response,
  async (error) => {
    if (error instanceof AxiosError && error.response?.status === 403 && error.response.data?.error?.code === 'PASSWORD_CHANGE_REQUIRED') {
      window.location.assign('/admin/change-password');
      throw error;
    }

    if (!(error instanceof AxiosError) || error.response?.status !== 401 || isAuthenticationEndpoint(error.config?.url)) {
      throw error;
    }

    const originalRequest = error.config as typeof error.config & { _adminRefreshRetried?: boolean };

    if (originalRequest._adminRefreshRetried) {
      clearSession();
      throw error;
    }

    originalRequest._adminRefreshRetried = true;
    refreshPromise ??= refreshStoredSession();

    try {
      const token = await refreshPromise;
      refreshPromise = null;

      if (!token) {
        clearSession();
        window.location.assign('/admin/login?expired=1');
        throw error;
      }

      originalRequest.headers.Authorization = `Bearer ${token}`;
      return httpClient(originalRequest);
    } catch (refreshError) {
      refreshPromise = null;
      clearSession();
      window.location.assign('/admin/login?expired=1');
      throw refreshError;
    }
  },
);

async function refreshStoredSession(): Promise<string | null> {
  const session = getStoredSession();

  if (!session?.token) {
    return null;
  }

  const response = await axios.post(`${baseURL}/auth/refresh`, undefined, {
    headers: {
      Accept: 'application/json',
      Authorization: `Bearer ${session.token}`,
    },
  });
  const parsed = loginResponseSchema.parse(response.data);
  const nextSession = {
    token: parsed.data.token,
    expiresAt: parsed.data.expires_at,
    user: parsed.data.user,
  };

  storeSession(nextSession);

  return nextSession.token;
}

function isAuthenticationEndpoint(url?: string): boolean {
  return url === '/auth/login'
    || url === '/auth/entra-login'
    || url === '/auth/refresh';
}

export function normalizeApiError(error: unknown): AdminApiError {
  if (error instanceof AxiosError && error.response?.data?.error) {
    return {
      code: error.response.data.error.code ?? 'admin.unknown_error',
      message: error.response.data.error.message ?? 'Erro administrativo inesperado.',
      details: error.response.data.error.details ?? {},
      requestId: error.response.data.meta?.request_id,
      status: error.response.status,
    };
  }

  if (error instanceof ZodError) {
    const firstIssue = error.issues[0];
    const path = firstIssue?.path.length ? firstIssue.path.join('.') : 'raiz';

    return {
      code: 'admin.invalid_api_contract',
      message: `A Admin API respondeu em um formato inesperado no campo ${path}.`,
      details: {
        issues: error.issues,
      },
    };
  }

  return {
    code: 'admin.network_error',
    message: 'Nao foi possivel comunicar com a Admin API.',
    details: {},
  };
}
