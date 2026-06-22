import { clearSession, getStoredSession, storeSession } from './authStorage';
import type { AuthSession } from '../types/auth';

let refreshPromise: Promise<AuthSession | null> | null = null;

export function saveAdminSession(session: AuthSession): void {
  storeSession(session);
}

export function clearAdminSession(): void {
  clearSession();
}

export function getAdminSession(): AuthSession | null {
  return getStoredSession();
}

export async function refreshAdminSession(refresher: () => Promise<AuthSession>): Promise<AuthSession | null> {
  refreshPromise ??= refresher()
    .then((nextSession) => {
      storeSession(nextSession);

      return nextSession;
    })
    .finally(() => {
      refreshPromise = null;
    });

  return refreshPromise;
}
