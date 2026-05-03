# Product Vision

## Nome do produto

**Calendar Platform Enterprise**

## Visao

Calendar Platform Enterprise e uma plataforma corporativa para integracao, operacao, auditoria e exposicao controlada de dados de calendario. Ela combina uma API publica integravel, uma API administrativa interna, um painel administrativo operacional, uma base futura para embed/widget e uma camada de governanca de jobs, logs e auditoria.

O projeto nao deve ser tratado como um backend isolado de Microsoft Graph. Microsoft Graph e um provedor externo dentro da plataforma, nao a identidade do produto.

## Superficies do produto

### Public Integration API

Superficie publica/integravel para sistemas consumidores.

Responsabilidades:

- criar, atualizar, consultar e excluir eventos conforme contrato;
- expor calendar view;
- executar acoes de calendario como respond, cancel e forward;
- expor endpoints de sync controlados;
- manter compatibilidade com consumidores existentes;
- preparar suporte futuro a embed tokens.

### Admin Internal API

Superficie interna para operacao corporativa em `/api/admin/*`.

Responsabilidades:

- dashboard operacional;
- health e dependencies;
- inspecao de eventos;
- contas Graph;
- sync status;
- jobs monitor;
- retries/reprocessamentos;
- audit logs;
- gestao futura de consumers/tokens.

### Frontend Admin Panel

Primeira fase frontend. Aplicacao interna real para operacao e suporte.

Responsabilidades:

- tornar estados operacionais visiveis;
- reduzir diagnostico manual em banco/log;
- exibir falhas e pendencias de Graph;
- permitir retry/reprocessamento com permissao e auditoria;
- apoiar suporte corporativo.

### Future Embed Frontend Base

Base futura para widget/SDK/iframe externo.

Responsabilidades futuras:

- consumir token curto;
- respeitar escopo minimo;
- renderizar dados de calendario em sistemas terceiros;
- evitar vazamento de contratos administrativos.

### Observability, Audit, Jobs and Governance

Camada transversal.

Responsabilidades:

- `request_id` obrigatorio;
- `correlation_id` para jobs;
- logs estruturados;
- admin audit logs;
- diagnosticos de publicacao;
- politicas de permissao;
- rastreabilidade de acoes sensiveis.

## Personas

- **Integrator**: sistema consumidor da API publica.
- **Platform Operator**: usuario admin que monitora saude, jobs e contas.
- **Support Analyst**: investiga evento, falha de sync e divergencia local/Graph.
- **Auditor**: consulta historico de acoes e resultados.
- **Future Embed Consumer**: sistema externo que incorpora widget controlado.

## Principios de produto

- Contrato publico estavel.
- Admin separado e auditavel.
- Operacao diagnosticavel antes de automacao agressiva.
- Estado local nao pode esconder divergencia Graph.
- Frontend admin deve ser ferramenta de trabalho, nao landing page.
- Seguranca e observabilidade sao requisitos de primeira classe.

## Nao objetivos

- Nao ser proxy bruto do Microsoft Graph.
- Nao misturar API publica com operacao administrativa.
- Nao expor credenciais internas ao frontend.
- Nao implementar embed antes da fase definida.
- Nao reintroduzir `calendar_global_event` como contrato funcional.
