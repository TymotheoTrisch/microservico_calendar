import { PublicClientApplication, type PopupRequest, type RedirectRequest } from '@azure/msal-browser';

const tenantId = import.meta.env.VITE_ADMIN_ENTRA_TENANT_ID ?? '';
const clientId = import.meta.env.VITE_ADMIN_ENTRA_CLIENT_ID ?? '';
const authority = import.meta.env.VITE_ADMIN_ENTRA_AUTHORITY ?? (tenantId ? `https://login.microsoftonline.com/${tenantId}` : '');
const redirectUri = import.meta.env.VITE_ADMIN_ENTRA_REDIRECT_URI ?? window.location.origin + '/login';
const configuredScope = import.meta.env.VITE_ADMIN_ENTRA_SCOPE ?? '';

let adminMsalClient: PublicClientApplication | null = null;

export function isAdminEntraConfigured(): boolean {
  return Boolean(clientId && authority && isWebCryptoAvailable());
}

export function getAdminMsalClient(): PublicClientApplication {
  if (!isAdminEntraConfigured()) {
    throw new Error('Login Microsoft Entra ID requer HTTPS ou localhost neste navegador.');
  }

  adminMsalClient ??= new PublicClientApplication({
    auth: {
      clientId,
      authority,
      redirectUri,
    },
    cache: {
      cacheLocation: 'sessionStorage',
    },
  });

  return adminMsalClient;
}

export function adminLoginRequest(): RedirectRequest {
  return {
    scopes: configuredScope ? [configuredScope] : ['openid', 'profile', 'email'],
  };
}

export async function acquireOperationalUserIdToken(): Promise<{ idToken: string; username: string }> {
  const client = getAdminMsalClient();
  await client.initialize();

  const request: PopupRequest = {
    scopes: ['openid', 'profile', 'email'],
    prompt: 'select_account',
  };
  const response = await client.loginPopup(request);

  if (!response.idToken) {
    throw new Error('Microsoft Entra ID nao retornou um id_token para o teste operacional.');
  }

  client.setActiveAccount(response.account);

  return {
    idToken: response.idToken,
    username: response.account.username,
  };
}

function isWebCryptoAvailable(): boolean {
  return Boolean(window.isSecureContext && window.crypto?.subtle);
}
