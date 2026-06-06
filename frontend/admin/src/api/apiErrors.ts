import { normalizeApiError } from './httpClient';

export class AdminApiException extends Error {
  constructor(
    message: string,
    public readonly code: string,
    public readonly requestId?: string,
    public readonly status?: number,
    public readonly details: Record<string, unknown> = {},
  ) {
    super(message);
  }
}

export function toAdminApiException(error: unknown): AdminApiException {
  const normalized = normalizeApiError(error);

  return new AdminApiException(
    messageWithValidationDetails(normalized.message, normalized.details),
    normalized.code,
    normalized.requestId,
    normalized.status,
    normalized.details,
  );
}

function messageWithValidationDetails(message: string, details: Record<string, unknown>): string {
  const firstEntry = Object.entries(details)[0];

  if (!firstEntry) {
    return message;
  }

  const [field, value] = firstEntry;
  const firstMessage = Array.isArray(value) ? value[0] : value;

  if (typeof firstMessage !== 'string' || firstMessage.trim() === '') {
    return message;
  }

  return `${message} ${field}: ${firstMessage}`;
}
