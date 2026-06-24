import { FormEvent, useEffect, useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { CheckCircle2, Clipboard, ExternalLink, KeyRound, ShieldCheck } from 'lucide-react';
import { adminApi } from '../api/adminApi';
import { acquireOperationalUserIdToken, isAdminEntraConfigured } from '../auth/msalClient';
import { exchangeOperationalUserToken, swaggerUrl, type OperationalUserTokenResult } from '../api/operationalAuthApi';
import { PageHeader } from '../shared/components/PageHeader';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { Card } from '../shared/components/ui/Card';
import type { AdminConsumer } from '../types/admin';

export function OperationalUserTokenTestPage() {
  const [consumerId, setConsumerId] = useState('');
  const [credentialId, setCredentialId] = useState('');
  const [clientSecret, setClientSecret] = useState('');
  const [result, setResult] = useState<OperationalUserTokenResult | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [copied, setCopied] = useState(false);
  const entraConfigured = isAdminEntraConfigured();
  const consumersQuery = useQuery({
    queryKey: ['admin-consumers', 'operational-token-test'],
    queryFn: () => adminApi.consumers({ page: 1, per_page: 100, status: 'enabled' }),
    staleTime: 30000,
  });
  const consumers = useMemo(() => consumersQuery.data?.items ?? [], [consumersQuery.data?.items]);
  const selectedConsumer = useMemo(() => consumers.find((consumer) => consumer.id === consumerId) ?? null, [consumerId, consumers]);
  const credentialsQuery = useQuery({
    queryKey: ['admin-consumer-credentials', consumerId, 'operational-token-test'],
    queryFn: () => adminApi.consumerCredentials(consumerId),
    enabled: consumerId !== '',
    staleTime: 30000,
  });
  const credentials = useMemo(
    () => (credentialsQuery.data ?? []).filter((credential) => credential.status === 'active'),
    [credentialsQuery.data],
  );
  const selectedCredential = useMemo(
    () => credentials.find((credential) => credential.credential_id === credentialId) ?? null,
    [credentialId, credentials],
  );

  useEffect(() => {
    if (consumerId || consumers.length === 0) return;

    setConsumerId(consumers[0].id);
  }, [consumerId, consumers]);

  useEffect(() => {
    setCredentialId('');
  }, [consumerId]);

  useEffect(() => {
    if (credentialId || credentials.length === 0) return;

    setCredentialId(credentials[0].credential_id);
  }, [credentialId, credentials]);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError(null);
    setResult(null);
    setCopied(false);
    setIsSubmitting(true);

    try {
      const trimmedCredentialId = credentialId.trim();
      const trimmedClientSecret = clientSecret.trim();
      const secretHint = selectedCredential?.secret_hint?.replace(/^\.\.\./, '') ?? '';

      if (secretHint && !trimmedClientSecret.endsWith(secretHint)) {
        throw new Error(`O client secret informado nao corresponde ao hint da credencial selecionada (${selectedCredential?.secret_hint}).`);
      }

      const assertion = await acquireOperationalUserIdToken();
      const issued = await exchangeOperationalUserToken({
        credentialId: trimmedCredentialId,
        clientSecret: trimmedClientSecret,
        sourceSystem: selectedConsumer?.source_system,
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

  async function copyToken(): Promise<boolean> {
    if (!result) return false;
    setError(null);

    try {
      await copyText(result.token);
      setCopied(true);

      return true;
    } catch {
      setCopied(false);
      setError('Nao foi possivel copiar o token automaticamente. Verifique a permissao de clipboard do navegador.');

      return false;
    }
  }

  async function copyAndOpenSwagger() {
    const targetUrl = swaggerUrl();
    const copyPromise = copyToken();
    const swaggerWindow = window.open(targetUrl, '_blank');

    if (swaggerWindow) {
      swaggerWindow.opener = null;
    }

    const tokenCopied = await copyPromise;

    if (!swaggerWindow) {
      setError('O navegador bloqueou a abertura do Swagger. Permita pop-ups para este painel e tente novamente.');
    } else if (!tokenCopied) {
      setError('O Swagger foi aberto, mas nao foi possivel copiar o token. Use o botao Copiar token antes de autorizar.');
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
                value={consumerId}
                onChange={(event) => setConsumerId(event.target.value)}
                disabled={consumersQuery.isLoading || consumers.length === 0}
                required
              >
                {consumersQuery.isLoading ? <option value="">Carregando consumers...</option> : null}
                {!consumersQuery.isLoading && consumers.length === 0 ? <option value="">Nenhum consumer ativo encontrado</option> : null}
                {consumers.map((consumer) => (
                  <option key={consumer.id} value={consumer.id}>
                    {consumerLabel(consumer)}
                  </option>
                ))}
              </select>
            </label>
            {consumersQuery.isLoading ? <LoadingState label="Carregando consumers..." /> : null}
            {consumersQuery.isError ? <ErrorState message={consumersQuery.error.message} /> : null}
            {consumersQuery.isSuccess && consumers.length === 0 ? (
              <p className="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">
                Nenhum consumer ativo encontrado para emitir token operacional.
              </p>
            ) : null}
            <label className="block">
              <span className="text-sm font-medium text-ink">Credential ID</span>
              <select
                className="mt-1 h-10 w-full rounded-md border border-border bg-white px-3 text-sm"
                value={credentialId}
                onChange={(event) => setCredentialId(event.target.value)}
                disabled={credentialsQuery.isLoading || credentials.length === 0}
                required
              >
                {credentials.map((credential) => (
                  <option key={credential.id} value={credential.credential_id}>
                    {credential.secret_hint ? `${credential.credential_id} (${credential.secret_hint})` : credential.credential_id}
                  </option>
                ))}
              </select>
            </label>
            {credentialsQuery.isLoading ? <LoadingState label="Carregando credenciais do consumer..." /> : null}
            {credentialsQuery.isError ? <ErrorState message={credentialsQuery.error.message} /> : null}
            {consumerId && credentialsQuery.isSuccess && credentials.length === 0 ? (
              <p className="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">
                Este consumer nao possui credencial ativa. Crie uma credencial em Consumers antes de emitir o token.
              </p>
            ) : null}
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
              {selectedCredential?.secret_hint ? (
                <span className="mt-1 block text-xs text-slate-500">
                  A credencial selecionada deve usar um secret que termina com {selectedCredential.secret_hint}.
                </span>
              ) : null}
            </label>
            {!entraConfigured ? (
              <p className="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">
                A aquisição Microsoft exige HTTPS ou localhost e configuração VITE_ADMIN_ENTRA_*.
              </p>
            ) : null}
            <Button className="w-full" type="submit" disabled={isSubmitting || !entraConfigured || !selectedConsumer || !credentialId}>
              <ShieldCheck className="h-4 w-4" aria-hidden="true" />
              {isSubmitting ? 'Autenticando e validando...' : 'Entrar com Microsoft e emitir token'}
            </Button>
            <div className="rounded-md border border-border bg-muted/40 px-3 py-3 text-sm text-slate-700">
              <p className="font-semibold text-ink">O que usar no sistema externo</p>
              <p className="mt-2">
                O login Microsoft do painel serve apenas para provar a identidade humana. O token que funciona nas APIs operacionais e em outro sistema e o token opaco emitido pelo backend da plataforma.
              </p>
              <p className="mt-2">
                Nao use o token do Entra capturado no login do painel em <code>Authorize</code> do Swagger ou em chamadas operacionais. Ele nao substitui o token local emitido pelo microservico.
              </p>
            </div>
          </form>
        </Card>

        <div className="space-y-4">
          {error ? <ErrorState message={error} /> : null}
          {consumersQuery.isError ? <ErrorState message={consumersQuery.error.message} /> : null}
          {result ? (
            <Card>
              <div className="flex items-center gap-2 text-emerald-700">
                <CheckCircle2 className="h-5 w-5" aria-hidden="true" />
                <p className="font-semibold">Sessão validada em /api/auth/me</p>
              </div>
              <div className="mt-4 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-3 text-sm text-emerald-900">
                <p className="font-semibold">Token pronto para uso externo</p>
                <p className="mt-2">
                  O valor copiado em <strong>Copiar token</strong> e o bearer operacional correto para Swagger, Postman ou outro sistema integrado.
                </p>
                <p className="mt-2">
                  Use com <code>Authorization: Bearer &lt;token&gt;</code> e envie <code>X-Source-System</code> com o source system retornado abaixo.
                </p>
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
              <ol className="mt-3 list-decimal space-y-2 pl-5 text-sm text-slate-600">
                <li>Entre com Microsoft nesta tela para provar a identidade do usuario.</li>
                <li>O painel chama uma rota admin protegida, e o backend emite o token operacional com a credencial local da integracao.</li>
                <li>Copie o token opaco retornado e use esse valor no Swagger ou na aplicação integrada.</li>
                <li>Nao reutilize o token do Entra do login do painel como bearer operacional.</li>
              </ol>
            </Card>
          )}
        </div>
      </div>
    </>
  );
}

function consumerLabel(consumer: AdminConsumer): string {
  const name = text(consumer.display_name) || text(consumer.consumer_id) || text(consumer.source_system);
  const source = text(consumer.source_system);
  const id = text(consumer.consumer_id);

  if (source && id && id !== source) {
    return `${name} (${source})`;
  }

  return name;
}

function Info({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <dt className="text-xs font-semibold uppercase text-slate-500">{label}</dt>
      <dd className="mt-1 break-words font-medium text-ink">{value}</dd>
    </div>
  );
}

function text(value: unknown): string {
  return typeof value === 'string' ? value.trim() : '';
}

async function copyText(value: string): Promise<void> {
  if (window.isSecureContext && navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(value);

      return;
    } catch {
      // HTTP/IP environments can expose the API but reject clipboard writes.
    }
  }

  const textArea = document.createElement('textarea');
  textArea.value = value;
  textArea.setAttribute('readonly', '');
  textArea.style.position = 'fixed';
  textArea.style.opacity = '0';
  document.body.appendChild(textArea);
  textArea.focus();
  textArea.select();
  textArea.setSelectionRange(0, value.length);

  try {
    if (!document.execCommand('copy')) {
      throw new Error('Clipboard copy command was rejected.');
    }
  } finally {
    document.body.removeChild(textArea);
  }
}
