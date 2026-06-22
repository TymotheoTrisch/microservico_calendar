import type { AdminEventDetail } from '../../types/admin';
import { OperationStateBadge, PublicationStateBadge } from './EventBadges';
import { DetailGrid, DetailItem, Section } from '../../shared/components/Section';

export function EventSummaryCards({ detail }: { detail: AdminEventDetail }) {
  return (
    <Section title="Resumo operacional">
      <DetailGrid className="xl:grid-cols-4">
        <DetailItem label="Estado atual" value={detail.summary.current_state ?? 'indefinido'} />
        <DetailItem label="Publicação" value={<PublicationStateBadge value={String(detail.publication_diagnostics?.state ?? '') || null} />} />
        <DetailItem label="Operação" value={<OperationStateBadge value={String(detail.publication_diagnostics?.operation_state ?? '') || null} />} />
        <DetailItem label="Ação recomendada" value={detail.summary.recommended_action} />
      </DetailGrid>
    </Section>
  );
}
