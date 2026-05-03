import { type PropsWithChildren, useCallback, useMemo, useState } from 'react';
import { adminApi } from '../../api/adminApi';
import { getStoredSession, storeSession, clearSession } from '../../auth/authStorage';
import { AuthContext } from './authContext';
import type { AdminLoginInput, AuthContextValue, AuthSession } from '../../types/auth';

export function AuthProvider({ children }: PropsWithChildren) {
  const [session, setSession] = useState<AuthSession | null>(() => getStoredSession());

  const login = useCallback(async (input: AdminLoginInput) => {
    const nextSession = await adminApi.login(input);
    storeSession(nextSession);
    setSession(nextSession);
  }, []);

  const logout = useCallback(async () => {
    try {
      if (session?.token) {
        await adminApi.logout();
      }
    } finally {
      clearSession();
      setSession(null);
    }
  }, [session?.token]);

  const value = useMemo<AuthContextValue>(
    () => ({
      session,
      user: session?.user ?? null,
      isAuthenticated: Boolean(session?.token),
      login,
      logout,
    }),
    [login, logout, session],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
