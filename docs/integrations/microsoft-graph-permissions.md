# Microsoft Graph - Rotas E Permissoes Para Solicitar Ao TI

## Objetivo

Este documento lista:

- as rotas do Microsoft Graph que o microservico usa hoje;
- as permissoes minimas que o TI precisa conceder no app registration;
- os dados que o time de infraestrutura precisa devolver para a aplicacao funcionar.

O objetivo e pedir acesso sem excesso de permissao e com rastreabilidade clara.

## Como Este Microservico Autentica No Graph

O servico usa autenticacao **app-only** com **OAuth 2.0 client credentials**.

Na pratica, isso significa:

- nao existe login interativo de usuario;
- nao usamos permissao delegada;
- o token e emitido para a aplicacao;
- o escopo solicitado em runtime e `https://graph.microsoft.com/.default`;
- as permissoes efetivas saem do conjunto de **Application permissions** concedidas no Microsoft Entra ID.

Para o TI, o pedido correto e:

- registrar ou ajustar um app no Microsoft Entra ID;
- conceder **Application permissions** no Microsoft Graph;
- aplicar **admin consent** para a organizacao.

## Permissoes Minimas Recomendadas

### Permissoes que cobrem o comportamento atual do servico

Solicitar estas permissoes de aplicativo:

| Permissao | Tipo | Necessidade no projeto | Observacao |
| --- | --- | --- | --- |
| `Calendars.ReadWrite` | Application | obrigatoria | cobre criacao, leitura, atualizacao, exclusao e sincronizacao delta de eventos |
| `MailboxSettings.ReadWrite` | Application | obrigatoria | cobre criacao e leitura da categoria `Home Office` em `masterCategories` |
| `GroupMember.Read.All` | Application | obrigatoria para resolucao dinamica de equipe/setor | cobre leitura dos grupos dos quais o usuario e membro via `transitiveMemberOf`; alguns tenants podem exigir `Group.Read.All` ou `Directory.Read.All` conforme politica do Entra |

### Por que essas permissoes bastam

- `Calendars.ReadWrite` ja cobre o que seria atendido por `Calendars.Read` e `Calendars.ReadBasic`.
- `MailboxSettings.ReadWrite` ja cobre o que seria atendido por `MailboxSettings.Read`.
- Como o servico **escreve** eventos e **cria** categorias, as variantes somente leitura nao sao suficientes para o comportamento atual.
- `GroupMember.Read.All` cobre a classificacao organizacional dinamica sem precisar configurar IDs fixos de grupos no `.env`.

## Matriz De Rotas X Permissoes

### Escrita de eventos

| Uso no microservico | Metodo | Rota Graph | Permissao minima por endpoint | Permissao pedida ao TI |
| --- | --- | --- | --- | --- |
| criar evento no calendario padrao do usuario | `POST` | `/users/{userId}/events` | `Calendars.ReadWrite` | `Calendars.ReadWrite` |
| criar evento em calendario especifico | `POST` | `/users/{userId}/calendars/{calendarId}/events` | `Calendars.ReadWrite` | `Calendars.ReadWrite` |
| atualizar evento no calendario padrao | `PATCH` | `/users/{userId}/events/{eventId}` | `Calendars.ReadWrite` | `Calendars.ReadWrite` |
| atualizar evento em calendario especifico | `PATCH` | `/users/{userId}/calendars/{calendarId}/events/{eventId}` | `Calendars.ReadWrite` | `Calendars.ReadWrite` |
| excluir evento no calendario padrao | `DELETE` | `/users/{userId}/events/{eventId}` | `Calendars.ReadWrite` | `Calendars.ReadWrite` |
| excluir evento em calendario especifico | `DELETE` | `/users/{userId}/calendars/{calendarId}/events/{eventId}` | `Calendars.ReadWrite` | `Calendars.ReadWrite` |

### Leitura e sincronizacao de eventos

| Uso no microservico | Metodo | Rota Graph | Permissao minima por endpoint | Permissao pedida ao TI |
| --- | --- | --- | --- | --- |
| leitura por janela de tempo no calendario padrao | `GET` | `/users/{userId}/calendarView?startDateTime={...}&endDateTime={...}` | `Calendars.ReadBasic` ou superior | `Calendars.ReadWrite` |
| leitura por janela de tempo em calendario especifico | `GET` | `/users/{userId}/calendars/{calendarId}/calendarView?startDateTime={...}&endDateTime={...}` | `Calendars.ReadBasic` ou superior | `Calendars.ReadWrite` |
| delta sync no calendario padrao | `GET` | `/users/{userId}/calendarView/delta?startDateTime={...}&endDateTime={...}` | `Calendars.Read` ou superior | `Calendars.ReadWrite` |
| delta sync com `@odata.nextLink` ou `@odata.deltaLink` | `GET` | URL devolvida pelo Graph | `Calendars.Read` ou superior | `Calendars.ReadWrite` |

Observacao:

- quando o servico trabalha com `calendarId`, ele usa a variante do SDK para o calendario especifico;
- quando trabalha sem `calendarId`, usa o calendario padrao do usuario;
- mesmo nos fluxos de leitura, mantemos `Calendars.ReadWrite` porque o mesmo app tambem faz escrita.

### Categorias de Outlook

| Uso no microservico | Metodo | Rota Graph | Permissao minima por endpoint | Permissao pedida ao TI |
| --- | --- | --- | --- | --- |
| listar categorias existentes da mailbox | `GET` | `/users/{userId}/outlook/masterCategories` | `MailboxSettings.Read` | `MailboxSettings.ReadWrite` |
| criar categoria `Home Office` quando nao existir | `POST` | `/users/{userId}/outlook/masterCategories` | `MailboxSettings.ReadWrite` | `MailboxSettings.ReadWrite` |

### Resolucao organizacional dinamica

| Uso no microservico | Metodo | Rota Graph | Permissao minima por endpoint | Permissao pedida ao TI |
| --- | --- | --- | --- | --- |
| listar grupos Entra ID de um usuario para classificar equipe/setor | `GET` | `/users/{userId}/transitiveMemberOf/microsoft.graph.group?$select=id,displayName,mail,securityEnabled` | `GroupMember.Read.All` ou permissao superior aceita pelo tenant | `GroupMember.Read.All` |

## Quando Cada Grupo De Rotas E Usado

### Home office

Quando o sistema interno cria, atualiza ou remove um evento generico com `source_system=home_office`, o microservico:

1. garante a categoria `Home Office` na mailbox do colaborador;
2. publica o evento no Graph;
3. atualiza ou remove esse evento conforme o ciclo de vida interno.

Por isso, o fluxo de home office depende de:

- `MailboxSettings.ReadWrite`
- `Calendars.ReadWrite`

### Sync administrativo

Quando o servico executa sincronizacao full ou incremental de uma conta, ele consulta:

- `calendarView`
- `calendarView/delta`
- `transitiveMemberOf/microsoft.graph.group` para atualizar o snapshot organizacional da conta, sem lookup Graph nas rotas de leitura

Por isso, o fluxo de sync depende de:

- `Calendars.ReadWrite`
- `GroupMember.Read.All`

## Pedido Objetivo Para O TI

Voce pode enviar algo proximo disto:

```text
Precisamos de um app registration no Microsoft Entra ID para integracao server-to-server com Microsoft Graph.

Tipo de autenticacao:
- OAuth 2.0 client credentials
- sem login interativo
- sem delegated permissions

Microsoft Graph - Application permissions necessarias:
- Calendars.ReadWrite
- MailboxSettings.ReadWrite
- GroupMember.Read.All

Necessario aplicar admin consent para o tenant.

O app sera usado para:
- criar, atualizar e excluir eventos em calendarios de usuarios;
- consultar calendarView e calendarView/delta para sincronizacao;
- listar/criar categorias Outlook em masterCategories, especialmente a categoria "Home Office".
- consultar os grupos Entra ID de cada usuario sincronizado para resolver equipe e setor dinamicamente.
```

## Dados Que O TI Precisa Entregar Para A Aplicacao

Depois do cadastro e consentimento, o time precisa receber:

- `tenant_id`
- `client_id`
- `client_secret`
- confirmacao de que o consentimento administrativo foi aplicado

Esses valores preenchem:

- `MICROSOFT_GRAPH_TENANT_ID`
- `MICROSOFT_GRAPH_CLIENT_ID`
- `MICROSOFT_GRAPH_CLIENT_SECRET`
- `MICROSOFT_GRAPH_SCOPE=https://graph.microsoft.com/.default`

## Recomendacao De Seguranca Para O TI

As permissoes `Calendars.ReadWrite` e `MailboxSettings.ReadWrite` em modo application podem atingir mailboxes do tenant inteiro.

Se a politica da empresa exigir escopo reduzido, vale pedir ao TI para avaliar:

- limitar o app a um conjunto especifico de mailboxes;
- aplicar **Application Access Policy** quando a governanca do tenant exigir restricao por grupo ou conjunto de caixas.

Observacao importante:

- esta recomendacao e baseada na documentacao oficial da propria Microsoft para `Calendars.ReadWrite`, `MailboxSettings.Read` e `MailboxSettings.ReadWrite`, que informam a possibilidade de restricao por application access policy.

## O Que Nao Precisa Pedir Neste Momento

Hoje o microservico **nao** precisa destas permissoes para o comportamento implementado:

- `User.Read`
- `User.Read.All`
- `Mail.Read`
- `Mail.ReadWrite`
- `Files.Read.All`
- permissoes delegadas

Tambem nao ha uso atual de:

- webhooks/subscriptions do Graph;
- Teams APIs;
- contatos;
- SharePoint.

Ha uso de grupos do Entra ID apenas para resolucao organizacional dinamica por usuario. Esse uso deve ser concedido como **Application permission**; permissao delegada `GroupMember.Read.All` nao atende este microservico porque o fluxo usa client credentials.

## Fontes Oficiais

- Create event: https://learn.microsoft.com/en-us/graph/api/user-post-events?view=graph-rest-1.0
- Update event: https://learn.microsoft.com/en-us/graph/api/event-update?view=graph-rest-1.0
- Delete event: https://learn.microsoft.com/en-us/graph/api/event-delete?view=graph-rest-1.0
- List calendarView: https://learn.microsoft.com/en-us/graph/api/user-list-calendarview?view=graph-rest-1.0
- Delta query para eventos em calendar view: https://learn.microsoft.com/en-us/graph/api/event-delta?view=graph-rest-1.0
- List masterCategories: https://learn.microsoft.com/en-us/graph/api/outlookuser-list-mastercategories?view=graph-rest-1.0
- Create Outlook category: https://learn.microsoft.com/en-us/graph/api/outlookuser-post-mastercategories?view=graph-rest-1.0
- List user transitive memberOf: https://learn.microsoft.com/en-us/graph/api/user-list-transitivememberof?view=graph-rest-1.0
- Permissions reference: https://learn.microsoft.com/en-us/graph/permissions-reference?view=graph-rest-1.0

## Observacoes De Implementacao

As rotas listadas acima foram cruzadas com o codigo atual do projeto, principalmente:

- `app/Integrations/MicrosoftGraph/Clients/MicrosoftGraphCalendarClient.php`
- `app/Integrations/MicrosoftGraph/Clients/MicrosoftGraphUserGroupClient.php`
- `app/Integrations/MicrosoftGraph/Auth/MicrosoftGraphClientCredentialsProvider.php`
- `config/services.php`

Inferencia explicita:

- a exigencia de **Application permissions** decorre do uso de client credentials com escopo `.default`;
- a necessidade pratica de pedir `Calendars.ReadWrite` e `MailboxSettings.ReadWrite` decorre do conjunto completo de operacoes realmente implementadas pelo microservico, nao apenas de um endpoint isolado.
