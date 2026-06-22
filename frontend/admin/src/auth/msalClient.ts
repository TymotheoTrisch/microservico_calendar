import { InteractionRequiredAuthError, PublicClientApplication, type RedirectRequest, type SilentRequest } from '@azure/msal-browser';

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

  const activeAccount = client.getActiveAccount() ?? client.getAllAccounts()[0] ?? null;

  if (!activeAccount) {
    throw new Error('Nao existe sessao Microsoft ativa no painel. Entre novamente com Microsoft no admin antes de testar o token operacional.');
  }

  client.setActiveAccount(activeAccount);

  const request: SilentRequest = {
    account: activeAccount,
    scopes: ['openid', 'profile', 'email'],
  };
  let response;

  try {
    response = await client.acquireTokenSilent(request);
  } catch (error) {
    if (error instanceof InteractionRequiredAuthError) {
      throw new Error('A sessao Microsoft atual nao permite renovacao silenciosa. Saia do painel e entre novamente com Microsoft antes de testar o token operacional.');
    }

    throw error;
  }

  if (!response.idToken) {
    throw new Error('Microsoft Entra ID nao retornou um id_token para o teste operacional.');
  }

  client.setActiveAccount(response.account ?? activeAccount);

  return {
    idToken: response.idToken,
    username: (response.account ?? activeAccount).username,
  };
}

export async function clearAdminMicrosoftSession(): Promise<void> {
  if (!clientId || !authority) {
    return;
  }

  const client = getAdminMsalClient();
  await client.initialize();
  await client.clearCache();
  client.setActiveAccount(null);
}

function isWebCryptoAvailable(): boolean {
  return Boolean(window.isSecureContext && window.crypto?.subtle);
}
