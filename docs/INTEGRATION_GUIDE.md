# Guia De Integracao

## Visao Geral

Sistemas terceiros integram com a plataforma por consumers cadastrados, credenciais locais e tokens opacos emitidos pelo microservico. O contrato e canonico: integradores enviam eventos genericos e a plataforma decide persistencia, publicacao, sync, auditoria e reconciliacao.

## Conceitos

- Consumer: identidade operacional cadastrada no painel ou via comando.
- Credential: `credential_id + client_secret` local para emissao de token.
- Grants: recursos que o consumer pode acessar.
- Scopes: capacidades amplas, como `events.read`, `events.write`, `sync.read`.
- Operations: acoes explicitas, como `events.create` ou `sync.incremental`.
- `source_system`: origem de auditoria e contexto.
- `metadata`: dados adicionais do integrador.
- `metadata.graph_publication_profile`: perfil de publicacao Graph quando aplicavel.

## Fluxo De Integracao

1. Criar consumer no painel administrativo.
2. Criar credencial local e guardar o `client_secret` em cofre seguro.
3. Configurar grants, scopes e operations.
4. Autenticar em `/api/auth/token`.
5. Enviar eventos com payload canonico.
6. Consultar eventos, calendar view e sync status.
7. Acompanhar telemetry, jobs e integration errors.
8. Reprocessar jobs quando o suporte indicar.

## Payload Generico De Evento

```json
{
  "source_system": "external_partner",
  "title": "Evento externo",
  "description": "Evento enviado por sistema terceiro",
  "starts_at": "2026-06-23T09:00:00-03:00",
  "ends_at": "2026-06-23T10:00:00-03:00",
  "show_as": "busy",
  "is_all_day": false,
  "metadata": {
    "external_reference": "EXT-123",
    "graph_publication_profile": "default"
  }
}
```

Exemplos de `source_system`:

- `external_partner`
- `erp_system`
- `hr_system`
- `internal_admin`
- `microsoft_graph`

## Autenticacao

Use o token opaco retornado pelo microservico:

```http
Authorization: Bearer <opaque_token>
X-Source-System: external_partner
```

O `X-Source-System` deve corresponder ao consumer autenticado. Ele nao concede permissao sozinho.

## Boas Praticas

- Use `show_as` para disponibilidade.
- Use `is_all_day` para dia inteiro.
- Use `metadata.external_reference` para rastrear id externo.
- Nao envie secrets em payloads de evento.
- Armazene `client_secret` apenas no backend do integrador.
- Implemente retry com backoff para falhas transientes.
- Trate `request_id` e `correlation_id` como dados de suporte.
- Consulte OpenAPI para campos obrigatorios e respostas.

## Erros Comuns

- Header `X-Source-System` diferente do consumer autenticado.
- Credential revogada, expirada ou de consumer desabilitado.
- Scope ou operation ausente.
- Grant insuficiente para a conta ou evento alvo.
- Perfil Graph indisponivel para publicacao.
- Evento sem link de provider para acoes que exigem Graph.

Contrato completo: [api/openapi.yaml](api/openapi.yaml).
