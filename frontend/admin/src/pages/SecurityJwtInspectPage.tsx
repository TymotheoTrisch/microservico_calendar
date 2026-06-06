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

  return (
    <>
      <PageHeader title="Inspecionar token" description="Diagnóstico sanitizado de JWT Entra, token Graph e sessão administrativa local." />
      <div className="space-y-4">
        <section className="rounded-md border border-border bg-surface p-4 shadow-panel">
          <label className="text-sm font-semibold text-ink" htmlFor="jwt-token">Token</label>
          <textarea
            id="jwt-token"
            className="mt-2 min-h-36 w-full rounded-md border border-border px-3 py-2 font-mono text-xs"
            value={token}
            onChange={(event) => setToken(event.target.value)}
            placeholder="Cole aqui o token para diagnosticar. O valor nao e salvo nem exibido no resultado."
          />
          <div className="mt-3 flex items-center gap-2">
            <Button type="button" disabled={inspect.isPending || token.trim() === ''} onClick={() => inspect.mutate(token)}>
              Inspecionar
            </Button>
            <Button type="button" variant="secondary" onClick={() => { setToken(''); inspect.reset(); }}>
              Limpar
            </Button>
          </div>
        </section>
        {inspect.isError ? <ErrorState message={inspect.error.message} /> : null}
        {result ? (
          <section className="grid gap-4 lg:grid-cols-3">
            <InfoCard title="Tipo" value={String(result.token_type ?? '-')} />
            <InfoCard title="Validade" value={<StatusBadge value={result.valid ? 'valid' : 'invalid'} />} />
            <InfoCard title="Assinatura" value={result.signature_verified ? 'validada localmente' : 'nao validada'} />
            <InfoCard title="Audience" value={String(result.audience ?? '-')} />
            <InfoCard title="Tenant" value={String(result.tenant ?? '-')} />
            <InfoCard title="App ID" value={String(result.appid ?? result.azp ?? '-')} />
            <InfoCard title="Usuario" value={String(result.preferred_username ?? '-')} />
            <InfoCard title="Consumer" value={consumerLabel(result.consumer)} />
            <InfoCard title="Admin local" value={adminUserLabel(result.admin_user)} />
            <div className="lg:col-span-3">
              <JsonPreview title="Ver claims sanitizadas" data={result} />
            </div>
          </section>
        ) : null}
      </div>
    </>
  );
}

function InfoCard({ title, value }: { title: string; value: ReactNode }) {
  return (
    <div className="rounded-md border border-border bg-surface p-4 shadow-panel">
      <p className="text-xs font-semibold uppercase text-slate-500">{title}</p>
      <div className="mt-2 break-words text-sm font-semibold text-ink">{value}</div>
    </div>
  );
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
