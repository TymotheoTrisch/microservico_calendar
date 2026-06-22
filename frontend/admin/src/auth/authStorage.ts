import type { AuthSession } from '../types/auth';

const legacyStorageKey = 'calendar_admin_session';
const sessionChangedEvent = 'calendar_admin_session_changed';
let currentSession: AuthSession | null = null;

export function getStoredSession(): AuthSession | null {
  clearLegacyStoredSession();

  return currentSession;
}

export function storeSession(session: AuthSession): void {
  currentSession = session;
  notifySessionChanged();
}

export function clearSession(): void {
  currentSession = null;
  notifySessionChanged();
}

export function subscribeToSessionChanges(listener: () => void): () => void {
  window.addEventListener(sessionChangedEvent, listener);

  return () => {
    window.removeEventListener(sessionChangedEvent, listener);
  };
}

function notifySessionChanged(): void {
  window.dispatchEvent(new Event(sessionChangedEvent));
}

function clearLegacyStoredSession(): void {
  window.localStorage.removeItem(legacyStorageKey);
}
