export const statusOptions = [
  ['pending', 'Pendente'],
  ['queued', 'Na fila'],
  ['processing', 'Processando'],
  ['running', 'Em execução'],
  ['completed', 'Concluído'],
  ['failed', 'Falhou'],
] as const;

export const providerOptions = [
  ['microsoft_graph', 'Microsoft Graph'],
] as const;

export const jobTypeOptions = [
  ['sync_full_account', 'Sincronização completa'],
  ['sync_incremental_account', 'Sincronização incremental'],
  ['sync_range_account', 'Sincronização por intervalo'],
  ['sync_recover_account', 'Recuperação da conta'],
  ['graph_calendar_global_create', 'Publicação de evento'],
  ['graph_calendar_global_update', 'Atualização de evento'],
  ['graph_calendar_global_delete', 'Exclusão de evento'],
  ['admin_event_rehydrate', 'Reidratação administrativa'],
] as const;
