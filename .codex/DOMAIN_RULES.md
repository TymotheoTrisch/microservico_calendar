# Domain Rules

## Identidade de eventos

- Calendar Global deve ser identificado por `source_system=calendar_global`.
- Nao reintroduzir `calendar_global_event` como contrato funcional.
- Home Office, Blackout e Holiday continuam fluxos distintos e devem ser preservados.

## Event links

`event_links` representa o vinculo operacional com provedor externo.

Para operacoes Microsoft Graph:

- o `provider_event_id` deve vir de `event_links`;
- link ativo e pre-condicao para acoes Graph;
- link deleted indica que Graph ja foi encerrado para aquele evento;
- link ausente deve ser classificado antes de assumir seguranca operacional.

## Read model

Read model e projecao de consulta. Ele nao deve ser a unica fonte para decidir estado operacional critico.

## Calendar Global actions

- `respond` representa resposta de participante ao convite.
- organizer nao responde ao proprio evento.
- mailbox dona deve ser classificada como organizer, attendee ou unrelated.
- `forward` representa encaminhamento Outlook/Graph, nao adicionar participante.
- adicionar participante e responsabilidade de update do evento, nao de forward.
- `delete` com link Graph ativo nao deve ocultar definitivamente antes de sucesso Graph.

## Nomes e codigos organizacionais

- `team_code` e `sector_code` novos devem ser normalizados em lowercase.
- `team_name` e `sector_name` sao apresentacao e nao devem ser alterados por normalizacao de codigo.

## Regra geral

Se a semantica local e Graph puderem divergir, o estado local deve continuar diagnosticavel ate reconciliacao.
