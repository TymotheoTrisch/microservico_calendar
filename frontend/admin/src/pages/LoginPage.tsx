import { FormEvent, useEffect, useRef, useState } from 'react';
import { Navigate, useLocation, useNavigate } from 'react-router-dom';
import { KeyRound, ShieldCheck } from 'lucide-react';
import { adminLoginRequest, getAdminMsalClient, isAdminEntraConfigured } from '../auth/msalClient';
import { useAuth } from '../auth/useAuth';
import { Button } from '../shared/components/ui/Button';
import { Card } from '../shared/components/ui/Card';
import { AdminApiException } from '../api/apiErrors';

const postLoginPathKey = 'calendar_admin_post_login_path';

function formatLoginError(error: unknown, fallback: string): string {
  if (error instanceof AdminApiException) {
    const reason = typeof error.details.reason === 'string' ? error.details.reason : null;
    const suffix = [
      error.code,
      reason,
      error.requestId ? `request_id ${error.requestId}` : null,
    ].filter(Boolean).join(' / ');

    return suffix ? `${error.message} (${suffix})` : error.message;
  }

  return error instanceof Error ? error.message : fallback;
}

export function LoginPage() {
  const auth = useAuth();
  const location = useLocation();
  const navigate = useNavigate();
  const redirectHandled = useRef(false);
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [isMicrosoftSubmitting, setIsMicrosoftSubmitting] = useState(false);
  const bootstrapEnabled = import.meta.env.VITE_ADMIN_BOOTSTRAP_ENABLED === 'true';
  const expired = new URLSearchParams(location.search).get('expired') === '1';
  const from = (location.state as { from?: { pathname?: string } } | null)?.from?.pathname ?? '/admin/dashboard';
  const hasMicrosoftRedirectResponse = new URLSearchParams(location.search).has('code')
    || new URLSearchParams(location.hash.replace(/^#/, '')).has('code')
    || new URLSearchParams(location.hash.replace(/^#/, '')).has('access_token')
    || new URLSearchParams(location.hash.replace(/^#/, '')).has('id_token');
  const entraConfigured = isAdminEntraConfigured();
  const loginWithEntra = auth.loginWithEntra;

  useEffect(() => {
    if (!entraConfigured || redirectHandled.current) {
      return;
    }

    let cancelled = false;
    redirectHandled.current = true;

    async function completeMicrosoftRedirect() {
      try {
        const adminMsalClient = getAdminMsalClient();

        await adminMsalClient.initialize();
        const redirectResponse = await adminMsalClient.handleRedirectPromise();

        if (!redirectResponse) {
          return;
        }

        setIsMicrosoftSubmitting(true);
        const account = redirectResponse.account ?? adminMsalClient.getAllAccounts()[0];

        if (!account) {
          throw new Error('Microsoft Entra ID nao retornou uma conta autenticada.');
        }

        adminMsalClient.setActiveAccount(account);
        const accessToken = redirectResponse.accessToken || (await adminMsalClient.acquireTokenSilent({
          ...adminLoginRequest(),
          account,
        })).accessToken;

        if (!accessToken) {
          throw new Error('Microsoft Entra ID nao retornou access token para a Admin API.');
        }

        await loginWithEntra(accessToken);

        if (!cancelled) {
          const targetPath = window.sessionStorage.getItem(postLoginPathKey) ?? from;
          window.sessionStorage.removeItem(postLoginPathKey);
          navigate(targetPath, { replace: true });
        }
      } catch (caught) {
        if (!cancelled) {
          setError(formatLoginError(caught, 'Falha ao autenticar com Microsoft.'));
        }
      } finally {
        if (!cancelled) {
          setIsMicrosoftSubmitting(false);
        }
      }
    }

    void completeMicrosoftRedirect();

    return () => {
      cancelled = true;
    };
  }, [entraConfigured, from, loginWithEntra, navigate]);

  if (auth.isAuthenticated && !hasMicrosoftRedirectResponse) {
    return <Navigate to="/admin/dashboard" replace />;
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError(null);
    setIsSubmitting(true);

    try {
      await auth.login({ email, password });
      navigate(from, { replace: true });
    } catch (caught) {
      setError(formatLoginError(caught, 'Falha ao autenticar.'));
    } finally {
      setIsSubmitting(false);
    }
  }

  async function handleMicrosoftLogin() {
    setError(null);
    setIsMicrosoftSubmitting(true);

    try {
      if (!entraConfigured) {
        throw new Error('Login Microsoft Entra ID requer HTTPS ou localhost neste navegador.');
      }

      const adminMsalClient = getAdminMsalClient();

      await adminMsalClient.initialize();
      window.sessionStorage.setItem(postLoginPathKey, from);
      await adminMsalClient.loginRedirect(adminLoginRequest());
    } catch (caught) {
      setError(formatLoginError(caught, 'Falha ao autenticar com Microsoft.'));
      setIsMicrosoftSubmitting(false);
    }
  }

  return (
    <div className="mx-auto flex min-h-[calc(100vh-5rem)] max-w-md items-center">
      <Card className="w-full p-6">
        <div className="mb-6 flex items-center gap-3">
          <div className="flex h-10 w-10 items-center justify-center rounded-md bg-accent text-white">
            <KeyRound className="h-5 w-5" aria-hidden="true" />
          </div>
          <div>
            <h1 className="text-xl font-semibold text-ink">Calendar Admin</h1>
            <p className="text-sm text-slate-600">Acesso administrativo interno</p>
          </div>
        </div>

        <div className="space-y-4">
          <Button className="w-full" type="button" onClick={handleMicrosoftLogin} disabled={isMicrosoftSubmitting || !entraConfigured}>
            <ShieldCheck className="mr-2 h-4 w-4" aria-hidden="true" />
            {isMicrosoftSubmitting ? 'Conectando...' : 'Entrar com Microsoft'}
          </Button>

          {!entraConfigured ? (
            <p className="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">
              Login Microsoft requer HTTPS ou localhost. Neste endereco, use apenas a conta bootstrap emergencial.
            </p>
          ) : null}

          {error ? <p className="rounded-md bg-red-50 px-3 py-2 text-sm text-danger">{error}</p> : null}
          {!error && expired ? (
            <p className="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">
              Sua sessao expirou. Faca login novamente.
            </p>
          ) : null}
        </div>

        {bootstrapEnabled ? (
        <form className="mt-6 space-y-4 border-t border-border pt-5" onSubmit={handleSubmit}>
          <p className="text-sm font-medium text-slate-700">Conta bootstrap emergencial</p>
          <label className="block">
            <span className="text-sm font-medium text-ink">Email</span>
            <input
              className="mt-1 h-10 w-full rounded-md border border-border bg-white px-3 outline-none focus:border-accent"
              type="email"
              value={email}
              onChange={(event) => setEmail(event.target.value)}
              autoComplete="username"
              required
            />
          </label>
          <label className="block">
            <span className="text-sm font-medium text-ink">Senha</span>
            <input
              className="mt-1 h-10 w-full rounded-md border border-border bg-white px-3 outline-none focus:border-accent"
              type="password"
              value={password}
              onChange={(event) => setPassword(event.target.value)}
              autoComplete="current-password"
              required
            />
          </label>

          <Button className="w-full" type="submit" disabled={isSubmitting}>
            {isSubmitting ? 'Entrando...' : 'Entrar com bootstrap'}
          </Button>
        </form>
        ) : null}
      </Card>
    </div>
  );
}
