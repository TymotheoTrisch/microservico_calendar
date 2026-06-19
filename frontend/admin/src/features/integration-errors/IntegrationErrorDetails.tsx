import type { ReactNode } from 'react';
import { Dialog } from '../../shared/components/Dialog';
import { JsonPreview } from '../../shared/components/JsonPreview';
import { StatusBadge } from '../../shared/components/StatusBadge';
import {
  accountLabel,
  formatDate,
  formatEntityType,
  formatOperation,
  formatProvider,
  formatSource,
  resolutionStatus,
  text,
} from './integrationErrorFormatters';
import type { IntegrationErrorRecord } from './integrationErrorTypes';

export function IntegrationErrorDetails({ error, onClose }: { error: IntegrationErrorRecord; onClose: () => void }) {
  return (
    <Dialog
      title={text(error.error_code) || 'Detalhe do erro'}
      description={<p className="break-all pt-2 leading-5">{text(error.error_message) || 'Erro de integração sem mensagem detalhada.'}</p>}
      onClose={onClose}
    >
      <div className="space-y-4">
        <div className="flex flex-wrap gap-2">
          <StatusBadge value={resolutionStatus(error)} />
          <StatusBadge value={error.retryable ? 'retrying' : 'not_applicable'} />
        </div>
        <div className="grid gap-3 sm:grid-cols-2">
          <DetailField label="Operação" value={formatOperation(error.operation_type)} />
          <DetailField label="Entidade" value={`${formatEntityType(error.entity_type)} · ${text(error.entity_id) || '-'}`} />
          <DetailField label="Conta Outlook" value={accountLabel(error)} />
          <DetailField label="Origem" value={formatSource(error.source_system)} />
          <DetailField label="Provider" value={formatProvider(error.provider)} />
          <DetailField label="Ocorrido em" value={formatDate(error.occurred_at)} />
          <DetailField label="Visto em" value={formatDate(error.resolved_at)} />
        </div>
        <JsonPreview title="Registro técnico completo" data={error} layout="rows" />
      </div>
    </Dialog>
  );
}

function DetailField({ label, value }: { label: string; value: ReactNode }) {
  return <div className="min-w-0"><p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p><div className="mt-1 break-words text-sm font-medium text-ink">{value}</div></div>;
}
