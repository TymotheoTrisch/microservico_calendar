import {
  Activity,
  BriefcaseBusiness,
  Building2,
  ClipboardList,
  Gauge,
  History,
  LogOut,
  Network,
  ScanSearch,
  TestTube2,
  ShieldCheck,
  ShieldPlus,
  TriangleAlert,
  Users,
} from 'lucide-react';
import { NavLink, Outlet } from 'react-router-dom';
import { useAuth } from '../auth/useAuth';
import { Button } from '../shared/components/ui/Button';

const menu = [
  { to: '/admin/dashboard', label: 'Painel', icon: Gauge },
  { to: '/admin/health', label: 'Saúde', icon: Activity },
  { to: '/admin/events', label: 'Eventos', icon: ClipboardList },
  { to: '/admin/sync-status', label: 'Sincronização', icon: Network },
  { to: '/admin/graph/accounts', label: 'Contas Outlook', icon: Users },
  { to: '/admin/jobs', label: 'Jobs', icon: BriefcaseBusiness },
  { to: '/admin/reconciliation', label: 'Reconciliação', icon: ScanSearch },
  { to: '/admin/integration-errors', label: 'Erros', icon: TriangleAlert },
  { to: '/admin/audit-logs', label: 'Auditoria', icon: History },
  { to: '/admin/consumers', label: 'Consumers', icon: ShieldCheck },
  { to: '/admin/organization', label: 'Organização', icon: Building2 },
  { to: '/admin/entra', label: 'Entra', icon: ShieldCheck },
  { to: '/admin/security/users', label: 'Acesso local', icon: ShieldPlus },
  { to: '/admin/security/roles', label: 'Roles técnicas', icon: ShieldCheck },
  { to: '/admin/security/sessions', label: 'Sessões', icon: Users },
  { to: '/admin/security/jwt', label: 'Tokens', icon: ScanSearch },
  { to: '/admin/security/operational-token-test', label: 'Teste auth usuário', icon: TestTube2 },
];

export function AdminLayout() {
  const auth = useAuth();

  return (
    <div className="min-h-screen bg-muted lg:grid lg:grid-cols-[260px_1fr]">
      <aside className="border-b border-border bg-ink text-white lg:min-h-screen lg:border-b-0">
        <div className="flex h-16 items-center border-b border-white/10 px-5">
          <div>
            <p className="text-sm font-semibold">Calendar Admin</p>
            <p className="text-xs text-white/60">Operação interna</p>
          </div>
        </div>
        <nav className="flex gap-1 overflow-x-auto p-3 lg:block">
          {menu.map((item) => {
            const Icon = item.icon;
            return (
              <NavLink
                key={item.to}
                to={item.to}
                className={({ isActive }) =>
                  [
                    'flex min-w-fit items-center gap-3 rounded-md px-3 py-2 text-sm transition',
                    isActive ? 'bg-white text-ink' : 'text-white/78 hover:bg-white/10 hover:text-white',
                  ].join(' ')
                }
              >
                <Icon className="h-4 w-4" aria-hidden="true" />
                <span>{item.label}</span>
              </NavLink>
            );
          })}
        </nav>
      </aside>

      <div className="min-w-0">
        <header className="flex min-h-16 items-center justify-between border-b border-border bg-surface px-5">
          <div>
            <p className="text-sm font-semibold text-ink">{auth.user?.name ?? 'Admin'}</p>
            <p className="text-xs text-slate-500">{auth.user?.email}</p>
          </div>
          <Button variant="secondary" onClick={() => void auth.logout()}>
            <LogOut className="h-4 w-4" aria-hidden="true" />
            Sair
          </Button>
        </header>
        <main className="p-5">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
