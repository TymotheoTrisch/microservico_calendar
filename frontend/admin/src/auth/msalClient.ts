import { PublicClientApplication, type RedirectRequest } from '@azure/msal-browser';

const tenantId = import.meta.env.VITE_ADMIN_ENTRA_TENANT_ID ?? '';
const clientId = import.meta.env.VITE_ADMIN_ENTRA_CLIENT_ID ?? '';
const authority = import.meta.env.VITE_ADMIN_ENTRA_AUTHORITY ?? (tenantId ? `https://login.microsoftonline.com/${tenantId}` : '');
const redirectUri = import.meta.env.VITE_ADMIN_ENTRA_REDIRECT_URI ?? window.location.origin + '/login';
const configuredScope = import.meta.env.VITE_ADMIN_ENTRA_SCOPE ?? '';

export const adminMsalClient = new PublicClientApplication({
  auth: {
    clientId,
    authority,
    redirectUri,
  },
  cache: {
    cacheLocation: 'sessionStorage',
  },
});

export function isAdminEntraConfigured(): boolean {
  return Boolean(clientId && authority);
}

export function adminLoginRequest(): RedirectRequest {
  return {
    scopes: configuredScope ? [configuredScope] : ['openid', 'profile', 'email'],
  };
}
