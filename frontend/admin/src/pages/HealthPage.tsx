import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { PageHeader } from '../shared/components/PageHeader';
import { Card } from '../shared/components/ui/Card';

export function HealthPage() {
  const health = useQuery({
    queryKey: ['admin-health'],
    queryFn: adminApi.health,
  });

  return (
    <>
      <PageHeader
        title="Health"
        description="Checks iniciais da Admin API e dependencias sem expor segredos ou credenciais."
      />

      {health.isError ? (
        <Card className="text-sm text-danger">{health.error.message}</Card>
      ) : (
        <div className="space-y-4">
          <Card className="grid gap-3 md:grid-cols-3">
            <Summary label="Ambiente" value={health.data?.environment ?? 'carregando'} />
            <Summary label="Versao" value={health.data?.version ?? 'carregando'} />
            <Summary label="Horario do servidor" value={health.data?.server_time ?? 'carregando'} />
          </Card>

          <div className="grid gap-3">
            {(health.data?.checks ?? []).map((check) => (
              <Card key={check.name} className="flex items-center justify-between gap-4">
                <div>
                  <h2 className="font-semibold text-ink">{check.name}</h2>
                  <p className="text-sm text-slate-600">{JSON.stringify(check.details)}</p>
                </div>
                <span className="rounded-md bg-muted px-3 py-1 text-sm font-medium text-ink">{check.status}</span>
              </Card>
            ))}
          </div>
        </div>
      )}
    </>
  );
}

function Summary({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <p className="text-sm text-slate-600">{label}</p>
      <p className="mt-1 break-words font-semibold text-ink">{value}</p>
    </div>
  );
}
