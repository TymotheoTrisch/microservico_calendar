import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, ArrowLeft, CalendarDays, Clock3, RefreshCw, ShieldCheck, Wrench } from 'lucide-react';
import { Link, useParams } from 'react-router-dom';
import { adminApi } from '../api/adminApi';
import { JsonPreview } from '../shared/components/JsonPreview';
import { PageHeader } from '../shared/components/PageHeader';
import { StatusBadge } from '../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../shared/components/States';
import { Button } from '../shared/components/ui/Button';
import { Card } from '../shared/components/ui/Card';
import { formatOperationalDateTime } from '../shared/formatters/dateTime';

type Tone = 'neutral' | 'success' | 'warning' | 'danger';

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
    mutationFn: (type) =>
      type === 'run' ? adminApi.runReconciliationAction(findingId) : adminApi.ignoreReconciliationFinding(findingId, 'Ignorado pelo detalhe do aviso.'),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-finding', findingId] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-findings'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-summary'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-reconciliation-alerts'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-event-telemetry'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
    },
  });

  const finding = query.data;
  const account = finding?.account ?? null;
  const event = finding?.event ?? null;
  const latestJob = finding?.latest_job ?? null;
  const evidenceEntries = finding?.evidence ? Object.entries(finding.evidence).slice(0, 8) : [];
  const completeFinding = finding ? organizeFindingDetails(finding as unknown as Record<string, unknown>) : null;

  return (
    <>
      <div className="mb-4">
        <Link className="inline-flex items-center gap-2 text-sm font-semibold text-accent" to="/admin/reconciliation">
          <ArrowLeft className="h-4 w-4" aria-hidden="true" />
          Voltar para reconciliação
        </Link>
      </div>
      <PageHeader title="Detalhe do aviso" description="Diagnóstico de reconciliação com contexto operacional, ação recomendada e evidências sob demanda." />

      <div className="space-y-5">
        {query.isLoading ? <LoadingState label="Carregando aviso..." /> : null}
        {query.isError ? <ErrorState message={query.error.message} /> : null}
        {action.isError ? <ErrorState message={action.error.message} /> : null}
        {action.isSuccess ? <Card className="border-emerald-200 bg-emerald-50 text-sm text-emerald-700">Ação registrada.</Card> : null}

        {finding ? (
          <>
            <Card className="space-y-5">
              <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge value={finding.severity} />
                    <StatusBadge value={finding.status ?? 'open'} />
                    {finding.safe_to_run ? <StatusBadge value="ação segura" /> : <StatusBadge value="revisão manual" />}
                  </div>
                  <h2 className="mt-3 text-2xl font-semibold text-ink">{finding.finding_code}</h2>
                  <TruncatedText value={finding.message ?? 'Aviso de reconciliação sem mensagem detalhada.'} className="mt-2 max-w-4xl text-sm text-slate-600" />
                  <TruncatedText value={finding.id ?? findingId} className="mt-2 max-w-full font-mono text-xs text-slate-500" />
                </div>
                <div className="flex flex-wrap gap-2">
                  {finding.safe_to_run ? (
                    <Button type="button" disabled={action.isPending} onClick={() => window.confirm('Executar ação segura deste aviso?') && action.mutate('run')}>
                      <Wrench className="h-4 w-4" aria-hidden="true" />
                      Executar ação
                    </Button>
                  ) : null}
                  {finding.status === 'open' || finding.status === undefined ? (
                    <Button variant="secondary" type="button" disabled={action.isPending} onClick={() => window.confirm('Ignorar este aviso?') && action.mutate('ignore')}>
                      Ignorar
                    </Button>
                  ) : null}
                  <Button type="button" variant="secondary" onClick={() => void query.refetch()}>
                    <RefreshCw className="h-4 w-4" aria-hidden="true" />
                    Recarregar
                  </Button>
                </div>
              </div>

              <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                <MetricCard icon={AlertTriangle} label="Severidade" value={translateSeverity(finding.severity)} tone={severityTone(finding.severity)} />
                <MetricCard icon={ShieldCheck} label="Status" value={translateStatus(finding.status ?? 'open')} tone={statusTone(finding.status)} />
                <MetricCard icon={Wrench} label="Ação recomendada" value={translateAction(finding.recommended_action)} tone={finding.safe_to_run ? 'success' : 'warning'} />
                <MetricCard icon={Clock3} label="Detectado" value={formatOperationalDateTime(finding.detected_at ?? finding.created_at)} />
              </div>
            </Card>

            <section className="grid gap-4 xl:grid-cols-[1.1fr_0.9fr]">
              <Card className="space-y-4">
                <SectionHeader title="Resumo do aviso" description="O que precisa ser avaliado e qual caminho operacional está disponível." />
                <div className="rounded-lg border border-border bg-muted/50 p-4">
                  <p className="text-sm font-semibold text-ink">{translateAction(finding.recommended_action)}</p>
                  <p className="mt-2 text-sm text-slate-600">{explainAction(finding.recommended_action, finding.safe_to_run)}</p>
                </div>
                <div className="grid gap-3 md:grid-cols-2">
                  <InfoBlock label="Responsável" value={finding.owner_email ?? account?.owner_email ?? '-'} />
                  <InfoBlock label="Resolvido em" value={formatOperationalDateTime(finding.resolved_at)} />
                  <InfoBlock label="Evento" value={event?.title ?? finding.calendar_event_id} link={finding.calendar_event_id ? `/admin/events/${finding.calendar_event_id}` : undefined} mono={!event?.title} />
                  <InfoBlock label="Conta Outlook" value={account?.owner_email ?? finding.calendar_account_id} mono={!account?.owner_email} />
                </div>
              </Card>

              <Card className="space-y-4">
                <SectionHeader title="Último job" description="Processamento mais recente relacionado ao aviso." />
                {latestJob ? (
                  <div className="space-y-3 rounded-lg border border-border p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <p className="font-semibold text-ink">{formatJobType(latestJob.job_type)}</p>
                      <StatusBadge value={latestJob.status ?? '-'} />
                    </div>
                    <InfoBlock label="Criado em" value={formatOperationalDateTime(latestJob.created_at)} />
                    <InfoBlock label="Finalizado em" value={formatOperationalDateTime(latestJob.finished_at)} />
                    {typeof latestJob.id === 'string' ? (
                      <Link className="inline-flex text-sm font-semibold text-accent hover:underline" to={`/admin/jobs/${latestJob.id}`}>
                        Abrir job
                      </Link>
                    ) : null}
                  </div>
                ) : (
                  <div className="rounded-lg border border-border bg-muted/50 p-4 text-sm text-slate-600">Nenhum job relacionado foi encontrado.</div>
                )}
              </Card>
            </section>

            <Card className="space-y-4">
              <SectionHeader title="Evidências principais" description="Campos relevantes extraídos do diagnóstico. Valores longos aparecem truncados com o conteúdo completo no mouse." />
              {evidenceEntries.length > 0 ? (
                <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                  {evidenceEntries.map(([key, value]) => (
                    <EvidenceBlock key={key} field={key} value={value} />
                  ))}
                </div>
              ) : (
                <div className="rounded-lg border border-border bg-muted/50 p-4 text-sm text-slate-600">Nenhuma evidência estruturada foi enviada para este aviso.</div>
              )}
            </Card>

            <Card className="space-y-4">
              <SectionHeader title="Dados técnicos" description="Registros completos ficam recolhidos para consulta avançada sem alongar a tela principal." />
              <div className="grid gap-3 xl:grid-cols-3">
                <JsonPreview title="Evidência completa" data={finding.evidence} />
                <JsonPreview title="Evento relacionado" data={finding.event} />
                <JsonPreview title="Conta relacionada" data={finding.account} />
              </div>
              <JsonPreview title="Aviso completo" data={completeFinding} layout="rows" />
            </Card>
          </>
        ) : null}
      </div>
    </>
  );
}

function MetricCard({ icon: Icon, label, value, tone = 'neutral' }: { icon: typeof CalendarDays; label: string; value: string; tone?: Tone }) {
  const toneClass = {
    neutral: 'border-slate-200 bg-slate-50 text-slate-700',
    success: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-700',
    danger: 'border-red-200 bg-red-50 text-red-700',
  }[tone];

  return (
    <div className="rounded-lg border border-border bg-white p-4">
      <div className="flex items-center gap-3">
        <span className={`inline-flex h-9 w-9 items-center justify-center rounded-md border ${toneClass}`}>
          <Icon className="h-4 w-4" aria-hidden="true" />
        </span>
        <div className="min-w-0">
          <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
          <TruncatedText value={value} className="mt-1 max-w-full font-semibold text-ink" />
        </div>
      </div>
    </div>
  );
}

function SectionHeader({ title, description }: { title: string; description: string }) {
  return (
    <div>
      <h2 className="text-base font-semibold text-ink">{title}</h2>
      <p className="mt-1 text-sm text-slate-600">{description}</p>
    </div>
  );
}

function InfoBlock({ label, value, mono = false, link }: { label: string; value: unknown; mono?: boolean; link?: string }) {
  const content = <TruncatedText value={value} className={`${mono ? 'font-mono text-xs' : 'text-sm'} max-w-full font-semibold text-ink`} />;

  return (
    <div className="min-w-0 rounded-lg border border-border bg-white p-3">
      <p className="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
      {link ? (
        <Link className="block text-accent hover:underline" to={link}>
          {content}
        </Link>
      ) : (
        content
      )}
    </div>
  );
}

function EvidenceBlock({ field, value }: { field: string; value: unknown }) {
  const repairPolicy = field === 'repair_policy' ? parseRepairPolicy(value) : null;

  if (repairPolicy) {
    return (
      <div className="min-w-0 rounded-lg border border-border bg-white p-3 md:col-span-2">
        <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{labelEvidence(field)}</p>
        <dl className="grid gap-3 sm:grid-cols-[10rem_minmax(0,1fr)]">
          <div>
            <dt className="text-xs font-semibold text-slate-500">Revisão manual</dt>
            <dd className="mt-1 text-sm font-semibold text-ink">{repairPolicy.manual_review ? 'Sim' : 'Não'}</dd>
          </div>
          <div className="min-w-0">
            <dt className="text-xs font-semibold text-slate-500">Motivo</dt>
            <dd className="mt-1 break-words text-sm font-semibold text-ink">{repairPolicy.reason ?? '-'}</dd>
          </div>
        </dl>
      </div>
    );
  }

  return <InfoBlock label={labelEvidence(field)} value={formatEvidenceValue(value)} mono={isTechnicalKey(field)} />;
}

function TruncatedText({ value, className = '' }: { value: unknown; className?: string }) {
  const text = value === null || value === undefined || value === '' ? '-' : String(value);
  return (
    <span className={`block truncate ${className}`} title={text}>
      {text}
    </span>
  );
}

function translateAction(value?: string | null): string {
  const labels: Record<string, string> = {
    reprocess_failed_job: 'Reprocessar job falho',
    rehydrate_event: 'Reidratar evento',
    run_range_sync: 'Executar sync por intervalo',
    mark_requires_manual_review: 'Revisão manual',
    refresh_publication_diagnostics: 'Atualizar diagnóstico',
    none: 'Nenhuma ação',
  };

  return value ? labels[value] ?? value : '-';
}

function explainAction(value: string | null | undefined, safeToRun?: boolean): string {
  const labels: Record<string, string> = {
    reprocess_failed_job: 'Existe um job falho relacionado e a plataforma pode tentar reenfileirar a execução.',
    rehydrate_event: 'O evento precisa ser reconstituído a partir das fontes locais antes de nova validação.',
    run_range_sync: 'Executa uma sincronização por intervalo para corrigir divergência de leitura local.',
    mark_requires_manual_review: 'A correção automática não é recomendada; alguém deve revisar o contexto antes de agir.',
    refresh_publication_diagnostics: 'Atualiza o diagnóstico de publicação para confirmar se a divergência ainda existe.',
    none: 'Nenhuma ação é necessária neste momento.',
  };

  return labels[value ?? ''] ?? (safeToRun ? 'A ação foi classificada como segura para execução pelo backend.' : 'O backend não marcou este aviso como seguro para execução automática.');
}

function translateStatus(value?: string | null): string {
  const labels: Record<string, string> = {
    open: 'Aberto',
    running_action: 'Executando ação',
    resolved: 'Resolvido',
    ignored: 'Ignorado',
    failed_repair: 'Reparo falhou',
    reopened: 'Reaberto',
  };

  return value ? labels[value] ?? value : '-';
}

function translateSeverity(value?: string | null): string {
  const labels: Record<string, string> = {
    critical: 'Crítica',
    error: 'Erro',
    warning: 'Atenção',
    info: 'Informação',
  };

  return value ? labels[value] ?? value : '-';
}

function severityTone(value: unknown): Tone {
  const severity = String(value ?? '').toLowerCase();
  if (['critical', 'error'].includes(severity)) {
    return 'danger';
  }
  if (severity === 'warning') {
    return 'warning';
  }
  return 'neutral';
}

function statusTone(value: unknown): Tone {
  const status = String(value ?? 'open').toLowerCase();
  if (status === 'resolved') {
    return 'success';
  }
  if (['failed_repair', 'reopened'].includes(status)) {
    return 'danger';
  }
  if (['open', 'running_action'].includes(status)) {
    return 'warning';
  }
  return 'neutral';
}

function formatJobType(value: unknown): string {
  const labels: Record<string, string> = {
    sync_full_account: 'Sync completo',
    sync_incremental_account: 'Sync incremental',
    sync_range_account: 'Sync por intervalo',
    sync_recover_account: 'Recuperação de sync',
    sync_account_archive: 'Arquivamento de conta',
    sync_job_reprocess: 'Reprocessamento',
  };
  const key = String(value ?? '');
  return labels[key] ?? (key || 'Job');
}

function labelEvidence(key: string): string {
  const labels: Record<string, string> = {
    expected_status: 'Status esperado',
    actual_status: 'Status atual',
    event_id: 'Evento',
    calendar_event_id: 'Evento',
    calendar_account_id: 'Conta',
    owner_email: 'Responsável',
    provider_event_id: 'Evento no provider',
    last_sync_at: 'Último sync',
    error_code: 'Código do erro',
    error_message: 'Mensagem do erro',
    repair_policy: 'Política de reparo',
  };

  return labels[key] ?? key.replace(/_/g, ' ');
}

function isTechnicalKey(key: string): boolean {
  return key.includes('id') || key.includes('code') || key.includes('token');
}

function formatEvidenceValue(value: unknown): string {
  if (typeof value === 'string') {
    return value;
  }
  if (value === null || value === undefined) {
    return '-';
  }
  if (typeof value === 'number' || typeof value === 'boolean') {
    return String(value);
  }
  return JSON.stringify(value);
}

function parseRepairPolicy(value: unknown): { manual_review: boolean; reason: string | null } | null {
  let policy = value;

  if (typeof policy === 'string') {
    try {
      policy = JSON.parse(policy);
    } catch {
      return null;
    }
  }

  if (!policy || typeof policy !== 'object' || Array.isArray(policy)) {
    return null;
  }

  const record = policy as Record<string, unknown>;
  if (typeof record.manual_review !== 'boolean') {
    return null;
  }

  return {
    manual_review: record.manual_review,
    reason: typeof record.reason === 'string' && record.reason !== '' ? record.reason : null,
  };
}

function organizeFindingDetails(finding: Record<string, unknown>): Record<string, unknown> {
  const groups: Array<[string, string[]]> = [
    ['identification', ['id', 'code', 'finding_code', 'calendar_event_id', 'calendar_account_id', 'owner_email']],
    ['diagnostic', ['severity', 'status', 'message']],
    ['recommended_handling', ['recommended_action', 'auto_repairable', 'safe_to_run']],
    ['timestamps', ['detected_at', 'resolved_at', 'created_at', 'updated_at']],
    ['evidence', ['evidence']],
    ['related_records', ['event', 'account', 'latest_job', 'links']],
  ];
  const groupedKeys = new Set(groups.flatMap(([, keys]) => keys));
  const organized = Object.fromEntries(groups.map(([group, keys]) => [group, pickDefined(finding, keys)]));
  const additionalData = Object.fromEntries(Object.entries(finding).filter(([key, value]) => !groupedKeys.has(key) && value !== undefined));

  return Object.keys(additionalData).length > 0 ? { ...organized, additional_data: additionalData } : organized;
}

function pickDefined(source: Record<string, unknown>, keys: string[]): Record<string, unknown> {
  return Object.fromEntries(keys.filter((key) => source[key] !== undefined).map((key) => [key, source[key]]));
}
