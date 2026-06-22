import { useState } from 'react';
import type { ReactNode } from 'react';
import { useMutation } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';

export function SecurityJwtInspectPage() {
  const [token, setToken] = useState('');
  const inspect = useMutation({ mutationFn: adminApi.inspectJwt });
  const result = inspect.data;
  const status = result ? tokenValidationStatus(result) : null;

  return (
    <>
      <PageHeader title="Validar token" description="Validação objetiva de sessão administrativa local e diagnóstico sanitizado de JWT Entra ou Graph." />
      <div className="space-y-4">
        <section className="rounded-md border border-border bg-surface p-4 shadow-panel">
          <label className="text-sm font-semibold text-ink" htmlFor="jwt-token">Token</label>
          <p className="mt-1 text-sm text-slate-500">
            Cole o token completo. O valor não é salvo nem exibido no resultado; a resposta informa se ele serve para autenticação local ou se foi apenas decodificado para diagnóstico.
          </p>
          <textarea
            id="jwt-token"
            className="mt-2 min-h-36 w-full rounded-md border border-border px-3 py-2 font-mono text-xs"
            value={token}
            onChange={(event) => setToken(event.target.value)}
            placeholder="Cole aqui uma sessão administrativa local, JWT Entra ou token Microsoft Graph."
          />
          <div className="mt-3 flex items-center gap-2">
            <Button type="button" disabled={inspect.isPending || token.trim() === ''} onClick={() => inspect.mutate(token)}>
              Validar token
            </Button>
            <Button type="button" variant="secondary" onClick={() => { setToken(''); inspect.reset(); }}>
              Limpar
            </Button>
          </div>
        </section>
        {inspect.isError ? <ErrorState message={inspect.error.message} /> : null}
        {result && status ? (
          <>
            <section className={`rounded-md border px-4 py-3 text-sm ${status.className}`}>
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <p className="font-semibold">{status.title}</p>
                  <p className="mt-1">{status.description}</p>
                </div>
                <StatusBadge value={status.badge} />
              </div>
            </section>
            <section className="grid gap-4 lg:grid-cols-3">
              <InfoCard title="Serve para autenticação?" description="Indica se o token foi validado contra o estado local necessário para autenticar uma chamada administrativa." value={status.authenticationLabel} />
              <InfoCard title="Tipo" description="Classificação do token: sessão admin local, JWT Entra, client credentials ou Microsoft Graph." value={String(result.token_type ?? '-')} />
              <InfoCard title="Nível de validação" description="Mostra se houve match local seguro ou apenas decodificação sem validar assinatura." value={String(result.validation_level ?? '-')} />
              <InfoCard title="Validade temporal" description="Considera expiração e not-before quando essas claims existem." value={<StatusBadge value={result.valid ? 'valid' : 'invalid'} />} />
              <InfoCard title="Assinatura" description="Para sessão local, o servidor valida pelo hash persistido. Para JWT, esta tela não valida assinatura." value={result.signature_verified ? 'validada localmente' : 'não validada'} />
              <InfoCard title="Audience" description="Recurso de destino declarado no token." value={String(result.audience ?? '-')} />
              <InfoCard title="Tenant" description="Tenant Microsoft Entra informado nas claims, quando existir." value={String(result.tenant ?? '-')} />
              <InfoCard title="App ID" description="Aplicação/cliente declarado em appid, azp ou client_id." value={String(result.appid ?? result.azp ?? '-')} />
              <InfoCard title="Usuário" description="Usuário declarado no token, quando houver claim de login humano." value={String(result.preferred_username ?? '-')} />
              <InfoCard title="Consumer" description="Consumer local encontrado pelo identificador técnico do token, se houver correspondência." value={consumerLabel(result.consumer)} />
              <InfoCard title="Admin local" description="Usuário administrativo local encontrado por e-mail ou object id, quando aplicável." value={adminUserLabel(result.admin_user)} />
              <InfoCard title="Avisos" description="Alertas de segurança ou limitação da inspeção." value={warningsLabel(result.warnings)} />
              <div className="lg:col-span-3">
                <JsonPreview title="Ver claims sanitizadas" data={result} />
              </div>
            </section>
          </>
        ) : null}
      </div>
    </>
  );
}

function InfoCard({ description, title, value }: { description: string; title: string; value: ReactNode }) {
  return (
    <div className="rounded-md border border-border bg-surface p-4 shadow-panel">
      <p className="text-xs font-semibold uppercase text-slate-500">{title}</p>
      <div className="mt-2 break-words text-sm font-semibold text-ink">{value}</div>
      <p className="mt-2 text-xs leading-5 text-slate-500">{description}</p>
    </div>
  );
}

function tokenValidationStatus(result: Record<string, unknown>): {
  authenticationLabel: string;
  badge: string;
  className: string;
  description: string;
  title: string;
} {
  const isValid = result.valid === true;
  const validationLevel = String(result.validation_level ?? '');
  const tokenType = String(result.token_type ?? '');

  if (isValid && validationLevel === 'server_hash_matched' && tokenType === 'admin_session') {
    return {
      authenticationLabel: 'Sim, para Admin API.',
      badge: 'valid',
      className: 'border-emerald-200 bg-emerald-50 text-emerald-800',
      title: 'Token válido para autenticação administrativa.',
      description: 'A sessão local foi encontrada pelo hash persistido, não está revogada e ainda não expirou.',
    };
  }

  if (!isValid || validationLevel === 'none') {
    return {
      authenticationLabel: 'Não.',
      badge: 'invalid',
      className: 'border-red-200 bg-red-50 text-red-800',
      title: 'Token inválido ou não reconhecido.',
      description: String(result.message ?? 'O token não corresponde a uma sessão local ativa e não pôde ser validado para autenticação.'),
    };
  }

  return {
    authenticationLabel: 'Não nesta tela.',
    badge: 'diagnostic',
    className: 'border-amber-200 bg-amber-50 text-amber-900',
    title: 'JWT decodificado somente para diagnóstico.',
    description: 'As claims foram lidas para ajudar na análise, mas a assinatura não foi validada aqui. Não use este resultado como prova de autenticação.',
  };
}

function consumerLabel(value: unknown): string {
  if (!value || typeof value !== 'object') return '-';
  const consumer = value as Record<string, unknown>;
  return `${String(consumer.consumer_id ?? '-')}${consumer.enabled === false ? ' (desabilitado)' : ''}`;
}

function adminUserLabel(value: unknown): string {
  if (!value || typeof value !== 'object') return '-';
  const user = value as Record<string, unknown>;
  return `${String(user.email ?? '-')}${user.status ? ` (${String(user.status)})` : ''}`;
}

function warningsLabel(value: unknown): string {
  if (!Array.isArray(value) || value.length === 0) return 'Sem avisos.';
  return value.filter((item): item is string => typeof item === 'string').join(' ');
}
