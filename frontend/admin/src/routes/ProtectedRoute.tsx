import { Navigate, useLocation } from 'react-router-dom';
import { type PropsWithChildren } from 'react';
import { useAuth } from '../auth/useAuth';

export function ProtectedRoute({ children }: PropsWithChildren) {
  const auth = useAuth();
  const location = useLocation();

  if (!auth.isAuthenticated) {
    return <Navigate to="/login" replace state={{ from: location }} />;
  }

  return <>{children}</>;
}
