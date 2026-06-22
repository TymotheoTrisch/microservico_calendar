import {
  LogOut,
  Menu,
  CalendarDays,
  X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { NavLink, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '../auth/useAuth';
import { Button } from '../shared/components/ui/Button';
import { RequestPerformance } from '../shared/components/RequestPerformance';
import { getVisibleAdminMenu } from './adminMenu';

export function AdminLayout() {
  const auth = useAuth();
  const location = useLocation();
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
  const visibleMenu = getVisibleAdminMenu(auth.user?.permissions);

  useEffect(() => {
    setMobileMenuOpen(false);
  }, [location.pathname]);

  return (
    <div className="min-h-screen bg-[#eef2f6] lg:grid lg:grid-cols-[244px_1fr]">
      <RequestPerformance />
      {mobileMenuOpen ? <button type="button" aria-label="Fechar menu" className="fixed inset-0 z-40 bg-ink/60 lg:hidden" onClick={() => setMobileMenuOpen(false)} /> : null}
      <aside
        className={[
          'border-r border-slate-200 bg-white text-ink lg:min-h-screen lg:border-b-0',
          'fixed inset-y-0 left-0 z-50 w-[min(82vw,320px)] -translate-x-full transition-transform lg:static lg:w-auto lg:translate-x-0',
          mobileMenuOpen ? 'translate-x-0 border-r' : '',
        ].join(' ')}
      >
        <div className="flex h-16 items-center gap-3 border-b border-slate-200 px-4">
          <div className="grid h-9 w-9 place-items-center rounded-xl bg-accent text-white"><CalendarDays className="h-5 w-5" /></div>
          <div className="min-w-0">
            <p className="text-sm font-semibold">Calendar Platform</p>
            <p className="text-xs text-slate-500">Admin workspace</p>
          </div>
          <Button type="button" variant="secondary" className="ml-auto h-9 w-9 px-0 lg:hidden" onClick={() => setMobileMenuOpen(false)} aria-label="Fechar menu">
            <X className="h-4 w-4" aria-hidden="true" />
          </Button>
        </div>
        <nav className="flex max-h-[calc(100vh-4rem)] flex-col overflow-y-auto py-3">
          {(['Calendário', 'Operação', 'Administração'] as const).map((group) => (
            <div key={group} className="mb-3 px-3">
              <p className="mb-1 px-2 text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-400">{group}</p>
              {visibleMenu.filter((item) => item.group === group).map((item) => {
                const Icon = item.icon;
                return (
                  <NavLink key={item.to} to={item.to} className={({ isActive }) => `mb-0.5 flex items-center gap-3 rounded-lg px-2.5 py-2 text-sm transition ${isActive ? 'bg-teal-50 font-semibold text-accent' : 'text-slate-600 hover:bg-slate-50 hover:text-ink'}`}>
                    <Icon className="h-4 w-4" aria-hidden="true" />
                    <span>{item.label}</span>
                  </NavLink>
                );
              })}
            </div>
          ))}
        </nav>
      </aside>

      <div className="min-w-0">
        <header className="flex min-h-16 flex-wrap items-center gap-3 border-b border-slate-200 bg-white px-4 py-3 sm:px-6 lg:flex-nowrap lg:justify-between">
          <div className="flex min-w-0 items-center gap-3">
            <Button type="button" variant="secondary" className="h-9 w-9 shrink-0 px-0 lg:hidden" onClick={() => setMobileMenuOpen(true)} aria-label="Abrir menu">
              <Menu className="h-4 w-4" aria-hidden="true" />
            </Button>
            <div className="min-w-0">
              <p className="truncate text-sm font-semibold text-ink">{auth.user?.name ?? 'Admin'}</p>
              <p className="truncate text-xs text-slate-500">{auth.user?.email}</p>
            </div>
          </div>
          <Button variant="secondary" className="ml-auto" onClick={() => void auth.logout()}>
            <LogOut className="h-4 w-4" aria-hidden="true" />
            Sair
          </Button>
        </header>
        <main className="mx-auto w-full max-w-[1720px] p-4 sm:p-6">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
