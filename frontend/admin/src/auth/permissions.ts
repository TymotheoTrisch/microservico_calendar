import type { AdminPermission } from '../types/auth';

export function hasPermission(userPermissions: string[] | undefined, permission: AdminPermission): boolean {
  return Boolean(userPermissions?.includes(permission));
}
