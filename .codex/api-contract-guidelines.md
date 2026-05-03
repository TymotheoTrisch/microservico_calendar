# API Contract Guidelines

## Objetivo

Padronizar contratos para Public Integration API, Admin Internal API e futuros contratos embed, preservando compatibilidade e tipagem frontend.

## Fonte de verdade

`docs/deploy/openapi.yaml` e a fonte de contrato publicada.

Qualquer mudanca em request, response, erro, rota ou semantica publica/admin deve atualizar OpenAPI.

## Compatibilidade

Public Integration API existente deve manter compatibilidade sempre que possivel.

Admin Internal API pode nascer com padrao novo e mais rigoroso, desde que documentado.

## Response admin padrao

Sucesso:

```json
{
  "success": true,
  "data": {},
  "meta": {
    "request_id": "req_...",
    "correlation_id": null
  }
}
```

Erro:

```json
{
  "success": false,
  "message": "Human readable message.",
  "error_code": "ADMIN_FORBIDDEN",
  "details": {},
  "meta": {
    "request_id": "req_...",
    "correlation_id": null
  }
}
```

## Paginacao

Padrao admin:

```json
{
  "success": true,
  "data": {
    "items": []
  },
  "meta": {
    "request_id": "req_...",
    "pagination": {
      "page": 1,
      "per_page": 25,
      "total": 100,
      "last_page": 4
    }
  }
}
```

## Codigos de erro admin

Prefixos recomendados:

- `ADMIN_AUTHENTICATION_REQUIRED`
- `ADMIN_FORBIDDEN`
- `ADMIN_PERMISSION_REQUIRED`
- `ADMIN_VALIDATION_FAILED`
- `ADMIN_ENTITY_NOT_FOUND`
- `ADMIN_OPERATION_NOT_ALLOWED`
- `ADMIN_JOB_NOT_RETRYABLE`
- `ADMIN_GRAPH_ACCOUNT_UNAVAILABLE`
- `ADMIN_AUDIT_REQUIRED`

## Meta obrigatoria

Responses admin devem incluir:

- `meta.request_id`;
- `meta.correlation_id` quando houver job/operacao assincrona;
- `meta.pagination` em listas paginadas.

## OpenAPI para TypeScript

Fluxo oficial:

```text
OpenAPI
  -> generated schema.ts
  -> typed API client
  -> TanStack Query hooks
  -> features
  -> pages/widgets
```

## Regras para frontend

- Nao criar tipo manual se OpenAPI ja define.
- Nao consumir campo nao documentado.
- Nao inferir permissao a partir de texto de erro.
- Usar `error_code` e status HTTP.
- Exibir `request_id` para suporte.

## Status HTTP

Recomendacao:

- `200` para leitura/sucesso sincrono.
- `201` para criacao.
- `202` para operacao aceita/assincrona.
- `400` para payload invalido geral.
- `401` para nao autenticado.
- `403` para sem permissao.
- `404` para recurso inexistente ou nao acessivel.
- `409` para conflito de estado.
- `422` para regra de negocio/validacao semantica.
- `500` para falha inesperada.
