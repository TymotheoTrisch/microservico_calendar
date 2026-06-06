# AGENTS.md

Guia unico para agentes e colaboradores que alteram este repositorio.
Leia este arquivo antes de editar codigo. Para documentacao funcional e
operacional, use [`docs/README.md`](docs/README.md).

## 1. Identidade do produto

O projeto e a **Calendar Platform Enterprise**, uma plataforma corporativa de
calendario composta por:

1. API de integracao operacional para Home Office e Calendar Global.
2. API administrativa interna em `/api/admin/*`.
3. Painel administrativo React.
4. Modelo canonico local e read model para consultas sem Graph em tempo real.
5. Workers, scheduler, auditoria, telemetry e reconciliacao operacional.
6. Integracao assincrona com Microsoft Graph.

O servico nao e um proxy bruto do Microsoft Graph. Consumidores usam o contrato
canonico da plataforma; detalhes do provider ficam encapsulados.

## 2. Objetivos e invariantes

- Manter leitura de tela no banco/read model local.
- Preservar `event_links` como vinculo entre evento canonico e provider.
- Preservar `sync_jobs` como trilha operacional de trabalhos assincronos.
- Usar `owner_email` como chave externa principal; UUIDs continuam internos.
- Manter Admin API, auth administrativa e auth operacional separadas.
- Tratar `source_system` como contexto, auditoria e semantica funcional, nunca
  como fronteira primaria de permissao.
- Autorizar operacoes por ator, perfil, scopes, operations e grants.
- Nunca persistir ou registrar tokens, secrets ou hashes sensiveis em texto.
- Atualizar OpenAPI e documentacao quando contratos ou comportamento mudarem.
- Nao chamar Microsoft Graph real em testes automatizados.

## 3. Stack atual

### Backend

- PHP `8.4`
- Laravel `12`
- PostgreSQL `17`
- Redis `7` para cache, rate limit e filas
- PHPUnit `11`
- Microsoft Graph SDK/Kiota
- Nginx + PHP-FPM

### Frontend administrativo

- React `18`
- TypeScript `5.6`
- Vite `5`
- React Router `6`
- TanStack Query `5`
- Axios
- Zod
- Tailwind CSS `3`
- Lucide React
- MSAL Browser para login Microsoft Entra

### Runtime

O ambiente oficial de desenvolvimento usa Docker Compose:

- `app`: Laravel/PHP-FPM
- `nginx`: entrada HTTP e Swagger
- `worker`: filas `sync,default`
- `scheduler`: `php artisan schedule:work`
- `postgres`: persistencia
- `redis`: cache/fila/rate limit
- `pgadmin`: ferramenta local opcional

Docker e a fonte autoritativa para migrations e testes de backend.

## 4. Superficies da plataforma

### API operacional

Rotas principais:

- `/api/auth/*`: emissao, refresh, consulta e revogacao de sessao operacional.
- `/api/events*`: leitura, escrita, telemetry e acoes de evento.
- `/api/calendar-view`: leitura consolidada.
- `/api/sync-status` e `/api/sync/*`: status e operacoes de sincronizacao.
- `/api/health/*`: liveness e readiness publicos.

Todas as rotas operacionais protegidas usam token opaco local emitido pelo
microservico.

### API administrativa

Rotas `/api/admin/*` usam sessao administrativa e permissao explicita por rota.
Elas suportam operacao, suporte, contas Outlook, jobs, reconciliacao, auditoria
e seguranca.

### Painel administrativo

Fica em `frontend/admin`. Consome principalmente `/api/admin/*`. A ferramenta
de teste de token operacional e uma excecao controlada que chama `/api/auth/*`.

## 5. Autenticacao e autorizacao

### Operacional

`POST /api/auth/token` aceita:

- `trusted_application`: automacao tecnica autenticada por
  `credential_id + client_secret`.
- `trusted_application_user`: aplicacao confiavel agindo em nome de usuario
  humano validado por `id_token` Microsoft Entra.

O microservico emite token opaco e persiste somente `token_hash`.

Refresh operacional:

- usa transacao e `lockForUpdate()`;
- revoga o token anterior;
- preserva `session_chain_id`;
- respeita `absolute_expires_at`;
- revalida consumer, conta, perfil e permissoes atuais.

### Administrativa

- Login local/bootstrap existe para primeira carga e emergencia.
- Login Entra humano troca token Microsoft por sessao administrativa opaca.
- Roles tecnicas ficam em `admin_users/admin_roles`.
- Governanca de calendario fica em `calendar_accounts` e
  `admin_calendar_access_profiles`.
- O ultimo `platform_admin` ativo nao pode ser removido/desabilitado.

## 6. Arquitetura backend

### Fluxo esperado

```text
Route
  -> Middleware
  -> Form Request / validacao
  -> Controller
  -> Handler ou Application Service
  -> Domain Policy / Entity
  -> Contract
  -> Infrastructure Repository / Graph Client
  -> Resource / API Response
```

### Pastas

- `app/Http/Controllers`: borda HTTP; controllers finos.
- `app/Http/Requests`: validacao e conversao de payload para DTO.
- `app/Http/Middleware`: autenticacao, autorizacao, contexto, rate limit e audit.
- `app/Http/Resources`: serializacao da API operacional.
- `app/Application/Handlers`: casos de uso principais de eventos/leitura.
- `app/Application/Services`: orquestracao reutilizavel e workflows.
- `app/Application/Admin`: actions/queries especificas da Admin API.
- `app/Application/Auth`: sessao, credenciais e auth operacional.
- `app/Application/Contracts`: interfaces para infraestrutura.
- `app/Application/DTOs`: entradas e saidas tipadas.
- `app/Domain`: entidades, enums e policies sem dependencia de HTTP/Graph.
- `app/Infrastructure/Persistence`: Eloquent models, mappers e repositories.
- `app/Infrastructure/Security`: validadores e sanitizacao.
- `app/Integrations/MicrosoftGraph`: auth, clients, DTOs, mappers e exceptions.
- `app/Jobs`: execucao assincrona de Graph, sync e reprocessamento.
- `app/Support`: contexto, responses, exceptions e utilitarios transversais.
- `app/Providers/FoundationServiceProvider.php`: bindings de contracts e clients.

### Controllers

- Preferir controllers invocaveis para uma unica acao.
- Controller recebe request tipado e dependencia do caso de uso por injecao.
- Controller nao acessa Eloquent nem Microsoft Graph diretamente.
- Controller nao controla transacoes complexas.
- Respostas operacionais usam Resources/contrato existente.
- Respostas admin usam `AdminApiResponse` e incluem `meta.request_id`.

Exemplo de responsabilidade:

```php
public function __invoke(CreateCalendarEventRequest $request, CreateCalendarEventHandler $handler): JsonResponse
{
    $event = $handler->handle($request->toInput(), $consumer);

    return response()->json([...], 201);
}
```

### Handlers e services

- Handler representa um caso de uso principal.
- Service centraliza workflow reutilizavel ou regra de aplicacao.
- Regra pura de negocio pertence ao Domain.
- Dependencias entram no construtor com property promotion e `readonly`.
- Metodos publicos devem expor DTOs/entidades, nao arrays ambiguos, quando o
  contrato for relevante.
- Transacoes devem ficar no service que possui o workflow completo.

### Construtores e DTOs

- Usar injecao de dependencia pelo container Laravel.
- Preferir `private readonly` para dependencias.
- Preferir `final readonly class` para DTOs e entidades imutaveis.
- Usar named arguments quando houver muitos campos ou semantica complexa.
- Nao buscar dependencias com `app()` fora de pontos exigidos pelo framework,
  como `failed()` de jobs.
- Configuracoes externas entram por `config()` ou factories registradas no
  `FoundationServiceProvider`, nunca hardcoded.

### Persistencia

- Domain entities nao devem depender de Eloquent.
- Repositories implementam contracts de `app/Application/Contracts`.
- Mappers convertem Eloquent models para entidades/DTOs.
- Eloquent models ficam em Infrastructure e definem casts/relationships.
- UUID e o identificador interno padrao das tabelas de dominio.
- Required columns, foreign keys, unique constraints e indices devem ser
  definidos explicitamente em migrations.
- Nao alterar migration ja publicada para corrigir ambiente existente; criar
  migration de compatibilidade.

### Jobs

- Jobs implementam `ShouldQueue`.
- Jobs Graph usam fila `sync`.
- Payload do construtor deve conter identificadores/valores serializaveis, nao
  models Eloquent.
- Configurar `tries`, `timeout` e `backoff` conforme risco externo.
- Delegar regra a services; `handle()` coordena execucao e classificacao de erro.
- Erro Graph retryable deve ser relancado para retry.
- Falha permanente deve ser registrada por service de falha/auditoria.
- Implementar `failed(Throwable $exception)` quando a falha final precisa ser
  persistida.

## 7. Modelo de dados

### Calendario e organizacao

- `calendar_accounts`: contas Outlook, sync e snapshot organizacional.
- `calendar_events`: evento canonico.
- `calendar_event_read_models`: projecao local de consulta.
- `event_links`: vinculo com evento/provider externo.
- `organization_directory_entries`: snapshot de organizacao.

### Operacao e observabilidade

- `sync_jobs`: jobs e operacoes persistidas.
- `sync_checkpoints`: delta/checkpoints por conta.
- `audit_logs`: auditoria funcional e de seguranca.
- `integration_errors`: falhas externas sanitizadas.
- `calendar_event_reconciliation_findings`: divergencias detectadas.
- `reconciliation_alerts`: alertas agregados da reconciliacao.

### Consumers e auth operacional

- `api_consumers`
- `api_consumer_scopes`
- `api_consumer_operations`
- `api_consumer_grants`
- `api_consumer_credentials`
- `auth_sessions`

### Administracao

- `admin_users`
- `admin_roles`
- `admin_role_permissions`
- `admin_user_roles`
- `admin_sessions`
- `admin_calendar_access_profiles`

Algumas tabelas intermediarias antigas podem aparecer no historico de
migrations e depois serem removidas/migradas. Consulte o schema aplicado e os
models atuais antes de assumir que ainda existem.

## 8. Microsoft Graph e sincronizacao

- Graph nunca e chamado diretamente por controllers.
- `MicrosoftGraphCalendarClient` implementa contracts de provider/action.
- Exceptions Graph sao classificadas em retryable/permanent/rate limit/timeout.
- Escrita Graph e assincrona.
- Full sync, incremental sync e range sync atualizam estado local e checkpoints.
- Token/delta token Graph nunca deve aparecer em responses ou logs.
- Leitura de UI nao deve depender de Graph online.
- `calendar_global`, `home_office`, `blackout_period` e `holiday` possuem regras
  funcionais diferentes; preservar testes de caracterizacao ao alterar fluxo.

## 9. Frontend administrativo

### Estrutura

- `src/api`: Axios clients, chamadas e normalizacao de erros.
- `src/auth`: storage de sessao, MSAL e helpers de permissao.
- `src/app/providers`: providers globais.
- `src/routes`: rotas e protecao.
- `src/layouts`: layouts autenticado/publico.
- `src/pages`: telas roteaveis.
- `src/features`: componentes de dominio reutilizaveis.
- `src/shared`: componentes, formatadores e utilitarios comuns.
- `src/schemas`: validacao Zod de contratos externos.
- `src/types`: tipos TypeScript.

### Regras

- Usar TanStack Query para server state.
- Validar payload externo relevante com Zod.
- Usar o `httpClient` compartilhado e o refresh de sessao existente.
- Nao duplicar regra de autorizacao definitiva no frontend.
- Nao persistir tokens Microsoft ou secrets.
- Usar componentes e estilos existentes antes de criar novos padroes.
- Usar Lucide para icones.
- Manter telas administrativas densas, claras e orientadas a operacao.
- Atualizar tipos/schemas quando a Admin API mudar.

## 10. Documentacao

- `docs/README.md`: indice.
- `docs/architecture`: arquitetura e modelo atual.
- `docs/guides`: guias transversais.
- `docs/integrations`: contratos por consumidor/provider.
- `docs/operations`: runbooks e testes manuais.
- `docs/api/openapi.yaml`: contrato HTTP canonico.
- `docs/BACKLOG.md`: unico backlog resumido.

Nao criar novos arquivos de plano/checklist. Trabalho futuro entra no backlog;
historico detalhado fica no Git e nos pull requests.

## 11. Metodo de trabalho agil

O repositorio usa um fluxo leve de **Kanban com entregas verticais**:

1. Identificar superficie, comportamento e risco.
2. Ler codigo, testes e docs atuais antes de planejar.
3. Registrar apenas itens futuros relevantes em `docs/BACKLOG.md`.
4. Implementar a menor entrega completa que preserve contratos existentes.
5. Validar com testes direcionados durante a implementacao.
6. Executar validacao ampla antes do commit.
7. Separar commits por responsabilidade.
8. Abrir PR draft, registrar riscos e deixar homologacoes manuais explicitas.

Definicao de pronto:

- comportamento implementado;
- auth/autorizacao/auditoria revisadas;
- contratos e docs alinhados;
- testes direcionados e suite completa verdes;
- nenhum secret/token em diff ou logs;
- migrations e runtime Docker validados quando afetados;
- pendencias manuais registradas no PR ou backlog.

## 12. Comandos principais

### Stack local

```powershell
docker compose up -d --build
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan route:list --path=api
docker compose exec -T app php artisan schedule:list
```

### Testes backend

```powershell
docker compose exec -T app php artisan test
docker compose exec -T app php artisan test tests/Feature/ArquivoTest.php
```

Os testes usam SQLite `:memory:` e bloqueiam configuracao insegura. Nao alterar
essa protecao para apontar testes para PostgreSQL real.

### Frontend

```powershell
cd frontend/admin
npm.cmd install
npm.cmd run build
npm.cmd run lint
```

### Contrato e diff

```powershell
npx.cmd --yes @apidevtools/swagger-cli validate docs/api/openapi.yaml
git diff --check
```

### Operacao util

```powershell
docker compose exec -T app php artisan consumers:list
docker compose exec -T app php artisan consumers:show calendar_global
docker compose exec -T app php artisan auth:service-credentials:list calendar_global
docker compose exec -T app php artisan auth:sessions:list
docker compose exec -T app php artisan auth:sessions:prune --retention-days=30 --dry-run
docker compose exec -T app php artisan calendar:reconcile-events --dry-run --limit=100
```

## 13. Seguranca

- Nunca incluir `.env`, secrets, tokens, certificados ou payloads reais.
- Nunca logar Authorization header, token Entra/Graph, token opaco ou hash.
- Credenciais locais armazenam apenas `secret_hash`.
- Sessoes armazenam apenas `token_hash`.
- Erros de credencial devem ser genericos para evitar enumeracao.
- Acoes sensiveis precisam de permissao explicita e auditoria.
- Respostas/logs devem manter `request_id`/`correlation_id` quando aplicavel.
- Preservar bootstrap administrativo de emergencia.
- Nao ampliar acesso com filtros enviados pelo frontend.

## 14. Antes de concluir uma alteracao

Confirme:

1. Qual superficie foi alterada?
2. Qual contrato HTTP ou evento operacional mudou?
3. Qual autenticacao e permissao se aplicam?
4. Qual auditoria/diagnostico existe?
5. Ha impacto em Home Office, Calendar Global, admin ou Graph?
6. OpenAPI e docs atuais foram atualizados?
7. Testes felizes, erros e autorizacao foram cobertos?
8. Migrations, scheduler, workers ou deploy precisam ser validados?
9. O diff esta livre de secrets e arquivos locais?
10. Pendencias manuais foram registradas no backlog/PR?
