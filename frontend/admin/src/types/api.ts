export type AdminApiMeta = {
  request_id?: string;
};

export type AdminApiEnvelope<T> = {
  data: T;
  meta: AdminApiMeta;
};

export type AdminApiError = {
  code: string;
  message: string;
  details: Record<string, unknown>;
  requestId?: string;
  status?: number;
};
