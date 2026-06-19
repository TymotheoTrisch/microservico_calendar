import type { Dispatch, SetStateAction } from 'react';
import type { UseQueryResult } from '@tanstack/react-query';
import { Activity, SearchCheck } from 'lucide-react';
import { ErrorState, LoadingState } from '../EventStates';
import { TelemetryTimeline } from '../TelemetryTimeline';
import { Button } from '../../../shared/components/ui/Button';
import { JsonPreview } from '../../../shared/components/JsonPreview';
import { Section } from '../../../shared/components/Section';
import type { AdminEventTelemetry } from '../../../types/admin';
import { translateRecommendedAction } from './eventDetailsFormatters';
import type { TelemetryOptions } from './eventDetailsTypes';
import { RecordList, TruncatedValue } from './EventDetailPrimitives';

export function TelemetrySection({
  telemetry,
  options,
  onOptionsChange,
  onRefresh,
  reconciliationAnalyzePending,
  reconciliationActionPending,
  onAnalyze,
  onFindingAction,
}: {
  telemetry: UseQueryResult<AdminEventTelemetry, Error>;
  options: TelemetryOptions;
  onOptionsChange: Dispatch<SetStateAction<TelemetryOptions>>;
  onRefresh: () => void;
  reconciliationAnalyzePending: boolean;
  reconciliationActionPending: boolean;
  onAnalyze: () => void;
  onFindingAction: (id: string, type: 'run' | 'ignore') => void;
}) {
  const data = telemetry.data;

  return (
    <section className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="min-w-0">
          <h2 className="text-lg font-semibold text-ink">Telemetria</h2>
          <p className="text-sm text-slate-600">Linha do tempo, trabalhos, erros e auditoria relacionados ao evento.</p>
        </div>
        <div className="flex flex-wrap gap-3 text-sm text-slate-700">
          <label className="flex items-center gap-2">
            <input
              type="checkbox"
              checked={options.include_payload}
              onChange={(event) => onOptionsChange((current) => ({ ...current, include_payload: event.target.checked }))}
            />
            Payload técnico
          </label>
          <label className="flex items-center gap-2">
            <input
              type="checkbox"
              checked={options.include_audit}
              onChange={(event) => onOptionsChange((current) => ({ ...current, include_audit: event.target.checked }))}
            />
            Auditoria
          </label>
          <label className="flex items-center gap-2">
            <input
              type="checkbox"
              checked={options.include_errors}
              onChange={(event) => onOptionsChange((current) => ({ ...current, include_errors: event.target.checked }))}
            />
            Erros
          </label>
          <Button className="h-8 px-3" variant="secondary" type="button" onClick={onRefresh}>
            <Activity className="h-4 w-4" aria-hidden="true" />
            Recarregar
          </Button>
        </div>
      </div>

      {telemetry.isLoading ? <LoadingState label="Carregando telemetria..." /> : null}
      {telemetry.isError ? <ErrorState message={telemetry.error.message} /> : null}
      {data ? (
        <>
          <Section title="Linha do tempo operacional" className="shadow-sm">
            <TelemetryTimeline telemetry={data} />
          </Section>
          <div className="grid gap-4 xl:grid-cols-3">
            <RecordList title="Trabalhos" items={data.sync_jobs} empty="Nenhum trabalho relacionado encontrado." />
            <RecordList title="Erros de integração" items={data.integration_errors} empty="Nenhum erro de integração relacionado." />
            <RecordList title="Auditorias" items={data.audit_logs} empty="Nenhuma auditoria relacionada." />
          </div>
          <ReconciliationPanel
            telemetry={data}
            analyzePending={reconciliationAnalyzePending}
            actionPending={reconciliationActionPending}
            onAnalyze={onAnalyze}
            onFindingAction={onFindingAction}
          />
          <Section title="Telemetria completa" description="Listas completas recolhidas para consulta técnica." className="shadow-sm">
            <div className="grid gap-3">
              <JsonPreview title="Trabalhos completos" data={data.sync_jobs} />
              <JsonPreview title="Erros completos" data={data.integration_errors} />
              <JsonPreview title="Auditorias completas" data={data.audit_logs} />
              <JsonPreview title="Reconciliação completa" data={data.reconciliation ?? null} />
            </div>
          </Section>
        </>
      ) : null}
    </section>
  );
}

function ReconciliationPanel({
  telemetry,
  analyzePending,
  actionPending,
  onAnalyze,
  onFindingAction,
}: {
  telemetry: AdminEventTelemetry;
  analyzePending: boolean;
  actionPending: boolean;
  onAnalyze: () => void;
  onFindingAction: (id: string, type: 'run' | 'ignore') => void;
}) {
  const findings = telemetry.reconciliation?.findings ?? [];

  return (
    <Section
      title="Reconciliação"
      description="Achados locais, ação recomendada e execução segura quando disponível."
      className="shadow-sm"
      actions={(
        <Button className="h-8 px-3" type="button" variant="secondary" disabled={analyzePending} onClick={onAnalyze}>
          <SearchCheck className="h-4 w-4" aria-hidden="true" />
          Analisar
        </Button>
      )}
    >
      {findings.length > 0 ? (
        <div className="grid gap-3">
          {findings.map((finding, index) => (
            <div key={`${finding.code}-${index}`} className="min-w-0 rounded-md border border-border bg-slate-50 px-3 py-3 text-sm">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                  <TruncatedValue value={String(finding.finding_code ?? finding.code)} strong />
                  <TruncatedValue value={String(finding.message ?? finding.evidence?.message ?? '')} className="mt-1 text-slate-600" />
                  <TruncatedValue value={`Ação: ${translateRecommendedAction(finding.recommended_action ?? 'none')}`} className="mt-1 text-xs text-slate-500" />
                </div>
                <div className="flex flex-wrap gap-2">
                  {finding.safe_to_run && finding.id ? (
                    <Button className="h-8 px-2" type="button" disabled={actionPending} onClick={() => window.confirm('Executar ação segura deste finding?') && onFindingAction(finding.id as string, 'run')}>
                      Executar
                    </Button>
                  ) : null}
                  {finding.id && (finding.status === 'open' || !finding.status) ? (
                    <Button className="h-8 px-2" variant="secondary" type="button" disabled={actionPending} onClick={() => window.confirm('Ignorar este finding?') && onFindingAction(finding.id as string, 'ignore')}>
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
    </Section>
  );
}
