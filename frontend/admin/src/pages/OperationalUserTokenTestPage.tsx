import { FormEvent, useState } from 'react';
import { CheckCircle2, Clipboard, ExternalLink, KeyRound, ShieldCheck } from 'lucide-react';
import { acquireOperationalUserIdToken, isAdminEntraConfigured } from '../auth/msalClient';
import { exchangeOperationalUserToken, swaggerUrl, type OperationalUserTokenResult } from '../api/operationalAuthApi';
import { PageHeader } from '../shared/components/PageHeader';
import { ErrorState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { Card } from '../shared/components/ui/Card';

export function OperationalUserTokenTestPage() {
  const [sourceSystem, setSourceSystem] = useState<'home_office' | 'calendar_global'>('calendar_global');
  const [credentialId, setCredentialId] = useState('');
  const [clientSecret, setClientSecret] = useState('');
  const [result, setResult] = useState<OperationalUserTokenResult | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [copied, setCopied] = useState(false);
  const entraConfigured = isAdminEntraConfigured();

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError(null);
    setResult(null);
    setCopied(false);
    setIsSubmitting(true);

    try {
      const assertion = await acquireOperationalUserIdToken();
      const issued = await exchangeOperationalUserToken({
        credentialId,
        clientSecret,
        sourceSystem,
        idToken: assertion.idToken,
        assertionUsername: assertion.username,
      });
      setResult(issued);
      setClientSecret('');
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'Falha ao testar trusted_application_user.');
    } finally {
      setIsSubmitting(false);
    }
  }

  async function copyToken() {
    if (!result) return;
    await navigator.clipboard.writeText(result.token);
    setCopied(true);
  }

  async function copyAndOpenSwagger() {
    const swaggerWindow = window.open('about:blank', '_blank');
    if (swaggerWindow) {
      swaggerWindow.opener = null;
    }
    await copyToken();
    if (swaggerWindow) {
      swaggerWindow.location.href = swaggerUrl();
    } else {
      window.open(swaggerUrl(), '_blank', 'noopener,noreferrer');
    }
  }

  return (
    <>
      <PageHeader
        title="Token operacional de usuário"
        description="Teste real do grant trusted_application_user com identidade Microsoft Entra e credencial local da integração."
      />
      <div className="grid gap-4 xl:grid-cols-[minmax(0,560px)_minmax(0,1fr)]">
        <Card>
          <form className="space-y-4" onSubmit={handleSubmit}>
            <label className="block">
              <span className="text-sm font-medium text-ink">Sistema consumidor</span>
              <select
                className="mt-1 h-10 w-full rounded-md border border-border bg-white px-3 text-sm"
                value={sourceSystem}
                onChange={(event) => setSourceSystem(event.target.value as typeof sourceSystem)}
              >
                <option value="calendar_global">Calendar Global</option>
                <option value="home_office">Home Office</option>
              </select>
            </label>
            <label className="block">
              <span className="text-sm font-medium text-ink">Credential ID</span>
              <input
                className="mt-1 h-10 w-full rounded-md border border-border bg-white px-3 text-sm"
                value={credentialId}
                onChange={(event) => setCredentialId(event.target.value)}
                autoComplete="off"
                required
              />
            </label>
            <label className="block">
              <span className="text-sm font-medium text-ink">Client secret local</span>
              <input
                className="mt-1 h-10 w-full rounded-md border border-border bg-white px-3 text-sm"
                type="password"
                value={clientSecret}
                onChange={(event) => setClientSecret(event.target.value)}
                autoComplete="off"
                required
              />
            </label>
            {!entraConfigured ? (
              <p className="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">
                A aquisição Microsoft exige HTTPS ou localhost e configuração VITE_ADMIN_ENTRA_*.
              </p>
            ) : null}
            <Button className="w-full" type="submit" disabled={isSubmitting || !entraConfigured}>
              <ShieldCheck className="h-4 w-4" aria-hidden="true" />
              {isSubmitting ? 'Autenticando e validando...' : 'Entrar com Microsoft e emitir token'}
            </Button>
          </form>
        </Card>

        <div className="space-y-4">
          {error ? <ErrorState message={error} /> : null}
          {result ? (
            <Card>
              <div className="flex items-center gap-2 text-emerald-700">
                <CheckCircle2 className="h-5 w-5" aria-hidden="true" />
                <p className="font-semibold">Sessão validada em /api/auth/me</p>
              </div>
              <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                <Info label="Usuário Entra" value={result.assertionUsername} />
                <Info label="Conta autorizada" value={result.user.email} />
                <Info label="Consumer" value={result.consumer.consumer_id} />
                <Info label="Source system" value={result.consumer.source_system} />
                <Info label="Perfil" value={result.user.calendar_access_profile} />
                <Info label="Expira em" value={result.expires_at} />
              </dl>
              <div className="mt-4 flex flex-wrap gap-2">
                <Button type="button" onClick={() => void copyToken()}>
                  <Clipboard className="h-4 w-4" aria-hidden="true" />
                  {copied ? 'Token copiado' : 'Copiar token'}
                </Button>
                <Button type="button" variant="secondary" onClick={() => void copyAndOpenSwagger()}>
                  <ExternalLink className="h-4 w-4" aria-hidden="true" />
                  Copiar e abrir Swagger
                </Button>
                <Button type="button" variant="secondary" onClick={() => setResult(null)}>
                  <KeyRound className="h-4 w-4" aria-hidden="true" />
                  Descartar token
                </Button>
              </div>
            </Card>
          ) : (
            <Card>
              <p className="text-sm font-semibold text-ink">Fluxo executado</p>
              <p className="mt-2 text-sm text-slate-600">
                A tela obtém um id_token humano no Entra, chama o exchange real e valida o token opaco retornado. Nenhum token ou secret é persistido no painel.
              </p>
            </Card>
          )}
        </div>
      </div>
    </>
  );
}

function Info({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <dt className="text-xs font-semibold uppercase text-slate-500">{label}</dt>
      <dd className="mt-1 break-words font-medium text-ink">{value}</dd>
    </div>
  );
}
