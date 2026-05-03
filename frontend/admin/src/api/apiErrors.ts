import { normalizeApiError } from './httpClient';

export class AdminApiException extends Error {
  constructor(
    message: string,
    public readonly code: string,
    public readonly requestId?: string,
    public readonly status?: number,
  ) {
    super(message);
  }
}

export function toAdminApiException(error: unknown): AdminApiException {
  const normalized = normalizeApiError(error);

  return new AdminApiException(
    normalized.message,
    normalized.code,
    normalized.requestId,
    normalized.status,
  );
}
