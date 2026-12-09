# Roadmap — Unique Formas | Custos 3D

> Estado verificado no código em 2026-12-09. Status: ✅ concluído ·
> 🔨 em desenvolvimento · ⏳ pendente. Símbolos devem ser revistos ao
> concluir cada tarefa (com verificação da implementação, não por memória).

## Módulos do sistema

| Módulo | Menu (`TABS`) | Backend (`case`) | Status |
|---|---|---|---|
| Painel / Dashboard + KPIs | `painel` | `load` | ✅ concluído |
| Clientes | `clientes` | `cliente`, `cliente_del` | ✅ concluído |
| Produtos (simples e composto, lotes, custos) | `produtos` | `prod`, `delprod`, `montar`, `fil` | ✅ concluído |
| Vendas (venda/pedido/brinde; consignação legada) | `vendas` | `venda`, `venda_op`, `fp` | ✅ concluído |
| Consignados (módulo novo: QR, notificações, baixa ao vender) | `consignados` | `consignado` (+ `consignado_cliente.php`) | ✅ concluído |
| Estoque (por lote/agrupado, ajustes, histórico, colunas Consignado/Vendido) | `estoque` | `ajuste`, `load` (`consItens`) | ✅ concluído |
| Simulador de custos | `simulador` | — (cálculo no front) | ✅ concluído |
| Usuários e Permissões (RBAC, níveis, permissões, log, recuperação) | `usuarios` | `usuarios`, `permissoes` | ✅ concluído |
| Configurações (custos, filamentos, formas de pagamento, backup import/export) | `config` | `cfg`, `fil`, `fp`, `import` | ✅ concluído |

## Funcionalidades pendentes / em aberto

| Item | Detalhe | Prioridade |
|---|---|---|
| Reteste QR Code Android | Confirmar leitura do QR 500×500 `ecc=H` em PDF novo | 🔨 em andamento (aguardando usuário) |
| `consignado_qr.php` migrado | Aponta para `api.qrserver.com` (500×500, `margin=2`, `ecc=H`), mesmo padrão de `consignado_pdf.php` | ✅ concluído |
| Sincronia `deploy_hostinger/` | Cópia antiga defasada aposentada e removida do disco (não usa mais como referência) | ✅ concluído |
| Commit/merge das correções acumuladas | Merge da branch `fix/estoque-colunas-consignado` na `master` (commit `3a585f5`, --no-ff) | ✅ concluído |
| Responsividade mobile `consignado_cliente.php` | Tela pública por token/QR reescrita: cards por linha no mobile, inputs 16px, touch >= 44px, breakpoints 760/480px. Merge na `master` (commit `9549848`) e deploy na Hostinger (job `01a25ad1...`, succeeded) concluídos | ✅ concluído |
| Busca e filtros na aba Consignados (admin) | Barra de pesquisa (cliente/telefone/nº), filtro de status (ativo/concluído) e filtro de data (de/até), na mesma linha do botão Novo Consignado. Branch `feat/consignados-filtros-busca` (commit `b44397e`), aguardando merge e deploy | 🔨 em andamento (local) |
| Importação do banco na Hostinger | Banco criado; import do SQL é manual via phpMyAdmin (MCP não expõe SQL) | ⏳ pendente (manual) |

## Melhorias futuras (backlog)

- Refatorar `api.php`/`app.js` (hoje monolíticos) em módulos por domínio,
  mantendo compatibilidade das ações `?a=...`.
- Testes automatizados (hoje só validação manual/local).
- Unificar consignado legado (`vendas.tipo='consignacao'`) com o módulo novo,
  removendo a dupla leitura em Estoque/KPIs quando não houver mais legado.
- Melhorar acessibilidade/responsividade do painel admin (mobile) — a tela
  pública do cliente já foi modernizada; o admin ainda é denso.
- Observabilidade: página/endpoint de saúde (`load`) com versão do build
  para confirmar deploy sem depender do cache.

## Decisões técnicas permanentes

- **Sem framework/bundler:** manter SPA vanilla + PHP puro (decisão vigente;
  qualquer mudança exige registro aqui e em `CONTINUITY.md`).
- **Schema "preguiçoso":** `ensureSchema()`/`CONSIGNADOS_DDL` criam/atualizam
  tabelas no primeiro uso — mudanças de schema devem ser idempotentes.
- **Baixa de consignado:** cliente confirma venda → grava em
  `consignado_vendas`, atualiza `qtd_vendida` e insere ajuste negativo em
  `estoque_ajustes` ("Venda consignado …"); Estoque soma isso em **Vendido**
  e mostra `entregue - vendido` em **Consignado**, sem alterar o saldo (`disp`).
