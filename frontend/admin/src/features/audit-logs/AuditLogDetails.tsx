import { useQuery } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { adminApi } from '../../api/adminApi';
import { Dialog } from '../../shared/components/Dialog';
import { JsonPreview } from '../../shared/components/JsonPreview';
import { StatusBadge } from '../../shared/components/StatusBadge';
import { ErrorState, LoadingState } from '../../shared/components/States';
import { auditLogForDisplay, formatDate, formatDuration, formatEntityType, formatOperation, formatProvider, formatSource, formatStatus, text, translateMetadata } from './auditLogFormatters';
import type { AuditRecord } from './auditLogTypes';

export function AuditLogDetails({ log, onClose }: { log: AuditRecord; onClose: () => void }) {
  const logId = text(log.id);
  const detailQuery = useQuery({
    queryKey: ['admin-audit-log', logId],
    queryFn: () => adminApi.auditLog(logId),
    enabled: logId !== '',
    staleTime: 30000,
  });
  const detail = detailQuery.data ?? log;
  const duration = formatDuration(detail.duration_ms);
  const displayMetadata = translateMetadata(detail.metadata);
  const displayLog = auditLogForDisplay(detail);

  return (
    <Dialog
      title={formatOperation(detail.operation_type)}
      description={`${formatDate(detail.created_at)} · ${formatSource(detail.source_system)} · ${formatProvider(detail.provider)}`}
      onClose={onClose}
      size="wide"
    >
      <div className="space-y-4">
        {detailQuery.isLoading ? <LoadingState label="Carregando detalhes da auditoria..." /> : null}
        {detailQuery.isError ? <ErrorState message={detailQuery.error.message} /> : null}

        <div className="flex flex-wrap gap-2">
          <StatusBadge value={detail.status} />
          {detail.error_code ? <StatusBadge value="failed" /> : null}
        </div>

        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          <DetailField label="Operação" value={formatOperation(detail.operation_type)} />
          <DetailField label="Entidade" value={`${formatEntityType(detail.entity_type)} · ${text(detail.entity_id) || '-'}`} />
          <DetailField label="Duração" value={duration} />
          <DetailField label="Status" value={formatStatus(detail.status)} />
          <DetailField label="Origem" value={formatSource(detail.source_system)} />
          <DetailField label="Provedor" value={formatProvider(detail.provider)} />
          <DetailField label="ID da requisição" value={text(detail.request_id) || '-'} />
          <DetailField label="ID de correlação" value={text(detail.correlation_id) || '-'} />
          <DetailField label="Criado em" value={formatDate(detail.created_at)} />
        </div>

        {detail.duration_ms == null ? (
          <div className="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
            Este registro não possui tempo medido. Ele confirma o resultado da ação, mas esta etapa não calcula uma duração própria.
          </div>
        ) : null}

        {detail.error_code || detail.error_message ? (
          <div className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">
            <p className="font-semibold">{text(detail.error_code) || 'Erro sem código'}</p>
            {detail.error_message ? <p className="mt-1 break-words">{text(detail.error_message)}</p> : null}
          </div>
        ) : null}

        <JsonPreview title="Metadados" data={displayMetadata} defaultOpen layout="rows" />
        <JsonPreview title="Registro técnico completo" data={displayLog} layout="rows" />
      </div>
    </Dialog>
  );
}

function DetailField({ label, value }: { label: string; value: ReactNode }) {
  return <div className="min-w-0"><p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p><div className="mt-1 break-words text-sm font-medium text-ink">{value}</div></div>;
}
