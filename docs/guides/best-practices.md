# Boas Praticas E Erros Comuns

## Boas praticas

### Use `owner_email` como chave funcional

Para fluxos de negocio, prefira `owner_email`. Reserve `calendar_account_id` para contexto tecnico, jobs e operacao interna.

### Use `calendar-view` para tela

Quando o objetivo for montar calendario, prefira `GET /api/calendar-view`. Essa rota foi desenhada para leitura consolidada local.

### Use `events` para detalhe

Quando o objetivo for diagnostico, auditoria funcional ou detalhe canonico do registro, use `GET /api/events`.

### Mantenha `worker` e `scheduler` ativos

Sem esses componentes, o sistema perde o comportamento esperado de producao.

### Use `idempotency_key` em produtores sujeitos a retry

Isso evita duplicidade acidental no write path.

### Trate sync como manutencao de base

O sync serve para manter a base local consistente. Ele nao deve fazer parte do fluxo de renderizacao normal de tela.

## Erros comuns

### Usar JWT Entra incorreto

Sintoma:

- `401` ou `403`

Correcao:

- confira `tenant`, `audience`, vencimento e se o `appid`/`azp` esta mapeado em `INTERNAL_AUTH_CONSUMERS_JSON`
- obtenha tokens apenas via `client_credentials` no backend do sistema consumidor

### Chamar o microservico diretamente do frontend externo

Problema:

- expõe token server-to-server ou credenciais Entra
- permite tentativa de trocar `owner_email`, `calendar_account_id` ou `eventId` no navegador

Correcao:

- use sempre `Frontend externo -> Backend do sistema externo -> Microservico Calendar`
- configure grants por consumidor com `allow_all_accounts=false` e listas de owners, equipes ou setores autorizados

### Chamar endpoint admin com `home_office`

Sintoma:

- `403 INTERNAL_AUTHORIZATION_FORBIDDEN`

Correcao:

- use o consumidor `calendar_global`

### Depender do Graph para leitura

Problema:

- aumenta latencia
- aumenta fragilidade
- ignora o objetivo do read model local

Correcao:

- consulte `calendar-view` e `events`

### Disparar sync por login

Problema:

- sobrecarrega fila e provider
- nao melhora a leitura consolidada

Correcao:

- mantenha o incremental recorrente interno e use sync manual apenas quando necessario

### Ignorar `sync-status`

Problema:

- dificulta diferenciar dado ausente de falha operacional

Correcao:

- use `GET /api/sync-status` como painel rapido de saude

### Enviar `organization` de consumidor nao autorizado

Problema:

- a API rejeita o payload

Correcao:

- apenas `home_office` pode enviar override organizacional

### Assumir que `items: []` sempre significa erro

Na pratica, pode significar:

- conta bootstrapada sem sync concluido
- janela sem eventos
- filtros restritivos
- falha operacional ainda nao investigada

Correcao:

- cruze a leitura com `sync-status`
