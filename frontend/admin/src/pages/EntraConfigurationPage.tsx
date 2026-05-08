import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Card } from '../shared/components/ui/Card';

export function EntraConfigurationPage() {
  const query = useQuery({ queryKey: ['admin-entra-configuration'], queryFn: adminApi.entraConfiguration });

  return (
    <>
      <PageHeader title="Configuração Entra" description="Conferência sanitizada de autenticação Entra JWT e classificação organizacional. Segredos nunca são exibidos." />
      {query.isLoading ? <LoadingState label="Carregando configuração..." /> : null}
      {query.isError ? <ErrorState message={query.error.message} /> : null}
      {query.data ? (
        <div className="space-y-4">
          <div className="grid gap-4 md:grid-cols-3">
            <ConfigCard title="Tenant" active={Boolean(query.data.tenant_configured)} />
            <ConfigCard title="Audience JWT" active={Boolean(query.data.jwt_audience_configured)} />
            <ConfigCard title="Client Graph" active={Boolean(query.data.graph_client_configured)} />
          </div>
          <JsonPreview title="Configuração sanitizada" data={query.data} defaultOpen />
        </div>
      ) : null}
    </>
  );
}

function ConfigCard({ title, active }: { title: string; active: boolean }) {
  return (
    <Card>
      <p className="text-sm text-slate-600">{title}</p>
      <div className="mt-2"><StatusBadge value={active ? 'configured' : 'not_configured'} /></div>
    </Card>
  );
}
