# Home Office Context

Home Office permanece como fluxo integrado distinto dentro da plataforma.

## Regra de protecao

Quando a tarefa for Calendar Global, nao alterar Home Office por conveniencia.

## Papel na plataforma

Home Office continua sendo consumidor/fluxo de negocio que publica eventos ou estados de calendario conforme regras proprias. Ele nao deve ser confundido com:

- Admin Internal API;
- Frontend Admin Panel;
- Calendar Global source system;
- Future Embed.

## Cuidados

- Preservar semanticas existentes de create/update/delete.
- Preservar testes existentes.
- Nao reutilizar permissoes publicas de Home Office para rotas admin.
- Nao transformar regras especificas de Home Office em regra global sem validacao.

## Operacao

Estados e falhas de Home Office podem ser expostos futuramente no painel admin, mas como diagnostico operacional, nao como alteracao de dominio.
