import { z } from 'zod';

export const adminDashboardResponseSchema = z.object({
  data: z.object({
    status: z.string(),
    status_reasons: z
      .array(
        z.object({
          code: z.string(),
          message: z.string(),
        }),
      )
      .optional(),
    metrics: z.object({
      events_monitored: z.number(),
      jobs_pending: z.number(),
      jobs_failed: z.number(),
      graph_accounts: z.number(),
      last_sync_at: z.string().nullable(),
    }),
    reconciliation: z
      .object({
        total_open: z.number(),
        total_critical: z.number(),
        open_alerts: z.number(),
        scheduler_enabled: z.boolean(),
        auto_repair_enabled: z.boolean(),
      })
      .optional(),
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminHealthResponseSchema = z.object({
  data: z.object({
    status: z.string(),
    environment: z.string(),
    version: z.string(),
    server_time: z.string(),
    server_time_utc: z.string().optional(),
    application_timezone: z.string().optional(),
    display_timezone: z.string().optional(),
    checks: z.array(
      z.object({
        name: z.string(),
        status: z.string(),
        details: z.record(z.unknown()),
      }),
    ),
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

const nullableRecordSchema = z.record(z.unknown()).nullable();

export const adminEventListItemSchema = z.object({
  id: z.string(),
  owner_email: z.string().nullable(),
  calendar_account_id: z.string().nullable(),
  source_system: z.string(),
  title: z.string(),
  starts_at: z.string(),
  ends_at: z.string(),
  timezone: z.string(),
  is_all_day: z.boolean(),
  status: z.string(),
  deleted_at: z.string().nullable(),
  team_code: z.string().nullable(),
  team_name: z.string().nullable(),
  sector_code: z.string().nullable(),
  sector_name: z.string().nullable(),
  publication: nullableRecordSchema,
  publication_diagnostics: z.object({
    state: z.string().nullable(),
    operation_state: z.string().nullable(),
    operation_type: z.string().nullable(),
    error_code: z.string().nullable(),
    retryable: z.boolean().nullable(),
    flags: z.array(z.string()),
  }),
});

export const adminEventsResponseSchema = z.object({
  data: z.object({
    items: z.array(adminEventListItemSchema),
    pagination: z.object({
      page: z.number(),
      per_page: z.number(),
      total: z.number(),
      last_page: z.number(),
    }),
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

const adminEventSummarySchema = z.object({
  current_state: z.string().nullable(),
  has_active_graph_link: z.boolean(),
  has_pending_operation: z.boolean(),
  has_failed_operation: z.boolean(),
  has_residual_failure: z.boolean().optional(),
  failure_source: z.string().nullable().optional(),
  failure_state: z.string().nullable().optional(),
  failure_code: z.string().nullable().optional(),
  account_sync_failed: z.boolean().optional(),
  account_sync_error_code: z.string().nullable().optional(),
  recommended_action: z.string(),
});

export const adminEventDetailResponseSchema = z.object({
  data: z.object({
    event: adminEventListItemSchema.passthrough(),
    publication: nullableRecordSchema,
    publication_diagnostics: nullableRecordSchema,
    event_link: nullableRecordSchema,
    latest_sync_job: nullableRecordSchema,
    latest_integration_error: nullableRecordSchema,
    latest_audit_log: nullableRecordSchema,
    summary: adminEventSummarySchema,
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminEventTelemetryResponseSchema = z.object({
  data: z.object({
    event: z.record(z.unknown()),
    publication: nullableRecordSchema,
    publication_diagnostics: nullableRecordSchema,
    event_link: nullableRecordSchema,
    sync_jobs: z.array(z.record(z.unknown())),
    integration_errors: z.array(z.record(z.unknown())),
    audit_logs: z.array(z.record(z.unknown())),
    timeline: z.array(
      z.object({
        timestamp: z.string(),
        type: z.string(),
        severity: z.string(),
        title: z.string(),
        description: z.string(),
        reference_id: z.string(),
        metadata: z.record(z.unknown()),
      }),
    ),
    summary: adminEventSummarySchema,
    reconciliation: z
      .object({
        findings: z.array(z.record(z.unknown())),
        summary: z.record(z.unknown()),
      })
      .optional(),
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

const paginationSchema = z.object({
  page: z.number(),
  per_page: z.number(),
  total: z.number(),
  last_page: z.number(),
});

const collectionResponseSchema = z.object({
  data: z.object({
    items: z.array(z.record(z.unknown())),
    pagination: paginationSchema.optional(),
    summary: z.record(z.unknown()).optional(),
  }).passthrough(),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminSyncStatusResponseSchema = z.object({
  data: z.record(z.unknown()),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminCollectionResponseSchema = collectionResponseSchema;

export const adminRecordResponseSchema = z.object({
  data: z.record(z.unknown()),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminConsumersResponseSchema = z.object({
  data: z.object({
    items: z.array(z.record(z.unknown())),
    pagination: paginationSchema.optional(),
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminOrganizationResponseSchema = z.object({
  data: z.record(z.unknown()),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminEntraConfigurationResponseSchema = z.object({
  data: z.object({
    tenant_configured: z.boolean(),
    jwt_audience_configured: z.boolean(),
    jwks_cache_seconds: z.number(),
    graph_client_configured: z.boolean(),
    organization_resolution: z.object({
      team_prefixes: z.array(z.string()),
      sector_prefixes: z.array(z.string()),
      cache_seconds: z.number(),
    }),
    secrets_visible: z.boolean(),
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminJwtInspectResponseSchema = z.object({
  data: z.record(z.unknown()),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminSecurityRolesResponseSchema = z.object({
  data: z.object({
    items: z.array(z.record(z.unknown())),
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminSecurityRoleResponseSchema = z.object({
  data: z.record(z.unknown()),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminSecuritySessionsResponseSchema = z.object({
  data: z.object({
    items: z.array(z.record(z.unknown())),
    pagination: paginationSchema.optional(),
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminOperationAcceptedResponseSchema = z.object({
  data: z
    .object({
      sync_job_id: z.string().nullable(),
      operation: z.string(),
      status: z.string(),
      account_id: z.string().optional(),
      event_id: z.string().optional(),
      owner_email: z.string().nullable().optional(),
      next_step: z.string().optional(),
      error_code: z.string().optional(),
      active_sync_jobs_marked_failed: z.number().optional(),
    })
    .passthrough(),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminJobDetailResponseSchema = z.object({
  data: z.object({
    job: z.record(z.unknown()),
    related_event: nullableRecordSchema,
    related_account: nullableRecordSchema,
    integration_errors: z.array(z.record(z.unknown())),
    audit_logs: z.array(z.record(z.unknown())),
    timeline: z.array(
      z.object({
        timestamp: z.string(),
        type: z.string(),
        severity: z.string(),
        title: z.string(),
        description: z.string(),
        reference_id: z.string(),
        metadata: z.record(z.unknown()),
      }),
    ),
    recommended_action: z.string(),
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminReconciliationFindingSchema = z
  .object({
    id: z.string().optional(),
    calendar_event_id: z.string().optional(),
    calendar_account_id: z.string().nullable().optional(),
    owner_email: z.string().nullable().optional(),
    code: z.string(),
    finding_code: z.string(),
    severity: z.string(),
    message: z.string().nullable().optional(),
    recommended_action: z.string().nullable(),
    auto_repairable: z.boolean(),
    safe_to_run: z.boolean(),
    status: z.string().optional(),
    evidence: z.record(z.unknown()),
    detected_at: z.string().nullable().optional(),
    resolved_at: z.string().nullable().optional(),
    created_at: z.string().nullable().optional(),
    updated_at: z.string().nullable().optional(),
    event: z.record(z.unknown()).nullable().optional(),
    account: z.record(z.unknown()).nullable().optional(),
  })
  .passthrough();

export const adminReconciliationFindingsResponseSchema = z.object({
  data: z.object({
    items: z.array(adminReconciliationFindingSchema),
    pagination: paginationSchema,
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminReconciliationFindingResponseSchema = z.object({
  data: adminReconciliationFindingSchema,
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminReconciliationAnalyzeResponseSchema = z.object({
  data: z.object({
    event_id: z.string(),
    findings: z.array(adminReconciliationFindingSchema),
    summary: z.record(z.unknown()),
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminReconciliationActionResponseSchema = z.object({
  data: z.record(z.unknown()),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminReconciliationExecutiveSummaryResponseSchema = z.object({
  data: z.record(z.unknown()),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminReconciliationAlertsResponseSchema = z.object({
  data: z.object({
    items: z.array(z.record(z.unknown())),
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const adminReconciliationAlertResponseSchema = z.object({
  data: z.record(z.unknown()),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});
