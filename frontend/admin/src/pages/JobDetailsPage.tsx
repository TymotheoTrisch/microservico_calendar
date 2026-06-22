import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, CalendarDays, Clock3, Database, FileText, RefreshCw, RotateCcw, ShieldCheck } from 'lucide-react';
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

export function JobDetailsPage() {
  const { id } = useParams();
  const syncJobId = id ?? '';
  const queryClient = useQueryClient();
  const detail = useQuery({
    queryKey: ['admin-job-detail', syncJobId],
    queryFn: () => adminApi.job(syncJobId),
    enabled: syncJobId !== '',
  });
  const reprocess = useMutation({
    mutationFn: adminApi.reprocessJob,
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['admin-job-detail', syncJobId] });
      await queryClient.invalidateQueries({ queryKey: ['admin-jobs'] });
      await queryClient.invalidateQueries({ queryKey: ['admin-sync-status'] });
    },
  });

  const job = detail.data?.job;
  const relatedEvent = detail.data?.related_event ?? null;
  const relatedAccount = detail.data?.related_account ?? null;
  const canReprocess = job?.status === 'failed' && typeof job.id === 'string';

  return (
    <>
      <div className="mb-4">
        <Link className="inline-flex items-center gap-2 text-sm font-semibold text-accent" to="/admin/jobs">
          <ArrowLeft className="h-4 w-4" aria-hidden="true" />
          Voltar para jobs
        </Link>
      </div>

      <PageHeader title="Detalhe do job" description="Resumo operacional compacto, contexto relacionado e dados técnicos recolhidos para investigação." />

      <div className="space-y-4">
        {detail.isLoading ? <LoadingState label="Carregando detalhe do job..." /> : null}
        {detail.isError ? <ErrorState message={detail.error.message} /> : null}
        {reprocess.isError ? <ErrorState message={reprocess.error.message} /> : null}
        {reprocess.isSuccess ? (
          <Card className="border-emerald-200 bg-emerald-50 text-sm text-emerald-700">
            Reprocessamento solicitado. Novo job: <TruncatedText value={reprocess.data.sync_job_id ?? '-'} className="inline max-w-[360px] font-mono" />
          </Card>
        ) : null}

        {detail.data && job ? (
          <>
            <Card className="space-y-4">
              <div className="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge value={job.status} />
                    <span className="rounded-full border border-border bg-muted px-2.5 py-1 text-xs font-semibold text-slate-600">
                      {formatJobType(job.job_type)}
                    </span>
                  </div>
                  <h2 className="mt-3 text-2xl font-semibold text-ink">{formatJobType(job.job_type)}</h2>
                  <TruncatedText value={job.id} className="mt-1 max-w-3xl font-mono text-xs text-slate-500" />
                </div>
                <div className="flex flex-wrap gap-2">
                  <Button
                    type="button"
                    disabled={!canReprocess || reprocess.isPending}
                    onClick={() => {
                      if (canReprocess && window.confirm('Confirmar reprocessamento deste job falho?')) {
                        reprocess.mutate(String(job.id));
                      }
                    }}
                  >
                    <RotateCcw className="h-4 w-4" aria-hidden="true" />
                    Reprocessar
                  </Button>
                  <Button type="button" variant="secondary" onClick={() => void detail.refetch()}>
                    <RefreshCw className="h-4 w-4" aria-hidden="true" />
                    Recarregar
                  </Button>
                </div>
              </div>

              <div className="flex flex-col gap-2 rounded-lg border border-border bg-muted/40 p-3 lg:flex-row lg:items-center">
                <SummaryPill icon={ShieldCheck} label="Status" value={translateStatus(job.status)} tone={statusTone(job.status)} />
                <SummaryPill icon={Clock3} label="Duração" value={formatDuration(job.started_at, job.finished_at)} />
                <SummaryPill icon={Database} label="Processados" value={formatCount(job.processed_items ?? job.processed_count ?? job.items_processed)} />
                <SummaryPill icon={CalendarDays} label="Atualizado" value={formatOperationalDateTime(job.updated_at)} />
              </div>
            </Card>

            <section className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
              <Card className="space-y-5">
                <SectionHeader title="Fluxo do processamento" description="Principais marcos do job, sem expandir payloads ou auditorias na tela principal." />
                <div className="flex gap-3 overflow-x-auto pb-1">
                  <TimelineStep label="Criado" value={job.created_at} description="Entrada registrada" />
                  <TimelineStep label="Iniciado" value={job.started_at} description="Worker assumiu" />
                  <TimelineStep label="Finalizado" value={job.finished_at} description="Execução encerrada" />
                  <TimelineStep label="Última alteração" value={job.updated_at} description="Registro atualizado" />
                </div>

                <div className="rounded-lg border border-border">
                  <div className="border-b border-border px-4 py-3">
                    <h3 className="font-semibold text-ink">Contexto relacionado</h3>
                  </div>
                  <ContextRow label="Evento" value={relatedEvent?.title ?? relatedEvent?.id ?? job.calendar_event_id} link={typeof relatedEvent?.id === 'string' ? `/admin/events/${relatedEvent.id}` : undefined} />
                  <ContextRow label="Responsável" value={relatedEvent?.owner_email ?? relatedAccount?.owner_email ?? job.owner_email} />
                  <ContextRow label="Conta Outlook" value={relatedAccount?.owner_email ?? relatedAccount?.id ?? job.calendar_account_id} mono />
                  <ContextRow label="Organização" value={formatOrganization(relatedEvent, relatedAccount, job)} />
                  <ContextRow label="Origem / provider" value={`${formatSource(job.source_system)} / ${formatSource(job.provider)}`} />
                </div>

                {detail.data.timeline.length > 0 ? (
                  <details className="rounded-lg border border-border">
                    <summary className="cursor-pointer px-4 py-3 text-sm font-semibold text-ink">Ver eventos da timeline ({detail.data.timeline.length})</summary>
                    <div className="max-h-72 divide-y divide-border overflow-auto">
                      {detail.data.timeline.map((item) => (
                        <div key={`${item.timestamp}-${item.type}-${item.reference_id}`} className="px-4 py-3">
                          <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="font-semibold text-ink">{item.title}</p>
                            <span className="text-xs text-slate-500">{formatOperationalDateTime(item.timestamp)}</span>
                          </div>
                          <p className="mt-1 text-sm text-slate-600">{item.description}</p>
                        </div>
                      ))}
                    </div>
                  </details>
                ) : null}
              </Card>

              <aside className="space-y-4">
                <Card className="space-y-3">
                  <SectionHeader title="Operação" description="Próximo passo baseado no estado do job." />
                  <div className="rounded-lg border border-border bg-muted/50 p-4">
                    <p className="text-sm font-semibold text-ink">{translateAction(detail.data.recommended_action)}</p>
                    <p className="mt-2 text-sm text-slate-600">{explainAction(detail.data.recommended_action)}</p>
                  </div>
                </Card>

                <Card className="space-y-3">
                  <SectionHeader title="Investigação" description="Falhas e auditorias ficam no histórico técnico, não como erro atual do job." />
                  <InvestigationLink icon={FileText} label="Erros de integração" value={`${detail.data.integration_errors.length} registro(s)`} tone={detail.data.integration_errors.length > 0 ? 'warning' : 'success'} />
                  <InvestigationLink icon={Database} label="Auditoria" value={`${detail.data.audit_logs.length} registro(s)`} />
                </Card>
              </aside>
            </section>

            <Card className="space-y-4">
              <SectionHeader title="Histórico e dados técnicos" description="Use estes blocos somente para diagnóstico. Valores completos permanecem recolhidos e com rolagem própria." />
              <div className="space-y-3">
                <DisclosureList title="Erros de integração" empty="Nenhum erro de integração relacionado." items={detail.data.integration_errors} fields={['error_code', 'message', 'operation_type', 'occurred_at']} />
                <DisclosureList title="Auditoria" empty="Nenhuma auditoria relacionada." items={detail.data.audit_logs} fields={['operation_type', 'entity_type', 'status', 'created_at']} />
                <div className="grid gap-3 xl:grid-cols-2">
                  <JsonPreview title="Payload técnico do job" data={job.payload ?? job} />
                  <JsonPreview title="Timeline, erros e auditoria completos" data={{ timeline: detail.data.timeline, integration_errors: detail.data.integration_errors, audit_logs: detail.data.audit_logs }} />
                </div>
              </div>
            </Card>
          </>
        ) : null}
      </div>
    </>
  );
}

function SummaryPill({ icon: Icon, label, value, tone = 'neutral' }: { icon: typeof Clock3; label: string; value: string; tone?: Tone }) {
  const toneClass = {
    neutral: 'border-slate-200 bg-white text-slate-700',
    success: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-700',
    danger: 'border-red-200 bg-red-50 text-red-700',
  }[tone];

  return (
    <div className="flex min-w-0 flex-1 items-center gap-3 rounded-md border border-border bg-white px-3 py-2">
      <span className={`inline-flex h-8 w-8 items-center justify-center rounded-md border ${toneClass}`}>
        <Icon className="h-4 w-4" aria-hidden="true" />
      </span>
      <div className="min-w-0">
        <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
        <TruncatedText value={value} className="max-w-full text-sm font-semibold text-ink" />
      </div>
    </div>
  );
}

function TimelineStep({ label, value, description }: { label: string; value: unknown; description: string }) {
  return (
    <div className="min-w-[190px] flex-1 rounded-lg border border-border bg-white p-3">
      <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
      <p className="mt-1 font-semibold text-ink">{formatOperationalDateTime(value)}</p>
      <p className="mt-1 text-xs text-slate-500">{description}</p>
    </div>
  );
}

function ContextRow({ label, value, mono = false, link }: { label: string; value: unknown; mono?: boolean; link?: string }) {
  const content = <TruncatedText value={value} className={`${mono ? 'font-mono text-xs' : 'text-sm'} max-w-full font-semibold text-ink`} />;

  return (
    <div className="flex flex-col gap-1 border-b border-border px-4 py-3 last:border-b-0 md:flex-row md:items-center md:justify-between">
      <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
      <div className="min-w-0 md:max-w-[70%]">
        {link ? (
          <Link className="block text-accent hover:underline" to={link}>
            {content}
          </Link>
        ) : (
          content
        )}
      </div>
    </div>
  );
}

function InvestigationLink({ icon: Icon, label, value, tone = 'neutral' }: { icon: typeof Clock3; label: string; value: string; tone?: Tone }) {
  const toneClass = {
    neutral: 'border-slate-200 bg-slate-50 text-slate-700',
    success: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    warning: 'border-amber-200 bg-amber-50 text-amber-700',
    danger: 'border-red-200 bg-red-50 text-red-700',
  }[tone];

  return (
    <div className="flex items-center gap-3 rounded-lg border border-border p-3">
      <span className={`inline-flex h-8 w-8 items-center justify-center rounded-md border ${toneClass}`}>
        <Icon className="h-4 w-4" aria-hidden="true" />
      </span>
      <div>
        <p className="text-sm font-semibold text-ink">{label}</p>
        <p className="text-xs text-slate-500">{value}</p>
      </div>
    </div>
  );
}

function DisclosureList({ title, empty, items, fields }: { title: string; empty: string; items: Record<string, unknown>[]; fields: string[] }) {
  return (
    <details className="rounded-lg border border-border bg-white">
      <summary className="cursor-pointer border-b border-border px-4 py-3 text-sm font-semibold text-ink">
        {title} ({items.length})
      </summary>
      {items.length > 0 ? (
        <div className="max-h-80 space-y-3 overflow-auto bg-muted/30 p-3">
          {items.map((item, index) => (
            <div key={String(item.id ?? index)} className="grid gap-3 rounded-md border border-border bg-white p-3 md:grid-cols-2 xl:grid-cols-4">
              {fields.map((field) => (
                <TechnicalField key={field} label={label(field)} value={formatField(field, item[field])} mono={field.includes('id') || field.includes('code')} />
              ))}
            </div>
          ))}
        </div>
      ) : (
        <p className="border-t border-border px-4 py-3 text-sm text-slate-600">{empty}</p>
      )}
    </details>
  );
}

function TechnicalField({ label, value, mono = false }: { label: string; value: unknown; mono?: boolean }) {
  return (
    <div className="min-w-0">
      <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
      <TruncatedText value={value} className={`${mono ? 'font-mono text-xs' : 'text-sm'} mt-1 max-w-full font-semibold text-ink`} />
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

function TruncatedText({ value, className = '' }: { value: unknown; className?: string }) {
  const text = value === null || value === undefined || value === '' ? '-' : String(value);
  return (
    <span className={`block truncate ${className}`} title={text}>
      {text}
    </span>
  );
}

function formatField(field: string, value: unknown): string {
  if (['created_at', 'updated_at', 'started_at', 'finished_at', 'occurred_at', 'last_synced_at'].includes(field)) {
    return formatOperationalDateTime(value);
  }

  return String(value ?? '-');
}

function label(value: string): string {
  const labels: Record<string, string> = {
    error_code: 'Código',
    message: 'Mensagem',
    operation_type: 'Operação',
    entity_type: 'Entidade',
    status: 'Status',
    occurred_at: 'Ocorrido em',
    created_at: 'Criado em',
  };

  return labels[value] ?? value;
}

function formatCount(value: unknown): string {
  return value === null || value === undefined || value === '' ? '0' : String(value);
}

function formatDuration(start: unknown, end: unknown): string {
  if (typeof start !== 'string' || typeof end !== 'string') {
    return '-';
  }

  const duration = new Date(end).getTime() - new Date(start).getTime();
  if (!Number.isFinite(duration) || duration < 0) {
    return '-';
  }

  const seconds = Math.round(duration / 1000);
  if (seconds < 60) {
    return `${seconds}s`;
  }

  const minutes = Math.floor(seconds / 60);
  return `${minutes}min ${seconds % 60}s`;
}

function statusTone(value: unknown): Tone {
  const status = String(value ?? '').toLowerCase();
  if (['completed', 'success', 'succeeded'].includes(status)) {
    return 'success';
  }
  if (['failed', 'error'].includes(status)) {
    return 'danger';
  }
  if (['pending', 'running', 'processing', 'queued'].includes(status)) {
    return 'warning';
  }
  return 'neutral';
}

function translateStatus(value: unknown): string {
  const labels: Record<string, string> = {
    completed: 'Concluído',
    failed: 'Falhou',
    pending: 'Pendente',
    running: 'Em execução',
    queued: 'Na fila',
  };
  const key = String(value ?? '');
  return labels[key] ?? (key || '-');
}

function translateAction(value: string): string {
  const labels: Record<string, string> = {
    none: 'Nenhuma ação',
    wait_for_worker: 'Aguardar worker',
    reprocess_failed_job: 'Reprocessar job falho',
    inspect_job: 'Inspecionar job',
  };

  return labels[value] ?? value;
}

function explainAction(value: string): string {
  const labels: Record<string, string> = {
    none: 'O job não exige intervenção operacional neste momento.',
    wait_for_worker: 'Aguardar a fila concluir antes de acionar nova execução.',
    reprocess_failed_job: 'O job falhou e pode ser reenfileirado para nova tentativa.',
    inspect_job: 'Revisar histórico técnico e auditoria antes de decidir o próximo passo.',
  };

  return labels[value] ?? 'Revisar contexto, histórico técnico e auditoria antes de executar qualquer ação.';
}

function formatJobType(value: unknown): string {
  const labels: Record<string, string> = {
    sync_full_account: 'Sync completo da conta',
    sync_incremental_account: 'Sync incremental da conta',
    sync_range_account: 'Sync por intervalo',
    sync_recover_account: 'Recuperação de sync',
    sync_account_archive: 'Arquivamento de conta',
    sync_job_reprocess: 'Reprocessamento de job',
  };
  const key = String(value ?? '');
  return labels[key] ?? (key || '-');
}

function formatSource(value: unknown): string {
  const labels: Record<string, string> = {
    microsoft_graph: 'Microsoft Graph',
    calendar_global: 'Calendar Global',
    home_office: 'Home Office',
  };
  const key = String(value ?? '');
  return labels[key] ?? (key || '-');
}

function formatOrganization(...records: Array<Record<string, unknown> | null | undefined>): string {
  for (const record of records) {
    const team = record?.team_name ?? record?.team ?? record?.team_code;
    const sector = record?.sector_name ?? record?.sector ?? record?.sector_code;
    if (team || sector) {
      return [team, sector].filter(Boolean).join(' / ');
    }
  }

  return 'Sem organização';
}
