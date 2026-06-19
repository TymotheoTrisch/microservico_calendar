import { toAdminApiException } from '../apiErrors';

export function cleanParams(params: Record<string, unknown>): Record<string, unknown> {
  return Object.fromEntries(
    Object.entries(params).filter(([, value]) => value !== undefined && value !== null && value !== ''),
  );
}

export function throwAdminApiException(error: unknown): never {
  throw toAdminApiException(error);
}
