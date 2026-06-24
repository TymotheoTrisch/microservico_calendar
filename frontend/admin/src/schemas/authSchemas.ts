import { z } from 'zod';

export const adminPermissionSchema = z.enum([
  'admin.dashboard.read',
  'admin.health.read',
  'admin.events.read',
  'admin.events.inspect',
  'admin.events.reprocess',
  'admin.events.rehydrate',
  'admin.events.repair',
  'admin.reconciliation.read',
  'admin.reconciliation.execute',
  'admin.reconciliation.ignore',
  'admin.graph.read',
  'admin.jobs.read',
  'admin.jobs.retry',
  'admin.audit.read',
  'admin.sync.read',
  'admin.sync.execute',
  'admin.tokens.manage',
  'admin.consumers.manage',
  'admin.roles.manage',
  'admin.calendar_access.manage',
  'admin.sessions.manage',
  'admin.security.read',
]);

export const adminUserSchema = z.object({
  id: z.string(),
  email: z.string().min(1),
  name: z.string(),
  roles: z.array(z.string()),
  permissions: z.array(adminPermissionSchema),
  must_change_password: z.boolean().optional().default(false),
}).transform((user) => ({
  id: user.id,
  email: user.email,
  name: user.name,
  roles: user.roles,
  permissions: user.permissions,
  mustChangePassword: user.must_change_password,
}));

export const loginResponseSchema = z.object({
  data: z.object({
    token: z.string().nullable().optional(),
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
    expires_at: z.string().optional().nullable(),
  }),
  meta: z.object({
    request_id: z.string().optional().nullable(),
  }),
});
