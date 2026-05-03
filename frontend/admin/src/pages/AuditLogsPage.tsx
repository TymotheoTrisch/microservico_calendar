import { PageHeader } from '../shared/components/PageHeader';
import { PlaceholderModule } from '../shared/components/PlaceholderModule';

export function AuditLogsPage() {
  return (
    <>
      <PageHeader title="Auditoria" description="Consulta administrativa para acoes, permissoes usadas e rastreabilidade por request_id." />
      <PlaceholderModule title="Audit logs" description="Recebera filtros por actor, action, entidade, resultado, request_id e correlation_id." />
    </>
  );
}
