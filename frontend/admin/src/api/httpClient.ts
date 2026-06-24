import axios, { AxiosError } from 'axios';
import { ZodError } from 'zod';
import { clearAdminSession, refreshAdminSession } from '../auth/adminSessionManager';
import type { AdminApiError } from '../types/api';
import { loginResponseSchema } from '../schemas/authSchemas';

const baseURL = import.meta.env.VITE_ADMIN_API_BASE_URL ?? 'http://localhost:48080/api/admin';
const timeoutMs = Number(import.meta.env.VITE_ADMIN_API_TIMEOUT_MS ?? '30000');

export type RequestMetric = {
  method: string;
  url: string;
  status: number;
  durationMs: number;
};

type TimedRequestConfig = { _startedAt?: number; method?: string; url?: string };

export const httpClient = axios.create({
  baseURL,
  timeout: Number.isFinite(timeoutMs) && timeoutMs > 0 ? timeoutMs : 30000,
  withCredentials: true,
  headers: {
    Accept: 'application/json',
  },
});

httpClient.interceptors.request.use((config) => {
  (config as TimedRequestConfig)._startedAt = performance.now();

  return config;
});

httpClient.interceptors.response.use(
  (response) => {
    emitRequestMetric(response.config as TimedRequestConfig, response.status);
    return response;
  },
  async (error) => {
    if (error instanceof AxiosError && error.config) {
      emitRequestMetric(error.config as TimedRequestConfig, error.response?.status ?? 0);
    }
    if (error instanceof AxiosError && error.response?.status === 403 && error.response.data?.error?.code === 'PASSWORD_CHANGE_REQUIRED') {
      window.location.assign('/admin/change-password');
      throw error;
    }

    if (!(error instanceof AxiosError) || error.response?.status !== 401 || isAuthenticationEndpoint(error.config?.url)) {
      throw error;
    }

    const originalRequest = error.config as typeof error.config & { _adminRefreshRetried?: boolean };

    if (originalRequest._adminRefreshRetried) {
      clearAdminSession();
      throw error;
    }

    originalRequest._adminRefreshRetried = true;

    try {
      const nextSession = await refreshStoredSession();

      if (!nextSession) {
        clearAdminSession();
        window.location.assign('/admin/login?expired=1');
        throw error;
      }

      return httpClient(originalRequest);
    } catch (refreshError) {
      clearAdminSession();
      window.location.assign('/admin/login?expired=1');
      throw refreshError;
    }
  },
);

function emitRequestMetric(config: TimedRequestConfig, status: number) {
  if (typeof window === 'undefined' || config._startedAt === undefined) return;

  window.dispatchEvent(new CustomEvent<RequestMetric>('admin-api-metric', {
    detail: {
      method: String(config.method ?? 'GET').toUpperCase(),
      url: String(config.url ?? ''),
      status,
      durationMs: Math.round(performance.now() - config._startedAt),
    },
  }));
}

async function refreshStoredSession() {
  return refreshAdminSession(async () => {
    const headers: Record<string, string> = {
      Accept: 'application/json',
    };

    const response = await axios.post(`${baseURL}/auth/refresh`, undefined, {
      timeout: Number.isFinite(timeoutMs) && timeoutMs > 0 ? timeoutMs : 30000,
      headers,
      withCredentials: true,
    });
    const parsed = loginResponseSchema.parse(response.data);

    return {
      token: parsed.data.token ?? null,
      expiresAt: parsed.data.expires_at,
      user: parsed.data.user,
    };
  });
}

function isAuthenticationEndpoint(url?: string): boolean {
  return url === '/auth/login'
    || url === '/auth/entra-login'
    || url === '/auth/me'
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
