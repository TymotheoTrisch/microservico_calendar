import { z } from 'zod';

export const adminPermissionSchema = z.enum([
  'admin.dashboard.read',
  'admin.health.read',
  'admin.events.read',
  'admin.events.inspect',
  'admin.graph.read',
  'admin.jobs.read',
  'admin.jobs.retry',
  'admin.audit.read',
  'admin.sync.read',
  'admin.sync.execute',
  'admin.tokens.manage',
  'admin.consumers.manage',
]);

export const adminUserSchema = z.object({
  id: z.string(),
  email: z.string().email(),
  name: z.string(),
  roles: z.array(z.string()),
  permissions: z.array(adminPermissionSchema),
});

export const loginResponseSchema = z.object({
  data: z.object({
    token: z.string(),
    expires_at: z.string(),
    user: adminUserSchema,
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});

export const meResponseSchema = z.object({
  data: z.object({
    user: adminUserSchema,
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});
