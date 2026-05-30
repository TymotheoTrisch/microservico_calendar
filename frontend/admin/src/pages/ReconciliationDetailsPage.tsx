import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft } from 'lucide-react';
import { Link, useParams } from 'react-router-dom';
import { adminApi } from '../api/adminApi';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { Card } from '../shared/components/ui/Card';
import { formatOperationalDateTime } from '../shared/formatters/dateTime';

export function ReconciliationDetailsPage() {
  const { id } = useParams();
  const findingId = id ?? '';
  const queryClient = useQueryClient();
  const query = useQuery({
    queryKey: ['admin-reconciliation-finding', findingId],
    queryFn: () => adminApi.reconciliationFinding(findingId),
    enabled: findingId !== '',
  });
  const action = useMutation<unknown, Error, 'run' | 'ignore'>({
    mutationFn: (type: 'run' | 'ignore') =>
      type === 'run' ? adminApi.runReconciliationAction(findingId) : adminApi.ignoreReconciliationFinding(findingId, 'Ignorado pelo detalhe do finding.'),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-finding', findingId] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-findings'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-event-telemetry'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
    },
  });

  return (
    <>
      <div className="mb-4">
        <Link className="inline-flex items-center gap-2 text-sm font-semibold text-accent" to="/admin/reconciliation">
          <ArrowLeft className="h-4 w-4" aria-hidden="true" />
          Voltar para reconciliação
        </Link>
      </div>
      <PageHeader title="Detalhe do Finding" description={findingId} />

      <div className="space-y-4">
        {query.isLoading ? <LoadingState label="Carregando finding..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {action.isError ? <ErrorState message={action.error.message} /> : null}
        {action.isSuccess ? <Card className="border-emerald-200 bg-emerald-50 text-sm text-emerald-700">Ação registrada.</Card> : null}

        {query.data ? (
          <>
            <Card className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
              <Field label="Código" value={query.data.finding_code} />
              <div>
                <p className="text-sm text-slate-600">Severidade</p>
                <div className="mt-2"><StatusBadge value={query.data.severity} /></div>
              </div>
              <div>
                <p className="text-sm text-slate-600">Status</p>
                <div className="mt-2"><StatusBadge value={query.data.status ?? 'open'} /></div>
              </div>
              <Field label="Ação recomendada" value={query.data.recommended_action ?? '-'} />
              <Field label="Owner" value={query.data.owner_email ?? String(query.data.account?.owner_email ?? '-')} />
              <Field label="Conta" value={query.data.calendar_account_id ?? '-'} />
              <Field label="Detectado em" value={formatOperationalDateTime(query.data.detected_at ?? query.data.created_at)} />
              <Field label="Resolvido em" value={formatOperationalDateTime(query.data.resolved_at)} />
            </Card>

            <Card className="space-y-3">
              <h2 className="text-lg font-semibold text-ink">Ações</h2>
              <div className="flex flex-wrap gap-2">
                {query.data.safe_to_run ? (
                  <Button type="button" disabled={action.isPending} onClick={() => window.confirm('Executar ação segura deste finding?') && action.mutate('run')}>
                    Executar ação segura
                  </Button>
                ) : null}
                {query.data.status === 'open' ? (
                  <Button variant="secondary" type="button" disabled={action.isPending} onClick={() => window.confirm('Ignorar este finding?') && action.mutate('ignore')}>
                    Ignorar finding
                  </Button>
                ) : null}
                {query.data.calendar_event_id ? (
                  <Link className="inline-flex h-10 items-center rounded-md border border-border px-3 text-sm font-semibold text-ink hover:bg-muted" to={`/admin/events/${query.data.calendar_event_id}`}>
                    Abrir evento
                  </Link>
                ) : null}
              </div>
            </Card>

            <div className="grid gap-4 xl:grid-cols-2">
              <JsonPreview title="Evidence" data={query.data.evidence} defaultOpen />
              <JsonPreview title="Evento" data={query.data.event} />
              <JsonPreview title="Conta" data={query.data.account} />
              <JsonPreview title="Finding completo" data={query.data} />
            </div>
          </>
        ) : null}
      </div>
    </>
  );
}

function Field({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <p className="text-sm text-slate-600">{label}</p>
      <p className="mt-1 break-words font-semibold text-ink">{value}</p>
    </div>
  );
}
