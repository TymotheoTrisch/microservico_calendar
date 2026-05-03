import { PageHeader } from '../shared/components/PageHeader';
import { PlaceholderModule } from '../shared/components/PlaceholderModule';

export function EventsPage() {
  return (
    <>
      <PageHeader title="Eventos" description="Modulo de listagem e investigacao operacional dos eventos locais e links Graph." />
      <PlaceholderModule title="Lista de eventos" description="Recebera tabela paginada, filtros por source system, status, periodo e estado de publicacao." />
    </>
  );
}
