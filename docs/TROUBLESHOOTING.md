# Troubleshooting

## `vendor/autoload.php` Inexistente

Causa: dependencias PHP nao instaladas.

Solucao:

```bash
docker compose run --rm app composer install
```

## Timeout No Composer Ao Baixar Microsoft Graph

Use timeout maior e limpe pacote parcial:

```bash
docker compose run --rm app composer config process-timeout 2000
docker compose run --rm app composer install
```

Em Windows com Docker, prefira executar Composer dentro do container.

## Composer Local Sem OpenSSL

Causa: PHP local sem `extension=openssl`.

Solucao: habilitar OpenSSL no `php.ini` local ou executar Composer dentro do container.

## `php artisan view:cache` Falha

Causa: o projeto nao possui `resources/views`.

Solucao: nao usar `view:cache` no deploy. Use `optimize:clear`, `config:cache` e `route:cache`.

## Migration Falha Em PostgreSQL Vazio

Verifique:

- Ordem de criacao de tabelas.
- FK apontando para coluna sem primary/unique.
- Self-FK criada antes da tabela existir.
- Indice duplicado.
- SQL especifico de PostgreSQL.

Valide com banco temporario vazio antes de deploy.

## Worker Nao Processa Fila

Verifique:

```bash
docker compose ps
docker compose logs -f worker
docker compose exec app php artisan queue:restart
```

Confirme Redis, fila `sync,default` e variavel `QUEUE_CONNECTION=redis`.

## Scheduler Nao Executa

Verifique:

```bash
docker compose ps
docker compose logs -f scheduler
docker compose exec app php artisan schedule:list
```

## Erro De `APP_KEY`

Gere chave e atualize `.env`:

```bash
docker compose run --rm app php artisan key:generate --show
```

## PostgreSQL Ou Redis Indisponivel

Verifique `.env`, healthchecks e logs:

```bash
docker compose logs -f postgres
docker compose logs -f redis
docker compose ps
```

## Permissao De Logs Ou Storage

Verifique dono/permissao das pastas montadas e se o container consegue escrever em `storage`.

## Swagger Desatualizado

Valide OpenAPI:

```bash
npx.cmd --yes @apidevtools/swagger-cli validate docs/api/openapi.yaml
```

Limpe cache Laravel se necessario:

```bash
docker compose run --rm app php artisan optimize:clear
```

## Frontend Admin Com Erro De Contrato

Verifique:

- resposta real da Admin API no Network;
- schema Zod correspondente;
- `request_id` mostrado no modal de erro;
- se a rota admin esta autenticada e autorizada.

## Microsoft Graph

Verifique:

- tenant correto;
- client id e secret corretos;
- permissoes Graph concedidas;
- consentimento administrativo;
- rate limit;
- logs do worker;
- `integration_errors` e telemetry.
