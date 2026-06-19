import type { AdminListFilters } from '../../types/admin';

export const defaultReconciliationFilters: AdminListFilters = { page: 1, per_page: 25, status: 'open' };

export const knownFindingCodes = [
  'missing_graph_link',
  'link_deleted_with_active_event',
  'completed_job_without_graph_link',
  'failed_operation',
  'retrying_too_long',
  'pending_too_long',
  'processing_stale',
  'graph_payload_limited',
  'external_event_incomplete',
  'graph_event_without_publication_job',
  'event_soft_deleted_but_link_active',
  'delete_pending_too_long',
  'organization_unresolved',
  'timezone_unmapped',
  'sync_checkpoint_missing',
  'sync_checkpoint_expired',
  'incremental_sync_failed',
  'graph_auth_failed',
  'graph_throttled',
  'last_sync_failed',
] as const;
