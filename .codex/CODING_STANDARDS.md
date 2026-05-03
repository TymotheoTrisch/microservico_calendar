# Coding Standards

## Regra central

Padroes de codigo devem seguir a arquitetura da plataforma, nao apenas a necessidade imediata da rota.

## Backend

- Controllers validam request, delegam e formatam response.
- Application services coordenam caso de uso.
- Domain contem regras de negocio e politicas.
- Infrastructure contem persistencia, provedores externos e adaptadores.
- Admin deve usar namespaces dedicados conforme `backend-folder-organization.md`.
- Public API e Admin API nao devem compartilhar autorizacao por conveniencia.

## Frontend

O frontend admin deve ser React + TypeScript + Vite, fortemente tipado e organizado por features.

Regras:

- TanStack Query para server state.
- Zod para validacao de payloads externos quando necessario.
- React Router para rotas.
- Tailwind CSS e shadcn/ui para UI corporativa.
- Recharts para visualizacoes operacionais.
- Cliente HTTP tipado a partir de OpenAPI.
- Sem acoplamento direto entre pages; compartilhar comportamento via features/entities/shared.

## Contratos

- Alteracao de contrato exige OpenAPI atualizado.
- Frontend nao deve declarar tipos divergentes do contrato.
- Erros devem usar codigos estaveis.
- Responses admin devem incluir `meta.request_id`.

## Testes e validacao

- Validar comportamento no codigo real.
- Nao mascarar falha ajustando assertion sem entender causa.
- Nao chamar Microsoft Graph real em testes.
- Preservar fluxos Home Office, Blackout e Holiday quando a mudanca for Calendar Global.
