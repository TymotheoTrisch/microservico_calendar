# Frontend Folder Organization

Estrutura oficial:

```text
frontend/admin/src/
  app/
  pages/
  features/
  entities/
  widgets/
  shared/
  api/
  auth/
  types/
  hooks/
  layouts/
  providers/
  routes/
  schemas/
  constants/
```

## `app/`

Bootstrap da aplicacao.

Conteudo esperado:

- inicializacao do React;
- registro de providers globais;
- configuracao de query client;
- configuracao de router;
- estilos globais.

Nao deve conter regra de feature.

## `pages/`

Componentes de pagina roteaveis.

Exemplos:

- `DashboardPage`;
- `EventsPage`;
- `EventDetailsPage`;
- `JobsPage`;
- `AuditLogsPage`.

Pages devem orquestrar features/widgets, nao implementar regras profundas.

## `features/`

Casos de uso de produto.

Exemplos:

- `retry-job`;
- `inspect-event`;
- `filter-jobs`;
- `view-publication-diagnostics`;
- `trigger-account-sync`.

Cada feature pode conter componentes, hooks, schemas e helpers especificos.

## `entities/`

Representacoes de entidades de dominio no frontend.

Exemplos:

- `event`;
- `calendar-account`;
- `sync-job`;
- `audit-log`;
- `publication-diagnostic`.

Use para formatadores, labels, badges e tipos derivados.

## `widgets/`

Blocos compostos de UI usados em pages.

Exemplos:

- `OperationalSummary`;
- `JobsStatusChart`;
- `EventDiagnosticsPanel`;
- `GraphAccountsTable`.

Widgets podem combinar varias features/entities, mas nao devem chamar API diretamente se isso pertencer a feature/hook.

## `shared/`

Componentes e utilitarios reutilizaveis sem conhecimento de dominio especifico.

Exemplos:

- table base;
- empty state;
- error boundary;
- copy request id;
- date formatting.

## `api/`

Cliente HTTP tipado e integracao com OpenAPI.

Conteudo esperado:

- client gerado ou wrapper;
- interceptors;
- normalizacao de erro;
- anexacao de auth;
- leitura de `request_id`.

Nao colocar componentes aqui.

## `auth/`

Estado e fluxos de autenticacao administrativa.

Conteudo esperado:

- login/logout;
- usuario atual;
- permissoes;
- route guards;
- preparacao para SSO/Entra ID.

## `types/`

Tipos globais que nao pertencem a uma feature especifica.

Preferir tipos gerados de OpenAPI. Tipos manuais devem ser excecao justificada.

## `hooks/`

Hooks compartilhados e genericos.

Hooks de feature devem ficar dentro de `features/`.

## `layouts/`

Estruturas de pagina.

Exemplos:

- `AdminShell`;
- `AuthLayout`;
- `TwoColumnDetailsLayout`.

## `providers/`

Providers React globais.

Exemplos:

- QueryClientProvider;
- AuthProvider;
- ThemeProvider;
- ToastProvider.

## `routes/`

Definicao de rotas, guards e lazy loading.

## `schemas/`

Schemas Zod compartilhados.

Schemas especificos de feature devem ficar na propria feature quando nao forem reutilizados.

## `constants/`

Constantes estaveis de aplicacao.

Nao colocar configuracao sensivel hardcoded.

## Regra de dependencia

`pages` podem depender de `features`, `widgets`, `entities` e `shared`.

`features` podem depender de `entities`, `api`, `shared`, `schemas` e `types`.

`shared` nao deve depender de dominio.
