export const providerOptions = [
  ['microsoft_graph', 'Microsoft Graph'],
  ['local', 'Plataforma local'],
] as const;

export const entityOptions = [
  ['calendar_account', 'Conta Outlook'],
  ['calendar_event', 'Evento'],
  ['sync_job', 'Job'],
  ['calendar_event_reconciliation_finding', 'Aviso de reconciliação'],
  ['calendar_event_reconciliation_scheduler', 'Agendador da reconciliação'],
  ['api_request', 'Requisição da API'],
  ['auth_session', 'Sessão operacional'],
  ['admin_session', 'Sessão administrativa'],
  ['admin_user', 'Usuário administrativo'],
  ['api_consumer', 'Consumer'],
] as const;

export const operationOptions = [
  ['sync_incremental_account', 'Sincronização incremental da conta'],
  ['sync_incremental_request', 'Solicitação de sincronização incremental'],
  ['sync_incremental_account_organization_resolution', 'Resolução organizacional incremental'],
  ['sync_full_account', 'Sincronização completa da conta'],
  ['sync_full_request', 'Solicitação de sincronização completa'],
  ['sync_full_account_organization_resolution', 'Resolução organizacional completa'],
  ['finding_created', 'Aviso de reconciliação criado'],
  ['finding_updated', 'Aviso de reconciliação atualizado'],
  ['finding_ignored', 'Aviso de reconciliação ignorado'],
  ['reconciliation_started', 'Reconciliação iniciada'],
  ['reconciliation_finished', 'Reconciliação finalizada'],
  ['reconciliation_failed', 'Reconciliação falhou'],
  ['consumer_request_authorization', 'Autorização de consumer'],
  ['app_session_validation_failed', 'Falha na validação da sessão'],
  ['scheduler_started', 'Agendador iniciado'],
  ['scheduler_finished', 'Agendador finalizado'],
  ['scheduler_failed', 'Agendador falhou'],
  ['graph_delta_ignored_internal_authority', 'Delta Graph ignorado por autoridade interna'],
  ['graph_delta_ignored_deleted_internal_event', 'Delta Graph ignorado por evento interno excluído'],
  ['graph_delta_ignored_ambiguous_external_reference', 'Delta Graph ignorado por referência ambígua'],
  ['security.authentication', 'Autenticação de segurança'],
  ['admin_entra_login_success', 'Login Entra administrativo'],
  ['admin_session_revoked', 'Sessão administrativa revogada'],
] as const;

export const statusLabels: Record<string, string> = {
  blocked: 'Bloqueado',
  completed: 'Concluído',
  failed: 'Falha',
  ignored: 'Ignorado',
  open: 'Aberto',
  pending: 'Pendente',
  running: 'Em execução',
  success: 'Sucesso',
};

export const metadataValueLabels: Record<string, string> = {
  'Finding ignored still persists.': 'O aviso ignorado ainda persiste.',
  mark_requires_manual_review: 'Requer revisão manual',
  organization_unresolved: 'Organização não resolvida',
};
