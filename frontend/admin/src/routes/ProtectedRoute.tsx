import { Navigate, useLocation } from 'react-router-dom';
import { type PropsWithChildren } from 'react';
import { hasPermission } from '../auth/permissions';
import { useAuth } from '../auth/useAuth';
import { ErrorState, LoadingState } from '../shared/components/States';
import type { AdminPermission } from '../types/auth';

type ProtectedRouteProps = PropsWithChildren<{
  permission?: AdminPermission;
}>;

export function ProtectedRoute({ children, permission }: ProtectedRouteProps) {
  const auth = useAuth();
  const location = useLocation();

  if (auth.isLoading) {
    return <LoadingState label="Validando sessao administrativa..." />;
  }

  if (!auth.isAuthenticated) {
    return <Navigate to="/login" replace state={{ from: location }} />;
  }

  if (auth.user?.mustChangePassword && location.pathname !== '/admin/change-password') {
    return <Navigate to="/admin/change-password" replace />;
  }

  if (permission && !hasPermission(auth.user?.permissions, permission)) {
    return <ErrorState message="Voce nao possui permissao para acessar este modulo administrativo." />;
  }

  return <>{children}</>;
}
