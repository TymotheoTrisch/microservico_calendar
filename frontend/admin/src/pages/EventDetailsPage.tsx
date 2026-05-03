import { useParams } from 'react-router-dom';
import { PageHeader } from '../shared/components/PageHeader';
import { PlaceholderModule } from '../shared/components/PlaceholderModule';

export function EventDetailsPage() {
  const { id } = useParams();

  return (
    <>
      <PageHeader title="Detalhe de Evento" description={`Base de diagnostico para o evento ${id ?? ''}.`} />
      <PlaceholderModule title="Diagnostico do evento" description="Recebera read model, link Graph, jobs relacionados, erros normalizados e trilha de auditoria." />
    </>
  );
}
