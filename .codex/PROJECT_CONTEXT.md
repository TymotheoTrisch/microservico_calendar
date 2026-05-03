# Project Context

O projeto e o **Calendar Platform Enterprise**, uma plataforma corporativa de calendario e operacao, nao apenas um microservico de integracao Microsoft Graph.

## Identidade do produto

A plataforma entrega:

- API publica integravel para sistemas internos e terceiros.
- API administrativa interna para operacao e suporte.
- Painel administrativo interno como primeira fase frontend.
- Base futura para embed/widget externo.
- Governanca operacional com jobs, auditoria, logs, diagnosticos e seguranca.

## Contexto funcional existente

O backend atual ja possui dominios importantes que devem ser preservados:

- eventos locais;
- read model de calendario;
- contas de calendario;
- `event_links` como vinculo com provedores externos;
- `sync_jobs` como fila operacional persistida;
- integracao Microsoft Graph para Calendar Global;
- fluxos Home Office, Blackout e Holiday que nao devem ser afetados por mudancas focadas em Calendar Global.

## Direcao arquitetural

Novas implementacoes devem ser pensadas por superficie:

- **Public Integration API**: mantem contratos publicos e retrocompatibilidade.
- **Admin Internal API**: nasce separada, autenticada, autorizada e auditavel.
- **Frontend Admin Panel**: consome a Admin API com tipos gerados por OpenAPI.
- **Future Embed**: deve ser preparado, mas nao implementado sem fase dedicada.

## Regras de contexto

- `source_system=calendar_global` identifica eventos Calendar Global.
- `calendar_global_event` nao deve ser reintroduzido como contrato funcional.
- `provider_event_id` deve vir de `event_links` quando a operacao e Graph.
- O read model e uma projecao local de consulta, nao substitui o estado operacional completo.
- O painel admin deve expor diagnostico sem chamar Graph em tempo real por padrao.

## Documentos principais

Use `README.md` como indice e os arquivos lowercase como fonte de governanca atual.
