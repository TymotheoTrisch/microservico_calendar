import { useQuery } from '@tanstack/react-query';
import { adminApi } from '../api/adminApi';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { Card } from '../shared/components/ui/Card';
import { adminDisplayTimeZone, formatOperationalDateTime } from '../shared/formatters/dateTime';

export function HealthPage() {
  const health = useQuery({
    queryKey: ['admin-health'],
    queryFn: adminApi.health,
  });

  return (
    <>
      <PageHeader
        title="Saúde"
        description="Verificações da Admin API e dependências sem expor segredos ou credenciais."
      />

      {health.isError ? (
        <Card className="text-sm text-danger">{health.error.message}</Card>
      ) : (
        <div className="space-y-4">
          <Card className="grid gap-3 md:grid-cols-3">
            <Summary label="Ambiente" value={health.data?.environment ?? 'carregando'} />
            <Summary label="Versão" value={health.data?.version ?? 'carregando'} />
            <Summary label="Servidor UTC" value={health.data?.server_time_utc ?? health.data?.server_time ?? 'carregando'} />
            <Summary label="Timezone aplicação" value={health.data?.application_timezone ?? 'carregando'} />
            <Summary label="Timezone exibição" value={health.data?.display_timezone ?? adminDisplayTimeZone} />
            <Summary label="Horário exibido" value={health.data?.server_time ? formatOperationalDateTime(health.data.server_time, { variant: 'full' }) : 'carregando'} />
          </Card>

          <div className="grid gap-3">
            {(health.data?.checks ?? []).map((check) => (
              <Card key={check.name} className="flex items-center justify-between gap-4">
                <div>
                  <h2 className="font-semibold text-ink">{check.name}</h2>
                  <div className="mt-1 flex flex-wrap gap-2 text-sm text-slate-600">
                    {Object.entries(check.details ?? {}).length > 0
                      ? Object.entries(check.details).map(([key, value]) => (
                          <span key={key} className="rounded-md bg-muted px-2 py-1">
                            {key}: {String(value)}
                          </span>
                        ))
                      : <span>Sem detalhes adicionais.</span>}
                  </div>
                </div>
                <StatusBadge value={check.status} />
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
