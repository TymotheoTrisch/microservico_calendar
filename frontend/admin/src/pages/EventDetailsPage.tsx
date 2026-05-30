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
import { formatOperationalDateTime } from '../shared/formatters/dateTime';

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
              {(() => {
                const actionState = eventActionState(detail.data);
                return (
                  <>
              <div>
                <h2 className="text-lg font-semibold text-ink">Ações operacionais</h2>
                <p className="mt-1 text-sm text-slate-600">
                  Use somente para suporte. As ações criam jobs ou bloqueiam reparos inseguros com auditoria.
                </p>
              </div>
              <div className="flex flex-wrap gap-2">
                {actionState.canReprocess ? (
                  <Button type="button" disabled={action.isPending} onClick={() => runEventAction('reprocess')}>
                    Reprocessar operação falha
                  </Button>
                ) : null}
                {actionState.canRehydrate ? (
                <Button type="button" variant="secondary" disabled={action.isPending} title="Busca novamente os dados completos no Graph via job para corrigir evento incompleto." onClick={() => runEventAction('rehydrate')}>
                  Reidratar dados
                </Button>
                ) : null}
                <Button type="button" variant="danger" disabled={action.isPending || !actionState.canRepair} title={actionState.canRepair ? 'Avalia reparo seguro sem recriar Graph às cegas.' : 'Ação indisponível: não há estratégia segura para recriar/corrigir vínculo Graph.'} onClick={() => runEventAction('repair')}>
                  Reparar publicação
                </Button>
              </div>
              <p className="text-xs text-slate-500">Ação recomendada: {translateRecommendedAction(detail.data.summary.recommended_action)}</p>
              {!actionState.canReprocess ? <p className="text-xs text-slate-500">Reprocessamento só aparece quando há operação falha reprocessável.</p> : null}
              <p className="text-xs text-slate-500">Reidratar dados busca novamente os dados completos no Graph via job para corrigir evento incompleto.</p>
                  </>
                );
              })()}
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
              <OperationalRecord title="Publicação" data={detail.data.publication} empty="Nenhuma publicação relacionada." />
              <OperationalRecord title="Diagnostics de publicação" data={detail.data.publication_diagnostics} empty="Nenhum diagnostic de publicação relacionado." />
              <OperationalRecord title="Link Graph" data={detail.data.event_link} empty="Nenhum vínculo Graph relacionado." />
              <OperationalRecord title="Job mais recente" data={detail.data.latest_sync_job} empty="Nenhum job relacionado encontrado." />
              <OperationalRecord title="Último erro de integração" data={detail.data.latest_integration_error} empty="Nenhum erro de integração relacionado." />
              <OperationalRecord title="Última auditoria" data={detail.data.latest_audit_log} empty="Nenhuma auditoria relacionada." />
            </div>
            <JsonPreview title="Ver payload técnico do evento" data={detail.data} />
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
                <OperationalList title="Jobs" items={telemetry.data.sync_jobs} empty="Nenhum job relacionado encontrado." />
                <OperationalList title="Erros de integração" items={telemetry.data.integration_errors} empty="Nenhum erro de integração relacionado." />
                <OperationalList title="Auditorias" items={telemetry.data.audit_logs} empty="Nenhuma auditoria relacionada." />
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
                <JsonPreview title="Ver payload técnico de reconciliação" data={telemetry.data.reconciliation ?? reconciliationAnalyze.data ?? null} />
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

function eventActionState(detail: { summary: { has_failed_operation: boolean; recommended_action: string }; publication_diagnostics: Record<string, unknown> | null; event: Record<string, unknown> }) {
  const diagnostics = detail.publication_diagnostics ?? {};
  const flags = Array.isArray(diagnostics.flags) ? diagnostics.flags.map(String) : [];
  const metadata = typeof detail.event.metadata === 'object' && detail.event.metadata !== null ? detail.event.metadata as Record<string, unknown> : {};

  return {
    canReprocess: detail.summary.has_failed_operation && detail.summary.recommended_action === 'reprocess_failed_job',
    canRehydrate:
      detail.summary.recommended_action === 'rehydrate_event'
      || flags.includes('graph_payload_limited')
      || flags.includes('external_event_incomplete')
      || metadata.graph_payload_limited === true
      || metadata.graph_payload_limited === 'true',
    canRepair: detail.summary.recommended_action === 'repair_missing_graph_link',
  };
}

function OperationalRecord({ title, data, empty }: { title: string; data: Record<string, unknown> | null; empty: string }) {
  const entries = data ? Object.entries(data).filter(([, value]) => value !== null && value !== undefined && typeof value !== 'object').slice(0, 8) : [];

  return (
    <Card>
      <h2 className="text-sm font-semibold text-ink">{title}</h2>
      {entries.length > 0 ? (
        <dl className="mt-3 grid gap-2 text-sm">
          {entries.map(([key, value]) => (
            <div key={key} className="grid gap-1 md:grid-cols-[160px_1fr]">
              <dt className="text-slate-500">{key}</dt>
              <dd className="break-words font-medium text-ink">{formatOperationalRecordValue(key, value)}</dd>
            </div>
          ))}
        </dl>
      ) : (
        <p className="mt-2 text-sm text-slate-600">{empty}</p>
      )}
    </Card>
  );
}

function OperationalList({ title, items, empty }: { title: string; items: Record<string, unknown>[]; empty: string }) {
  return (
    <Card>
      <h3 className="text-sm font-semibold text-ink">{title}</h3>
      {items.length > 0 ? (
        <div className="mt-3 space-y-2">
          {items.slice(0, 5).map((item, index) => (
            <div key={String(item.id ?? index)} className="rounded-md border border-border p-2 text-sm">
              <p className="font-medium text-ink">{String(item.job_type ?? item.operation ?? item.error_code ?? item.id ?? 'Registro')}</p>
              <p className="text-xs text-slate-500">{formatOperationalListSubtitle(item)}</p>
            </div>
          ))}
        </div>
      ) : (
        <p className="mt-2 text-sm text-slate-600">{empty}</p>
      )}
    </Card>
  );
}

function formatOperationalRecordValue(key: string, value: unknown): string {
  if (['created_at', 'updated_at', 'started_at', 'completed_at', 'finished_at', 'last_synced_at'].includes(key)) {
    return formatOperationalDateTime(value);
  }

  return String(value);
}

function formatOperationalListSubtitle(item: Record<string, unknown>): string {
  if (item.status != null) {
    return String(item.status);
  }

  return formatOperationalDateTime(item.created_at ?? item.updated_at);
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
