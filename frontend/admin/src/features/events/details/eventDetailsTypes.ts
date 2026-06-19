export type EventAction = 'reprocess' | 'rehydrate' | 'repair';

export type TechnicalTab = 'identifiers' | 'event' | 'diagnostics' | 'publication';

export type TelemetryOptions = {
  include_payload: boolean;
  include_audit: boolean;
  include_errors: boolean;
  limit: number;
};
