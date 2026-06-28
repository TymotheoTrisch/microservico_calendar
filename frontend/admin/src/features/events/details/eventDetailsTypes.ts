export type EventAction = 'reprocess' | 'rehydrate' | 'repair';

export type TechnicalTab = 'identifiers' | 'event' | 'event_json' | 'diagnostics' | 'publication';

export type TelemetryOptions = {
  include_payload: boolean;
  include_audit: boolean;
  include_errors: boolean;
  limit: number;
};
