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
  const canReprocess = job?.status === 'failed' && typeof job.id === 'string';

  return (
    <>
      <div className="mb-4">
        <Link className="inline-flex items-center gap-2 text-sm font-semibold text-accent" to="/admin/jobs">
          <ArrowLeft className="h-4 w-4" aria-hidden="true" />
          Voltar para jobs
        </Link>
      </div>

      <PageHeader title="Detalhe do job" description={syncJobId} />

      <div className="space-y-5">
        {detail.isLoading ? <LoadingState label="Carregando detalhe do job..." /> : null}
        {detail.isError ? <ErrorState message={detail.error.message} /> : null}
        {reprocess.isError ? <ErrorState message={reprocess.error.message} /> : null}
        {reprocess.isSuccess ? (
          <Card className="border-emerald-200 bg-emerald-50 text-sm text-emerald-700">
            Reprocessamento solicitado. Novo job: <span className="font-mono">{reprocess.data.sync_job_id ?? '-'}</span>
          </Card>
        ) : null}

        {detail.data && job ? (
          <>
            <Card className="space-y-4">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <h2 className="text-lg font-semibold text-ink">{String(job.job_type ?? '-')}</h2>
                  <p className="mt-1 font-mono text-xs text-slate-500">{String(job.id ?? '-')}</p>
                </div>
                <StatusBadge value={job.status} />
              </div>
              <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <Field label="Conta" value={String(job.calendar_account_id ?? '-')} />
                <Field label="Origem" value={String(job.source_system ?? '-')} />
                <Field label="Provider" value={String(job.provider ?? '-')} />
                <Field label="Recomendação" value={translateAction(detail.data.recommended_action)} />
                <Field label="Criado" value={formatOperationalDateTime(job.created_at)} />
                <Field label="Atualizado" value={formatOperationalDateTime(job.updated_at)} />
                <Field label="Início" value={formatOperationalDateTime(job.started_at)} />
                <Field label="Fim" value={formatOperationalDateTime(job.finished_at)} />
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
                  Reprocessar
                </Button>
                <Button type="button" variant="secondary" onClick={() => void detail.refetch()}>
                  Recarregar
                </Button>
              </div>
            </Card>

            <section className="grid gap-4 xl:grid-cols-2">
              <RecordCard title="Evento relacionado" empty="Nenhum evento relacionado encontrado." data={detail.data.related_event} fields={['id', 'title', 'owner_email', 'status', 'starts_at', 'ends_at']} />
              <RecordCard title="Conta relacionada" empty="Nenhuma conta relacionada encontrada." data={detail.data.related_account} fields={['id', 'owner_email', 'source_system', 'sync_enabled', 'last_synced_at', 'team_code', 'sector_code']} />
              <ListCard title="Erros de integração" empty="Nenhum erro de integração relacionado." items={detail.data.integration_errors} fields={['error_code', 'operation_type', 'entity_id', 'occurred_at']} />
              <ListCard title="Auditoria" empty="Nenhuma auditoria relacionada." items={detail.data.audit_logs} fields={['operation_type', 'entity_type', 'entity_id', 'status', 'created_at']} />
              <JsonPreview title="Ver payload técnico do job" data={{ payload: job.payload, timeline: detail.data.timeline, integration_errors: detail.data.integration_errors, audit_logs: detail.data.audit_logs }} />
            </section>
          </>
        ) : null}
      </div>
    </>
  );
}

function RecordCard({ title, empty, data, fields }: { title: string; empty: string; data: Record<string, unknown> | null; fields: string[] }) {
  return (
    <Card>
      <h2 className="text-base font-semibold text-ink">{title}</h2>
      {data ? (
        <div className="mt-3 grid gap-3 md:grid-cols-2">
          {fields.map((field) => (
            <Field key={field} label={label(field)} value={formatField(field, data[field])} />
          ))}
        </div>
      ) : (
        <p className="mt-3 text-sm text-slate-600">{empty}</p>
      )}
    </Card>
  );
}

function ListCard({ title, empty, items, fields }: { title: string; empty: string; items: Record<string, unknown>[]; fields: string[] }) {
  return (
    <Card>
      <h2 className="text-base font-semibold text-ink">{title}</h2>
      {items.length > 0 ? (
        <div className="mt-3 space-y-3">
          {items.map((item, index) => (
            <div key={String(item.id ?? index)} className="rounded-md border border-border p-3">
              <div className="grid gap-3 md:grid-cols-2">
                {fields.map((field) => (
                  <Field key={field} label={label(field)} value={formatField(field, item[field])} />
                ))}
              </div>
            </div>
          ))}
        </div>
      ) : (
        <p className="mt-3 text-sm text-slate-600">{empty}</p>
      )}
    </Card>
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
    id: 'ID',
    title: 'Título',
    owner_email: 'Responsável',
    status: 'Status',
    starts_at: 'Início',
    ends_at: 'Fim',
    source_system: 'Origem',
    sync_enabled: 'Sync ativo',
    last_synced_at: 'Último sync',
    team_code: 'Equipe',
    sector_code: 'Setor',
    error_code: 'Código do erro',
    operation_type: 'Operação',
    entity_type: 'Entidade',
    entity_id: 'ID da entidade',
    occurred_at: 'Ocorrido em',
    created_at: 'Criado em',
  };

  return labels[value] ?? value;
}

function Field({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <p className="text-sm text-slate-600">{label}</p>
      <p className="mt-1 break-words font-semibold text-ink">{value}</p>
    </div>
  );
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
