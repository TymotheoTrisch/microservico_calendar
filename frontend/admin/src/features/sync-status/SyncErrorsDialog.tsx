import type { ReactNode } from 'react';
import { Dialog } from '../../shared/components/Dialog';
import { StatusBadge } from '../../shared/components/StatusBadge';
import { Button } from '../../shared/components/ui/Button';
import {
  checkpointStatus,
  errorCode,
  errorMessage,
  formatJobType,
  formatSyncDate,
  lastSuccessfulSync,
  latestJob,
  organizationName,
  text,
} from './syncStatusFormatters';
import type { SyncRecord } from './syncStatusTypes';

type SyncErrorsDialogProps = {
  accounts: SyncRecord[];
  jobs: SyncRecord[];
  onClose: () => void;
};

export function SyncErrorsDialog({ accounts, jobs, onClose }: SyncErrorsDialogProps) {
  return (
    <Dialog
      title="Sincronizações com erro"
      description={`${jobs.length} trabalho(s) falho(s) reprocessáveis e ${accounts.length} conta(s) com erro atual ou histórico visível.`}
      onClose={onClose}
      footer={<Button type="button" variant="secondary" onClick={onClose}>Fechar</Button>}
    >
      <div className="space-y-5">
        <section>
          <h3 className="text-sm font-semibold text-ink">Trabalhos falhos reprocessáveis</h3>
          <div className="mt-3 space-y-2">
            {jobs.length === 0 ? <EmptyDiagnostic text="Nenhum trabalho falho reprocessável retornado pela API." /> : null}
            {jobs.map((job, index) => (
              <DiagnosticCard key={text(job.id) || index}>
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div className="min-w-0">
                    <p className="truncate font-semibold text-ink" title={formatJobType(job.job_type)}>{formatJobType(job.job_type)}</p>
                    <p className="mt-1 break-all font-mono text-xs text-slate-500">{text(job.id) || '-'}</p>
                  </div>
                  <StatusBadge value={job.status ?? 'failed'} />
                </div>
                <DiagnosticGrid
                  items={[
                    ['Erro', text(job.error_code) || '-'],
                    ['Mensagem', text(job.error_message) || '-'],
                    ['Conta', text(job.calendar_account_id) || '-'],
                    ['Atualizado em', formatSyncDate(job.updated_at)],
                  ]}
                />
              </DiagnosticCard>
            ))}
          </div>
        </section>

        <section>
          <h3 className="text-sm font-semibold text-ink">Contas com erro visível</h3>
          <div className="mt-3 space-y-2">
            {accounts.length === 0 ? <EmptyDiagnostic text="Nenhuma conta com erro atual ou histórico nos filtros atuais." /> : null}
            {accounts.map((account, index) => (
              <DiagnosticCard key={text(account.id) || text(account.owner_email) || index}>
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div className="min-w-0">
                    <p className="truncate font-semibold text-ink" title={text(account.owner_email)}>{text(account.owner_email) || '-'}</p>
                    <p className="mt-1 text-xs text-slate-500">{organizationName(account, 'team')} · {organizationName(account, 'sector')}</p>
                  </div>
                  <StatusBadge value={checkpointStatus(account)} />
                </div>
                <DiagnosticGrid
                  items={[
                    ['Último sync', formatSyncDate(lastSuccessfulSync(account))],
                    ['Última falha', formatSyncDate(account.last_failed_sync_at)],
                    ['Erro', errorCode(account) || '-'],
                    ['Mensagem', errorMessage(account) || '-'],
                    ['Último trabalho', formatJobType(latestJob(account)?.job_type)],
                    ['Status do trabalho', text(latestJob(account)?.status ?? account.last_job_status) || '-'],
                  ]}
                />
              </DiagnosticCard>
            ))}
          </div>
        </section>
      </div>
    </Dialog>
  );
}

function DiagnosticCard({ children }: { children: ReactNode }) {
  return <article className="rounded-md border border-border bg-slate-50 p-3">{children}</article>;
}

function EmptyDiagnostic({ text: value }: { text: string }) {
  return <div className="rounded-md border border-dashed border-border bg-white px-3 py-4 text-sm text-slate-500">{value}</div>;
}

function DiagnosticGrid({ items }: { items: Array<[string, string]> }) {
  return (
    <dl className="mt-3 grid gap-2 sm:grid-cols-2">
      {items.map(([label, value]) => (
        <div key={label} className="min-w-0 rounded border border-border bg-white px-2.5 py-2">
          <dt className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</dt>
          <dd className="mt-1 break-words text-sm text-ink">{value}</dd>
        </div>
      ))}
    </dl>
  );
}
