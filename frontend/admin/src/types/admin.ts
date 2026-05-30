export type AdminDashboard = {
  status: 'operational' | 'attention' | string;
  status_reasons?: Array<{
    code: string;
    message: string;
  }>;
  metrics: {
    events_monitored: number;
    jobs_pending: number;
    jobs_failed: number;
    graph_accounts: number;
    last_sync_at: string | null;
  };
  reconciliation?: {
    total_open: number;
    total_critical: number;
    open_alerts: number;
    scheduler_enabled: boolean;
    scheduler_interval_minutes?: number;
    auto_repair_enabled: boolean;
    auto_repair_policy?: string;
  };
};

export type AdminHealthCheck = {
  name: string;
  status: string;
  details: Record<string, unknown>;
};

export type AdminHealth = {
  status: string;
  environment: string;
  version: string;
  server_time: string;
  server_time_utc?: string;
  application_timezone?: string;
  display_timezone?: string;
  checks: AdminHealthCheck[];
};

export type AdminEventListFilters = {
  owner_email?: string;
  source_system?: string;
  status?: string;
  publication_state?: string;
  operation_state?: string;
  team_code?: string;
  sector_code?: string;
  starts_at_from?: string;
  starts_at_to?: string;
  search?: string;
  include_deleted?: boolean;
  page?: number;
  per_page?: number;
  sort?: 'starts_at' | 'updated_at' | 'created_at' | 'owner_email' | 'title';
  direction?: 'asc' | 'desc';
};

export type AdminEventListItem = {
  id: string;
  owner_email: string | null;
  calendar_account_id: string | null;
  source_system: string;
  event_type: string;
  title: string;
  starts_at: string;
  ends_at: string;
  timezone: string;
  status: string;
  deleted_at: string | null;
  team_code: string | null;
  team_name: string | null;
  sector_code: string | null;
  sector_name: string | null;
  publication: Record<string, unknown> | null;
  publication_diagnostics: {
    state: string | null;
    operation_state: string | null;
    operation_type: string | null;
    error_code: string | null;
    retryable: boolean | null;
    flags: string[];
  };
};

export type AdminEventsPage = {
  items: AdminEventListItem[];
  pagination: {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
};

export type AdminEventDetail = {
  event: AdminEventListItem & Record<string, unknown>;
  publication: Record<string, unknown> | null;
  publication_diagnostics: Record<string, unknown> | null;
  event_link: Record<string, unknown> | null;
  latest_sync_job: Record<string, unknown> | null;
  latest_integration_error: Record<string, unknown> | null;
  latest_audit_log: Record<string, unknown> | null;
  summary: {
    current_state: string | null;
    has_active_graph_link: boolean;
    has_pending_operation: boolean;
    has_failed_operation: boolean;
    recommended_action: string;
  };
};

export type AdminEventTelemetry = {
  event: Record<string, unknown>;
  publication: Record<string, unknown> | null;
  publication_diagnostics: Record<string, unknown> | null;
  event_link: Record<string, unknown> | null;
  sync_jobs: Record<string, unknown>[];
  integration_errors: Record<string, unknown>[];
  audit_logs: Record<string, unknown>[];
  timeline: Array<{
    timestamp: string;
    type: string;
    severity: 'info' | 'warning' | 'error' | string;
    title: string;
    description: string;
    reference_id: string;
    metadata: Record<string, unknown>;
  }>;
  summary: AdminEventDetail['summary'];
  reconciliation?: AdminReconciliationSummary;
};

export type AdminListFilters = {
  page?: number;
  per_page?: number;
  search?: string;
  owner_email?: string;
  source_system?: string;
  provider?: string;
  team_code?: string;
  sector_code?: string;
  organization_resolution_status?: string;
  calendar_account_id?: string;
  consumer_id?: string;
  status?: string;
  email?: string;
  role?: string;
  job_type?: string;
  operation_type?: string;
  entity_type?: string;
  entity_id?: string;
  error_code?: string;
  severity?: string;
  finding_code?: string;
  recommended_action?: string;
  calendar_event_id?: string;
  request_id?: string;
  correlation_id?: string;
  retryable?: boolean;
  include_deleted?: boolean;
  only_auto_repairable?: boolean;
  manual_review_only?: boolean;
};

export type AdminCollectionPage<T = Record<string, unknown>> = {
  items: T[];
  pagination?: {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
};

export type AdminSyncStatus = Record<string, unknown>;
export type AdminConsumer = Record<string, unknown>;
export type AdminOrganization = Record<string, unknown>;
export type AdminEntraConfiguration = Record<string, unknown>;
export type AdminJwtInspection = Record<string, unknown>;

export type AdminSecurityUser = {
  id: string;
  email: string;
  name: string;
  status: 'active' | 'disabled' | string;
  roles: string[];
  permissions: string[];
  entra_object_id: string | null;
  entra_tenant_id: string | null;
  calendar_account_id: string | null;
  calendar_account: {
    id: string;
    owner_email: string;
    provider: string;
    source_system: string;
    team_code: string | null;
    team_name: string | null;
    sector_code: string | null;
    sector_name: string | null;
  } | null;
  calendar_access_profile: AdminCalendarAccessProfile | null;
  calendar_access_permissions: string[];
  calendar_access_explanation: string;
  has_local_password: boolean;
  must_change_password: boolean;
  last_login_at: string | null;
  password_changed_at: string | null;
  failed_login_attempts: number;
  locked_until: string | null;
  disabled_at: string | null;
  created_at: string | null;
  updated_at: string | null;
};

export type AdminCalendarAccessProfile = {
  id?: string;
  code: string;
  name: string;
  description?: string;
  can_read_own?: boolean;
  can_write_own?: boolean;
  can_read_team?: boolean;
  can_write_team?: boolean;
  can_read_sector?: boolean;
  can_write_sector?: boolean;
  can_read_all?: boolean;
  can_write_all?: boolean;
};

export type AdminSecurityRole = {
  id: string;
  name: string;
  display_name: string;
  description: string;
  permissions: string[];
};

export type AdminSecuritySession = {
  id: string;
  user_id: string;
  user_email: string | null;
  is_current: boolean;
  issued_at: string | null;
  expires_at: string | null;
  revoked_at: string | null;
  last_seen_at: string | null;
  ip_address: string | null;
  user_agent: string | null;
  created_at: string | null;
};

export type AdminOperationAccepted = {
  sync_job_id: string | null;
  operation: string;
  status: string;
  account_id?: string;
  event_id?: string;
  owner_email?: string | null;
  next_step?: string;
  error_code?: string;
  active_sync_jobs_marked_failed?: number;
};

export type AdminJobDetail = {
  job: Record<string, unknown>;
  related_event: Record<string, unknown> | null;
  related_account: Record<string, unknown> | null;
  integration_errors: Record<string, unknown>[];
  audit_logs: Record<string, unknown>[];
  timeline: Array<{
    timestamp: string;
    type: string;
    severity: string;
    title: string;
    description: string;
    reference_id: string;
    metadata: Record<string, unknown>;
  }>;
  recommended_action: string;
};

export type AdminReconciliationFinding = {
  id?: string;
  calendar_event_id?: string;
  calendar_account_id?: string | null;
  owner_email?: string | null;
  code: string;
  finding_code: string;
  severity: 'info' | 'warning' | 'error' | 'critical' | string;
  message: string | null;
  recommended_action: string | null;
  auto_repairable: boolean;
  safe_to_run: boolean;
  status?: string;
  evidence: Record<string, unknown>;
  detected_at?: string | null;
  resolved_at?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
  event?: Record<string, unknown> | null;
  account?: Record<string, unknown> | null;
  latest_job?: Record<string, unknown> | null;
  links?: {
    event?: string | null;
    account?: string | null;
    job?: string | null;
  };
};

export type AdminReconciliationExecutiveSummary = {
  total_open: number;
  total_critical: number;
  total_error: number;
  total_warning: number;
  total_info: number;
  total_auto_repairable: number;
  total_manual_review: number;
  total_ignored: number;
  total_resolved_24h: number;
  total_reopened_24h: number;
  top_finding_codes: Array<{ finding_code: string; total: number }>;
  top_owner_emails: Array<{ owner_email: string; total: number }>;
  top_calendar_accounts: Array<{ calendar_account_id: string; total: number }>;
  stale_findings_count: number;
  last_scheduler_run: string | null;
  last_scheduler_status: string | null;
  scheduler_enabled: boolean;
  scheduler_interval_minutes?: number;
  auto_repair_enabled: boolean;
  auto_repair_policy?: string;
  recommended_focus: string;
};

export type AdminReconciliationAlert = {
  id: string;
  alert_code: string;
  severity: 'info' | 'warning' | 'error' | 'critical' | string;
  message: string;
  status: string;
  context: Record<string, unknown>;
  created_at: string | null;
  acknowledged_at: string | null;
  resolved_at: string | null;
};

export type AdminReconciliationSummary = {
  findings: AdminReconciliationFinding[];
  summary: {
    severity: string;
    open_count: number;
    has_findings: boolean;
    has_safe_action: boolean;
    recommended_action: string;
  };
};

export type AdminReconciliationPage = {
  items: AdminReconciliationFinding[];
  pagination: {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
  };
};

export type AdminReconciliationActionResult = {
  finding_id?: string;
  action?: string;
  result?: Record<string, unknown>;
  status?: string;
  reason?: string;
  next_step?: string;
};
