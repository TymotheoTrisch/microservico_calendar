import axios, { AxiosError } from 'axios';
import { getStoredSession } from '../auth/authStorage';
import type { AdminApiError } from '../types/api';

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

  return {
    code: 'admin.network_error',
    message: 'Nao foi possivel comunicar com a Admin API.',
    details: {},
  };
}
