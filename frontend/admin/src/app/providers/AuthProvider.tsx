import { type PropsWithChildren, useCallback, useEffect, useMemo, useState } from 'react';
import { adminApi } from '../../api/adminApi';
import { subscribeToSessionChanges } from '../../auth/authStorage';
import { clearAdminSession, getAdminSession, refreshAdminSession, saveAdminSession } from '../../auth/adminSessionManager';
import { clearAdminMicrosoftSession } from '../../auth/msalClient';
import { AuthContext } from './authContext';
import type { AdminChangePasswordInput, AdminLoginInput, AuthContextValue, AuthSession } from '../../types/auth';

export function AuthProvider({ children }: PropsWithChildren) {
  const [session, setSession] = useState<AuthSession | null>(() => getAdminSession());
  const [isLoading, setIsLoading] = useState(true);

  useEffect(() => subscribeToSessionChanges(() => setSession(getAdminSession())), []);

  useEffect(() => {
    let mounted = true;

    adminApi.resumeSession()
      .then((nextSession) => {
        if (!mounted) {
          return;
        }

        saveAdminSession(nextSession);
        setSession(nextSession);
      })
      .catch(() => {
        if (!mounted) {
          return;
        }

        clearAdminSession();
        setSession(null);
      })
      .finally(() => {
        if (mounted) {
          setIsLoading(false);
        }
      });

    return () => {
      mounted = false;
    };
  }, []);

  const login = useCallback(async (input: AdminLoginInput) => {
    const nextSession = await adminApi.login(input);
    saveAdminSession(nextSession);
    setSession(nextSession);
    setIsLoading(false);
  }, []);

  const loginWithEntra = useCallback(async (accessToken: string) => {
    const nextSession = await adminApi.entraLogin(accessToken);
    saveAdminSession(nextSession);
    setSession(nextSession);
    setIsLoading(false);
  }, []);

  const refresh = useCallback(async (): Promise<boolean> => {
    try {
      const nextSession = await refreshAdminSession(() => adminApi.refresh());

      if (!nextSession) {
        clearAdminSession();
        setSession(null);
        setIsLoading(false);

        return false;
      }

      setSession(nextSession);
      setIsLoading(false);

      return true;
    } catch {
      clearAdminSession();
      setSession(null);
      setIsLoading(false);

      return false;
    }
  }, []);

  const logout = useCallback(async () => {
    try {
      if (session) {
        await adminApi.logout();
      }
    } finally {
      await clearAdminMicrosoftSession().catch(() => undefined);
      clearAdminSession();
      setSession(null);
      window.location.assign('/login');
    }
  }, [session]);

  const changePassword = useCallback(async (input: AdminChangePasswordInput) => {
    const user = await adminApi.changePassword(input);

    setSession((current) => {
      if (!current) {
        return current;
      }

      const nextSession = { ...current, user };
      saveAdminSession(nextSession);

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
      isAuthenticated: Boolean(session?.user),
      isLoading,
      login,
      loginWithEntra,
      refresh,
      changePassword,
      logout,
    }),
    [changePassword, isLoading, login, loginWithEntra, logout, refresh, session],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
