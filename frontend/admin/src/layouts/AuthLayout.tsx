import { Outlet } from 'react-router-dom';

export function AuthLayout() {
  return (
    <main className="min-h-screen bg-muted px-4 py-10">
      <Outlet />
    </main>
  );
}
