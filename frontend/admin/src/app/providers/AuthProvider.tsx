import { type PropsWithChildren, useCallback, useEffect, useMemo, useState } from 'react';
import { adminApi } from '../../api/adminApi';
import { getStoredSession, storeSession, clearSession } from '../../auth/authStorage';
import { AuthContext } from './authContext';
import type { AdminChangePasswordInput, AdminLoginInput, AuthContextValue, AuthSession } from '../../types/auth';

export function AuthProvider({ children }: PropsWithChildren) {
  const [session, setSession] = useState<AuthSession | null>(() => getStoredSession());

  const login = useCallback(async (input: AdminLoginInput) => {
    const nextSession = await adminApi.login(input);
    storeSession(nextSession);
    setSession(nextSession);
  }, []);

  const loginWithEntra = useCallback(async (accessToken: string) => {
    const nextSession = await adminApi.entraLogin(accessToken);
    storeSession(nextSession);
    setSession(nextSession);
  }, []);

  const refresh = useCallback(async (): Promise<boolean> => {
    try {
      const nextSession = await adminApi.refresh();
      storeSession(nextSession);
      setSession(nextSession);

      return true;
    } catch {
      clearSession();
      setSession(null);

      return false;
    }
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

  const changePassword = useCallback(async (input: AdminChangePasswordInput) => {
    const user = await adminApi.changePassword(input);

    setSession((current) => {
      if (!current) {
        return current;
      }

      const nextSession = { ...current, user };
      storeSession(nextSession);

      return nextSession;
    });
  }, []);

  useEffect(() => {
    if (!session?.expiresAt) {
      return;
    }

    const expiresAt = new Date(session.expiresAt).getTime();
    const refreshInMs = Math.max(5000, expiresAt - Date.now() - 60_000);
    const timeout = window.setTimeout(() => {
      void refresh();
    }, refreshInMs);

    return () => window.clearTimeout(timeout);
  }, [refresh, session?.expiresAt]);

  const value = useMemo<AuthContextValue>(
    () => ({
      session,
      user: session?.user ?? null,
      isAuthenticated: Boolean(session?.token),
      login,
      loginWithEntra,
      refresh,
      changePassword,
      logout,
    }),
    [changePassword, login, loginWithEntra, logout, refresh, session],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
