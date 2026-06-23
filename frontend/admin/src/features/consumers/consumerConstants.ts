import type { AdminConsumer, AdminListFilters } from '../../types/admin';

export const DEFAULT_CONSUMER_FILTERS: AdminListFilters = { page: 1, per_page: 25 };

export type ConsumerFormInput = {
  consumer_id: string;
  display_name: string;
  entra_app_id: string;
  source_system: string;
  enabled: boolean;
  allow_all_accounts: boolean;
  description?: string | null;
  scopes: string[];
  operations: string[];
  grants: Array<{ grant_type: string; grant_value: string }>;
};

export const knownSourceOptions = [
  ['calendar_global', 'Calendar Global'],
  ['home_office', 'Home Office'],
] as const;

export const scopeOptions = ['events.read', 'events.write', 'sync.read', 'sync.admin', 'events.respond', 'events.cancel', 'events.forward'];

export const scopeDescriptions: Record<string, string> = {
  'events.read': 'Permite consultar eventos e visões locais respeitando os grants do consumer.',
  'events.write': 'Permite criar, atualizar e excluir eventos quando a operação específica e os grants permitirem.',
  'sync.read': 'Permite consultar status de sincronização e diagnósticos operacionais.',
  'sync.admin': 'Permite acionar fluxos administrativos de sync e publicar alterações no Microsoft Graph quando a rota/operação permitir.',
  'events.respond': 'Permite responder RSVP em eventos vinculados ao Graph quando a operação e os grants permitirem.',
  'events.cancel': 'Permite solicitar cancelamento de evento vinculado ao Graph quando a operação e os grants permitirem.',
  'events.forward': 'Permite encaminhar evento vinculado ao Graph quando a operação e os grants permitirem.',
};

export const operationOptions = [
  'events.read', 'events.create', 'events.update', 'events.delete', 'events.respond', 'events.cancel', 'events.forward',
  'sync.read', 'sync.full', 'sync.incremental', 'sync.range', 'sync.recover', 'sync.job.reprocess', 'sync.account.archive', 'telemetry.read',
];

export const operationDescriptions: Record<string, string> = {
  'events.read': 'Autoriza leitura de eventos e detalhes, sempre limitada pelos grants.',
  'events.create': 'Autoriza criação de eventos para contas permitidas.',
  'events.update': 'Autoriza atualização de eventos permitidos.',
  'events.delete': 'Autoriza exclusão/cancelamento local conforme o estado do evento e os grants.',
  'events.respond': 'Autoriza ações de RSVP no evento.',
  'events.cancel': 'Autoriza cancelar evento no fluxo Graph quando aplicável.',
  'events.forward': 'Autoriza encaminhar evento no fluxo Graph quando aplicável.',
  'sync.read': 'Autoriza consultar status de sync.',
  'sync.full': 'Autoriza solicitar full sync de uma conta permitida.',
  'sync.incremental': 'Autoriza solicitar sync incremental.',
  'sync.range': 'Autoriza solicitar sync por intervalo.',
  'sync.recover': 'Autoriza recuperação de sync de conta.',
  'sync.job.reprocess': 'Autoriza reprocessar jobs elegíveis.',
  'sync.account.archive': 'Autoriza arquivar conta de calendário.',
  'telemetry.read': 'Autoriza consultar telemetry de evento quando os grants permitirem.',
};

export const grantTypeOptions = [
  ['owner_email', 'Conta Outlook'],
  ['team_code', 'Equipe'],
  ['sector_code', 'Setor'],
  ['event_source', 'Origem do evento'],
] as const;

export const eventSourceOptions = ['home_office', 'calendar_global', 'microsoft_graph'];

export const fieldHelp = {
  displayName: 'Nome amigável da identidade da integração. Aparece na coluna Identidade e em listas operacionais, mas não é fronteira de autorização.',
  sourceSystem: 'Contexto/origem que a integração envia em X-Source-System e em /api/auth/token. Deve bater com a sessão, mas não concede permissão sozinho.',
  consumerId: 'Identificador estável do consumer. É usado para governança e não deve mudar depois de criado.',
  entraAppId: 'Identificador técnico auxiliar. Em fluxos legados pode ser o App ID do Entra; para consumers locais novos deixe vazio para o backend gerar local:<uuid>. Não identifica o usuário humano.',
  enabled: 'Quando desligado, bloqueia emissão e uso de sessões operacionais deste consumer.',
  allowAllAccounts: 'Quando ligado, grants de conta/equipe/setor não limitam o alcance. Scopes e operações continuam sendo exigidos.',
  scopes: 'Capacidades amplas gravadas na sessão. Elas abrem grupos de rotas, mas não substituem operações nem grants.',
  operations: 'Permissões específicas por ação de domínio. Uma rota pode exigir scope e operação ao mesmo tempo.',
  grants: 'Restrições de recurso usadas quando o acesso global está desligado: conta, equipe, setor ou origem do evento.',
};

export const EMPTY_CONSUMER: AdminConsumer = {
  id: '',
  consumer_id: '',
  display_name: '',
  entra_app_id: '',
  source_system: '',
  enabled: true,
  allow_all_accounts: false,
  description: null,
  disabled_at: null,
  scopes: ['events.read'],
  operations: ['events.read'],
  grants: [],
};
