import { PageHeader } from '../shared/components/PageHeader';
import { PlaceholderModule } from '../shared/components/PlaceholderModule';

export function JobsPage() {
  return (
    <>
      <PageHeader title="Jobs" description="Monitor operacional de jobs de sincronizacao, publicacao e reprocessamento." />
      <PlaceholderModule title="Monitor de jobs" description="Recebera filtros por tipo/status, payload seguro, erro normalizado e futuras acoes de retry controlado." />
    </>
  );
}
