import {
  Activity,
  BriefcaseBusiness,
  Building2,
  ClipboardList,
  Gauge,
  History,
  Network,
  ScanSearch,
  TestTube2,
  ShieldCheck,
  TriangleAlert,
  Users,
} from 'lucide-react';
import { hasPermission } from '../auth/permissions';
import type { AdminPermission } from '../types/auth';

export type AdminMenuItem = {
  to: string;
  label: string;
  icon: typeof Gauge;
  permission: AdminPermission;
  group: 'Calendário' | 'Operação' | 'Administração';
};

export const adminMenu: AdminMenuItem[] = [
  { to: '/admin/dashboard', label: 'Visão geral', icon: Gauge, permission: 'admin.dashboard.read', group: 'Calendário' },
  { to: '/admin/events', label: 'Eventos', icon: ClipboardList, permission: 'admin.events.read', group: 'Calendário' },
  { to: '/admin/graph/accounts', label: 'Contas Outlook', icon: Users, permission: 'admin.graph.read', group: 'Calendário' },
  { to: '/admin/organization', label: 'Organização', icon: Building2, permission: 'admin.sync.read', group: 'Calendário' },
  { to: '/admin/sync-status', label: 'Sincronização', icon: Network, permission: 'admin.sync.read', group: 'Operação' },
  { to: '/admin/jobs', label: 'Jobs', icon: BriefcaseBusiness, permission: 'admin.jobs.read', group: 'Operação' },
  { to: '/admin/reconciliation', label: 'Reconciliação', icon: ScanSearch, permission: 'admin.reconciliation.read', group: 'Operação' },
  { to: '/admin/integration-errors', label: 'Erros', icon: TriangleAlert, permission: 'admin.audit.read', group: 'Operação' },
  { to: '/admin/health', label: 'Saúde', icon: Activity, permission: 'admin.health.read', group: 'Operação' },
  { to: '/admin/audit-logs', label: 'Auditoria', icon: History, permission: 'admin.audit.read', group: 'Administração' },
  { to: '/admin/consumers', label: 'Consumers', icon: ShieldCheck, permission: 'admin.consumers.manage', group: 'Administração' },
  { to: '/admin/entra', label: 'Entra', icon: ShieldCheck, permission: 'admin.health.read', group: 'Administração' },
  { to: '/admin/security/roles', label: 'Perfis de calendário', icon: ShieldCheck, permission: 'admin.security.read', group: 'Administração' },
  { to: '/admin/security/sessions', label: 'Sessões', icon: Users, permission: 'admin.security.read', group: 'Administração' },
  { to: '/admin/security/jwt', label: 'Validar token', icon: ScanSearch, permission: 'admin.security.read', group: 'Administração' },
  { to: '/admin/security/operational-token-test', label: 'Teste auth usuário', icon: TestTube2, permission: 'admin.tokens.manage', group: 'Administração' },
];

export function getVisibleAdminMenu(userPermissions: string[] | undefined): AdminMenuItem[] {
  return adminMenu.filter((item) => hasPermission(userPermissions, item.permission));
}
