import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft } from 'lucide-react';
import { adminApi } from '../api/adminApi';
import { ActionPanel } from '../features/events/details/EventActionsPanel';
import { EventOverview } from '../features/events/details/EventOverviewPanel';
import { TelemetrySection } from '../features/events/details/EventTelemetrySection';
import { EventWorkspace } from '../features/events/details/EventWorkspace';
import type { EventAction, TelemetryOptions } from '../features/events/details/eventDetailsTypes';
import { ErrorState, LoadingState } from '../features/events/EventStates';
import { PageHeader } from '../shared/components/PageHeader';

export function EventDetailsPage() {
  const { id } = useParams();
  const eventId = id ?? '';
  const queryClient = useQueryClient();
  const [telemetryOptions, setTelemetryOptions] = useState<TelemetryOptions>({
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
    mutationFn: (type: EventAction) => {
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
    mutationFn: (input) =>
      input.type === 'run'
        ? adminApi.runReconciliationAction(input.id)
        : adminApi.ignoreReconciliationFinding(input.id, 'Ignorado pelo detalhe do evento.'),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-event-telemetry'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-findings'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
    },
  });

  const eventTitle = String(detail.data?.event.title ?? 'Detalhe de evento');

  return (
    <>
      <div className="mb-4">
        <Link className="inline-flex items-center gap-2 text-sm font-semibold text-accent" to="/admin/events">
          <ArrowLeft className="h-4 w-4" aria-hidden="true" />
          Voltar para eventos
        </Link>
      </div>

      <PageHeader title={eventTitle} description={eventId} />

      <div className="space-y-5">
        {detail.isLoading ? <LoadingState label="Carregando detalhe do evento..." /> : null}
        {detail.isError ? <ErrorState message={detail.error.message} /> : null}
        {action.isError ? <ErrorState message={action.error.message} /> : null}
        {reconciliationAnalyze.isError ? <ErrorState message={reconciliationAnalyze.error.message} /> : null}
        {reconciliationAction.isError ? <ErrorState message={reconciliationAction.error.message} /> : null}
        {action.isSuccess ? (
          <section className="rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
            Ação registrada: {action.data.operation}. {action.data.sync_job_id ? `Trabalho ${action.data.sync_job_id}. ` : ''}
            {action.data.next_step ?? ''}
          </section>
        ) : null}

        {detail.data ? (
          <>
            <EventOverview detail={detail.data} />
            <ActionPanel
              detail={detail.data}
              isPending={action.isPending}
              onAction={(type) => runEventAction(type)}
            />
            <EventWorkspace detail={detail.data} />
          </>
        ) : null}

        <TelemetrySection
          telemetry={telemetry}
          options={telemetryOptions}
          onOptionsChange={setTelemetryOptions}
          onRefresh={() => void telemetry.refetch()}
          reconciliationAnalyzePending={reconciliationAnalyze.isPending}
          reconciliationActionPending={reconciliationAction.isPending}
          onAnalyze={() => reconciliationAnalyze.mutate()}
          onFindingAction={(findingId, type) => reconciliationAction.mutate({ id: findingId, type })}
        />
      </div>
    </>
  );

  function runEventAction(type: EventAction) {
    const labels = {
      reprocess: 'reprocessar a última operação falha deste evento',
      rehydrate: 'criar trabalho de reidratação deste evento',
      repair: 'avaliar reparo de publicação deste evento',
    };

    if (window.confirm(`Confirmar ação: ${labels[type]}?`)) {
      action.mutate(type);
    }
  }
}
