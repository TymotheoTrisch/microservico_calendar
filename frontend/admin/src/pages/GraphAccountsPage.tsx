import { PageHeader } from '../shared/components/PageHeader';
import { PlaceholderModule } from '../shared/components/PlaceholderModule';

export function GraphAccountsPage() {
  return (
    <>
      <PageHeader title="Graph Accounts" description="Acompanhamento das contas Microsoft Graph e seus checkpoints de sincronizacao." />
      <PlaceholderModule title="Contas Graph" description="Recebera tabela com owner email mascarado quando necessario, status de sync, ultima falha e jobs recentes." />
    </>
  );
}
