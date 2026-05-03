import {
  Activity,
  BriefcaseBusiness,
  ClipboardList,
  Gauge,
  History,
  LogOut,
  Network,
} from 'lucide-react';
import { NavLink, Outlet } from 'react-router-dom';
import { useAuth } from '../auth/useAuth';
import { Button } from '../shared/components/ui/Button';

const menu = [
  { to: '/admin/dashboard', label: 'Dashboard', icon: Gauge },
  { to: '/admin/health', label: 'Health', icon: Activity },
  { to: '/admin/events', label: 'Eventos', icon: ClipboardList },
  { to: '/admin/graph/accounts', label: 'Graph Accounts', icon: Network },
  { to: '/admin/jobs', label: 'Jobs', icon: BriefcaseBusiness },
  { to: '/admin/audit-logs', label: 'Auditoria', icon: History },
];

export function AdminLayout() {
  const auth = useAuth();

  return (
    <div className="min-h-screen bg-muted lg:grid lg:grid-cols-[260px_1fr]">
      <aside className="border-b border-border bg-ink text-white lg:min-h-screen lg:border-b-0">
        <div className="flex h-16 items-center border-b border-white/10 px-5">
          <div>
            <p className="text-sm font-semibold">Calendar Admin</p>
            <p className="text-xs text-white/60">Internal Operations</p>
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
            Logout
          </Button>
        </header>
        <main className="p-5">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
