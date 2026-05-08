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
                <Field label="Criado" value={String(job.created_at ?? '-')} />
                <Field label="Atualizado" value={String(job.updated_at ?? '-')} />
                <Field label="Início" value={String(job.started_at ?? '-')} />
                <Field label="Fim" value={String(job.finished_at ?? '-')} />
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
              <JsonPreview title="Payload sanitizado" data={job.payload} defaultOpen />
              <JsonPreview title="Evento relacionado" data={detail.data.related_event} />
              <JsonPreview title="Conta relacionada" data={detail.data.related_account} />
              <JsonPreview title="Erros de integração" data={detail.data.integration_errors} />
              <JsonPreview title="Auditoria" data={detail.data.audit_logs} />
              <JsonPreview title="Timeline" data={detail.data.timeline} />
            </section>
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

function translateAction(value: string): string {
  const labels: Record<string, string> = {
    none: 'Nenhuma ação',
    wait_for_worker: 'Aguardar worker',
    reprocess_failed_job: 'Reprocessar job falho',
    inspect_job: 'Inspecionar job',
  };

  return labels[value] ?? value;
}
