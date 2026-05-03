# Microsoft Graph Integration

## Papel do Graph

Microsoft Graph e provedor externo de calendario. A plataforma nao deve se comportar como proxy cego do Graph.

O microservico deve:

- validar regra local antes de criar job;
- persistir intencao operacional;
- executar Graph por worker;
- registrar sucesso/falha;
- manter diagnostico consultavel.

## Fonte de identificador Graph

Para Calendar Global, o identificador Graph usado em operacoes deve vir de `event_links.provider_event_id`.

Nao usar IDs derivados de payload de cliente quando houver link persistido.

## Operacoes

- Create/update/cancel/delete/respond/forward devem ter semantica local clara.
- `forward` nao altera attendees locais.
- `respond` exige mailbox participante e regras locais antes do job.
- `delete` com link ativo deve concluir Graph antes de soft delete definitivo.

## Falhas

Falhas Graph devem:

- preservar evento diagnosticavel quando a operacao ainda nao concluiu;
- atualizar job com erro;
- alimentar `publication_diagnostics`;
- ser visiveis no Admin API e painel.

## Testes

Testes nao devem chamar Graph real. Use fakes/mocks/adapters.
