import { z } from 'zod';

export const adminDashboardResponseSchema = z.object({
  data: z.object({
    status: z.string(),
    metrics: z.object({
      events_monitored: z.number(),
      jobs_pending: z.number(),
      jobs_failed: z.number(),
      graph_accounts: z.number(),
      last_sync_at: z.string().nullable(),
    }),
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
