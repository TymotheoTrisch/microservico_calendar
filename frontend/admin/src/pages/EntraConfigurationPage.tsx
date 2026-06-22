import { RefreshCw } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { Card } from '../shared/components/ui/Card';
import type { AdminEntraConfiguration } from '../types/admin';

export function EntraConfigurationPage() {
  const query = useQuery({
    queryKey: ['admin-entra-configuration'],
    queryFn: adminApi.entraConfiguration,
    staleTime: 30000,
  });

  return (
    <>
      <PageHeader title="Microsoft Entra" description="Configuração sanitizada das superfícies Microsoft usadas pela plataforma." />

      <div className="space-y-4">
        <div className="flex justify-end">
          <Button type="button" variant="secondary" disabled={query.isFetching} onClick={() => void query.refetch()}>
            <RefreshCw className={query.isFetching ? 'h-4 w-4 animate-spin' : 'h-4 w-4'} />
            {query.isFetching ? 'Verificando...' : 'Verificar configuração'}
          </Button>
        </div>

        {query.isLoading ? <LoadingState label="Verificando configuração Entra..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}

        {query.data ? (
          <>
            <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
              {configurationItems(query.data).map((item) => (
                <Card key={item.label} className="h-full">
                  <ConfigItem label={item.label} configured={item.configured} detail={item.detail} />
                </Card>
              ))}
            </div>

            <Card>
              <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                  <h2 className="text-base font-semibold text-ink">Classificação organizacional</h2>
                  <p className="mt-1 text-sm text-slate-600">Prefixos usados para identificar equipes e setores.</p>
                </div>
                <StatusBadge value={hasOrganizationRules(query.data) ? 'configured' : 'not_configured'} />
              </div>
              <div className="mt-4 grid gap-4 md:grid-cols-3">
                <Info label="Prefixos de equipe" value={query.data.organization_resolution.team_prefixes.length} />
                <Info label="Prefixos de setor" value={query.data.organization_resolution.sector_prefixes.length} />
                <Info label="Regras ativas" value={query.data.organization_resolution.rules?.length ?? 0} />
                <Info label="Cache" value={formatDuration(query.data.organization_resolution.cache_seconds)} />
                <Info label="Auto-resolução" value={query.data.organization_resolution.enabled === false ? 'Desabilitada' : 'Habilitada'} />
              </div>
            </Card>

            <Card>
              <JsonPreview title="Configuração sanitizada completa" data={query.data} layout="rows" />
            </Card>
          </>
        ) : null}
      </div>
    </>
  );
}

function ConfigItem({ label, configured, detail }: { label: string; configured: boolean; detail: string }) {
  return (
    <div className="min-w-0">
      <div className="flex items-center justify-between gap-3">
        <p className="text-sm font-medium text-slate-600">{label}</p>
        <StatusBadge value={configured ? 'configured' : 'not_configured'} />
      </div>
      <p className="mt-2 text-sm text-slate-500">{detail}</p>
    </div>
  );
}

function Info({ label, value }: { label: string; value: string | number }) {
  return (
    <div>
      <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
      <p className="mt-1 text-sm font-semibold text-ink">{value}</p>
    </div>
  );
}

function configurationItems(data: AdminEntraConfiguration) {
  return [
    { label: 'Tenant', configured: data.tenant_configured, detail: 'Tenant Microsoft definido.' },
    { label: 'Audience JWT admin', configured: data.jwt_audience_configured, detail: `JWKS em cache por ${formatDuration(data.jwks_cache_seconds)}.` },
    { label: 'Client Graph', configured: data.graph_client_configured, detail: 'Client e secret Graph presentes.' },
    { label: 'Segredos', configured: !data.secrets_visible, detail: data.secrets_visible ? 'Atenção: resposta expõe segredos.' : 'Nenhum segredo é exibido.' },
  ];
}

function hasOrganizationRules(data: AdminEntraConfiguration): boolean {
  return (data.organization_resolution.rules?.length ?? 0) > 0
    || data.organization_resolution.team_prefixes.length > 0
    || data.organization_resolution.sector_prefixes.length > 0;
}

function formatDuration(seconds: number): string {
  if (seconds < 60) return `${seconds} s`;
  if (seconds % 3600 === 0) return `${seconds / 3600} h`;
  return `${Math.round(seconds / 60)} min`;
}
