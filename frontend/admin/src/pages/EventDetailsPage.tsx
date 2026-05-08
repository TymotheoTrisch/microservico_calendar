import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft } from 'lucide-react';
import { adminApi } from '../api/adminApi';
import { EventStatusBadge, SourceSystemBadge } from '../features/events/EventBadges';
import { ErrorState, LoadingState } from '../features/events/EventStates';
import { EventSummaryCards } from '../features/events/EventSummaryCards';
import { JsonPreview } from '../features/events/JsonPreview';
import { TelemetryTimeline } from '../features/events/TelemetryTimeline';
import { PageHeader } from '../shared/components/PageHeader';
import { Button } from '../shared/components/ui/Button';
import { Card } from '../shared/components/ui/Card';

export function EventDetailsPage() {
  const { id } = useParams();
  const eventId = id ?? '';
  const queryClient = useQueryClient();
  const [telemetryOptions, setTelemetryOptions] = useState({
    include_payload: false,
    include_audit: true,
    include_errors: true,
    limit: 20,
  });

  const detail = useQuery({
    queryKey: ['admin-event-detail', eventId],
    queryFn: () => adminApi.event(eventId),
    enabled: eventId !== '',
  });
  const telemetry = useQuery({
    queryKey: ['admin-event-telemetry', eventId, telemetryOptions],
    queryFn: () => adminApi.eventTelemetry(eventId, telemetryOptions),
    enabled: eventId !== '',
  });
  const action = useMutation({
    mutationFn: (type: 'reprocess' | 'rehydrate' | 'repair') => {
      if (type === 'reprocess') return adminApi.reprocessEvent(eventId);
      if (type === 'rehydrate') return adminApi.rehydrateEvent(eventId);
      return adminApi.repairEventPublication(eventId);
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-event-detail', eventId] });
      await queryClient.invalidateQueries({ queryKey: ['admin-event-telemetry'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
    },
  });
  const reconciliationAnalyze = useMutation({
    mutationFn: () => adminApi.analyzeReconciliationEvent(eventId),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-event-telemetry'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-findings'] });
    },
  });
  const reconciliationAction = useMutation<unknown, Error, { id: string; type: 'run' | 'ignore' }>({
    mutationFn: (input: { id: string; type: 'run' | 'ignore' }) =>
      input.type === 'run' ? adminApi.runReconciliationAction(input.id) : adminApi.ignoreReconciliationFinding(input.id, 'Ignorado pelo detalhe do evento.'),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-event-telemetry'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-findings'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
    },
  });

  return (
    <>
      <div className="mb-4">
        <Link className="inline-flex items-center gap-2 text-sm font-semibold text-accent" to="/admin/events">
          <ArrowLeft className="h-4 w-4" aria-hidden="true" />
          Voltar para eventos
        </Link>
      </div>

      <PageHeader title="Detalhe de Evento" description={eventId} />

      <div className="space-y-5">
        {detail.isLoading ? <LoadingState label="Carregando detalhe do evento..." /> : null}
        {detail.isError ? <ErrorState message={detail.error.message} /> : null}
        {action.isError ? <ErrorState message={action.error.message} /> : null}
        {reconciliationAnalyze.isError ? <ErrorState message={reconciliationAnalyze.error.message} /> : null}
        {reconciliationAction.isError ? <ErrorState message={reconciliationAction.error.message} /> : null}
        {action.isSuccess ? (
          <Card className="border-emerald-200 bg-emerald-50 text-sm text-emerald-700">
            Ação registrada: {action.data.operation}. {action.data.sync_job_id ? `Job ${action.data.sync_job_id}. ` : ''}
            {action.data.next_step ?? ''}
          </Card>
        ) : null}

        {detail.data ? (
          <>
            <EventSummaryCards detail={detail.data} />
            <Card className="space-y-3">
              <div>
                <h2 className="text-lg font-semibold text-ink">Ações operacionais</h2>
                <p className="mt-1 text-sm text-slate-600">
                  Use somente para suporte. As ações criam jobs ou bloqueiam reparos inseguros com auditoria.
                </p>
              </div>
              <div className="flex flex-wrap gap-2">
                <Button type="button" disabled={action.isPending} onClick={() => runEventAction('reprocess')}>
                  Reprocessar operação falha
                </Button>
                <Button type="button" variant="secondary" disabled={action.isPending} onClick={() => runEventAction('rehydrate')}>
                  Reidratar dados
                </Button>
                <Button type="button" variant="danger" disabled={action.isPending} onClick={() => runEventAction('repair')}>
                  Reparar publicação
                </Button>
              </div>
              <p className="text-xs text-slate-500">Ação recomendada: {translateRecommendedAction(detail.data.summary.recommended_action)}</p>
            </Card>
            <Card>
              <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <Field label="Titulo" value={String(detail.data.event.title ?? '')} />
                <Field label="Owner" value={String(detail.data.event.owner_email ?? 'sem owner')} />
                <Field label="Conta" value={String(detail.data.event.calendar_account_id ?? 'sem conta')} />
                <Field label="Timezone" value={String(detail.data.event.timezone ?? 'sem timezone')} />
                <Field label="Inicio" value={formatDate(String(detail.data.event.starts_at ?? ''))} />
                <Field label="Fim" value={formatDate(String(detail.data.event.ends_at ?? ''))} />
                <div>
                  <p className="text-sm text-slate-600">Source</p>
                  <div className="mt-2">
                    <SourceSystemBadge value={String(detail.data.event.source_system ?? '')} />
                  </div>
                </div>
                <div>
                  <p className="text-sm text-slate-600">Status</p>
                  <div className="mt-2">
                    <EventStatusBadge value={String(detail.data.event.status ?? '')} />
                  </div>
                </div>
              </div>
            </Card>

            <div className="grid gap-4 xl:grid-cols-2">
              <JsonPreview title="Publication" data={detail.data.publication} defaultOpen />
              <JsonPreview title="Publication diagnostics" data={detail.data.publication_diagnostics} defaultOpen />
              <JsonPreview title="Event link" data={detail.data.event_link} />
              <JsonPreview title="Latest sync job" data={detail.data.latest_sync_job} />
              <JsonPreview title="Latest integration error" data={detail.data.latest_integration_error} />
              <JsonPreview title="Latest audit log" data={detail.data.latest_audit_log} />
            </div>
          </>
        ) : null}

        <section className="space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 className="text-lg font-semibold text-ink">Telemetry</h2>
              <p className="text-sm text-slate-600">Timeline, jobs, erros e auditoria relacionados ao evento.</p>
            </div>
            <div className="flex flex-wrap gap-3 text-sm text-slate-700">
              <label className="flex items-center gap-2">
                <input
                  type="checkbox"
                  checked={telemetryOptions.include_payload}
                  onChange={(event) => setTelemetryOptions((current) => ({ ...current, include_payload: event.target.checked }))}
                />
                Payload
              </label>
              <label className="flex items-center gap-2">
                <input
                  type="checkbox"
                  checked={telemetryOptions.include_audit}
                  onChange={(event) => setTelemetryOptions((current) => ({ ...current, include_audit: event.target.checked }))}
                />
                Audit
              </label>
              <label className="flex items-center gap-2">
                <input
                  type="checkbox"
                  checked={telemetryOptions.include_errors}
                  onChange={(event) => setTelemetryOptions((current) => ({ ...current, include_errors: event.target.checked }))}
                />
                Errors
              </label>
              <Button className="h-8 px-3" variant="secondary" type="button" onClick={() => void telemetry.refetch()}>
                Recarregar
              </Button>
            </div>
          </div>

          {telemetry.isLoading ? <LoadingState label="Carregando telemetry..." /> : null}
          {telemetry.isError ? <ErrorState message={telemetry.error.message} /> : null}
          {telemetry.data ? (
            <>
              <TelemetryTimeline telemetry={telemetry.data} />
              <div className="grid gap-4 xl:grid-cols-3">
                <JsonPreview title="Jobs" data={telemetry.data.sync_jobs} />
                <JsonPreview title="Integration errors" data={telemetry.data.integration_errors} />
                <JsonPreview title="Audit logs" data={telemetry.data.audit_logs} />
              </div>
              <Card className="space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <h3 className="text-base font-semibold text-ink">Reconciliação</h3>
                    <p className="text-sm text-slate-600">
                      Achados locais, ação recomendada e execução segura quando disponível.
                    </p>
                  </div>
                  <Button
                    className="h-8 px-3"
                    type="button"
                    variant="secondary"
                    disabled={reconciliationAnalyze.isPending}
                    onClick={() => reconciliationAnalyze.mutate()}
                  >
                    Analisar agora
                  </Button>
                </div>
                {telemetry.data.reconciliation?.findings?.length ? (
                  <div className="space-y-2">
                    {telemetry.data.reconciliation.findings.map((finding, index) => (
                      <div key={`${finding.code}-${index}`} className="rounded-md border border-border p-3 text-sm">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                          <div>
                            <p className="font-semibold text-ink">{finding.finding_code ?? finding.code}</p>
                            <p className="text-slate-600">{finding.message ?? String(finding.evidence?.message ?? '')}</p>
                            <p className="mt-1 text-xs text-slate-500">Ação: {translateRecommendedAction(finding.recommended_action ?? 'none')}</p>
                          </div>
                          <div className="flex flex-wrap gap-2">
                            {finding.safe_to_run && finding.id ? (
                              <Button className="h-8 px-2" type="button" disabled={reconciliationAction.isPending} onClick={() => window.confirm('Executar ação segura deste finding?') && reconciliationAction.mutate({ id: finding.id as string, type: 'run' })}>
                                Executar
                              </Button>
                            ) : null}
                            {finding.id && (finding.status === 'open' || !finding.status) ? (
                              <Button className="h-8 px-2" variant="secondary" type="button" disabled={reconciliationAction.isPending} onClick={() => window.confirm('Ignorar este finding?') && reconciliationAction.mutate({ id: finding.id as string, type: 'ignore' })}>
                                Ignorar
                              </Button>
                            ) : null}
                          </div>
                        </div>
                      </div>
                    ))}
                  </div>
                ) : (
                  <p className="text-sm text-slate-600">Nenhum finding atual de reconciliação para este evento.</p>
                )}
                <JsonPreview title="Resumo de reconciliação" data={telemetry.data.reconciliation ?? reconciliationAnalyze.data ?? null} />
              </Card>
            </>
          ) : null}
        </section>
      </div>
    </>
  );

  function runEventAction(type: 'reprocess' | 'rehydrate' | 'repair') {
    const labels = {
      reprocess: 'reprocessar a última operação falha deste evento',
      rehydrate: 'criar job de reidratação deste evento',
      repair: 'avaliar reparo de publicação deste evento',
    };

    if (window.confirm(`Confirmar ação: ${labels[type]}?`)) {
      action.mutate(type);
    }
  }
}

function Field({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <p className="text-sm text-slate-600">{label}</p>
      <p className="mt-1 break-words font-semibold text-ink">{value}</p>
    </div>
  );
}

function formatDate(value: string): string {
  if (!value) {
    return 'sem data';
  }

  return new Intl.DateTimeFormat('pt-BR', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(new Date(value));
}

function translateRecommendedAction(value: string): string {
  const labels: Record<string, string> = {
    none: 'Nenhuma ação',
    wait_for_worker: 'Aguardar worker',
    reprocess_failed_job: 'Reprocessar job falho',
    repair_missing_graph_link: 'Reparar link Graph ausente',
    check_publication_error: 'Verificar erro de publicação',
    run_range_sync: 'Executar sync por intervalo',
    event_already_deleted: 'Evento já excluído',
  };

  return labels[value] ?? value;
}
