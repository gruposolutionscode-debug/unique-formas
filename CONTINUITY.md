# Continuidade — Unique Formas

> Registro vivo de estado. Atualizar ao concluir cada tarefa relevante e antes
> de encerrar a sessão. Na próxima sessão, começar por aqui + `CLAUDE.md`.

## Última atividade

**2026-12-09** — Implementado o sistema profissional de memória/continuidade
(documentação), **sem alterar funcionalidades**: criados `CLAUDE.md`,
`CONTINUITY.md` e `ROADMAP.md` na raiz a partir de diagnóstico do projeto.

Atividade funcional anterior (deployado em 2026-12-09 via MCP da Hostinger):

- Correção das colunas **Consignado/Vendido** do menu Estoque para ler o
  módulo novo (`consignado_itens`) em vez só da tabela legada `vendas`.
- Correção de refresh: ao salvar um consignado, `app.js` passou a chamar
  `await carregar()` (recarrega `load`/`consItens`) em vez de só
  `carregarConsignados();render()`. Resultado: o Estoque atualiza sem F5.

Deploy Hostinger: job `01a258fe-bb07-7e2d-b388-17ffdbe81343`, HTTP 200,
cache servidor+CDN limpo. Só `api.php` e `app.js` foram enviados no pacote.

Branch atual de trabalho: `fix/estoque-colunas-consignado`
(criada a partir de `feat/consignado-tempo-real`).

## Arquivos efetivamente modificados (sessões recentes, deployados)

| Arquivo | O que mudou |
|---|---|
| `api.php` | `load` retorna `usuario`, `permissoes` e `consItens`; case `reset` removido |
| `app.js` | Menu filtrado por permissões; ordem do menu; KPI consignados; campo cliente por digitação no consignado; `closest('[data-cpp]')`; modal QR com Abrir/Copiar; formatação de telefone `(dd) 99999-9999`; card "Zerar banco" removido; salvar consignado usa `carregar()` |
| `style.css` | `.mbox` com `overflow: visible` (lista de busca do modal não fica cortada) |
| `consignado_cliente.php` | Tela do cliente responsiva/moderna; "Consignado Finalizado" (número, cliente, valores, última venda); coluna "Qtd vendidas"; limpa "0" ao focar |
| `consignado_pdf.php` | Espaçamento entre rótulo/valor (texto não sobreposto); link em linha própria; QR Code embutido via `api.qrserver.com` (Google Chart foi descontinuado) |

> Em 2026-12-09 as alterações funcionais foram commitadas na branch
> `fix/estoque-colunas-consignado`: `d383fea` (docs de continuidade) e
> `ea892c1` (correções funcionais deployadas). Árvore limpa de
> modificações rastreadas; restam apenas arquivos não rastreados
> (backups `.sql`, `.hostinger/`, `deploy_hostinger/`, zips e spec).

## Funcionalidades concluídas

- Painel/KPIs, Produtos (simples/composto+montagem), Clientes, Vendas
  (venda/pedido/brinde/consignação legada), Estoque (lotes/agrupado/ajustes/histórico),
  Simulador, Configurações (custos, filamentos, formas de pagamento, backup),
  Usuários e Permissões (RBAC completo + log + recuperação de senha),
  Consignados do módulo novo (criar/listar/detalhar, notificações, polling,
  validando itens por lote e marcando `concluido`).
- Tela pública do cliente por token/QR com baixa de estoque ao confirmar venda.
- PDF do comprovante de consignado com QR Code impresso.
- Banco Hostinger criado (`u132797283_unique`) e `config.php` de produção
  já apontando para ele.

## Funcionalidades em andamento

- Nenhuma implementação em curso no momento. Desenvolvimento parado logo
  após o deploy das correções do Estoque (2026-12-09) e dos commits
  `d383fea`/`ea892c1` na branch `fix/estoque-colunas-consignado`.

## Erros encontrados e soluções aplicadas

| Erro | Causa | Solução |
|---|---|---|
| Site abria mas `api.php` dava 500 "Não consegui conectar ao banco" | Banco da Hostinger ainda não existia | Criado via MCP (`hosting_databases_create`); `config.php` já tinha as credenciais |
| Import de SQL não automatizável | MCP da Hostinger não expõe execução/import de SQL | Importação manual via phpMyAdmin (link do MCP) — **não feito pelo agente** |
| "Muitas tentativas" ao clicar em Usuários e Permissões após login | Rate-limit (`tentativas_login`) + menu sem filtro de permissão | `load` passou a retornar permissões e o menu filtra por nível |
| Coluna Consignado do Estoque sempre 0 | Estoque lia só a tabela legada `vendas` | `consItens` no `load` + soma de entregue/vendido/restante do módulo novo em `estRows` |
| Estoque só atualizava com F5 após consignar | Salvar consignado não recarregava `load` | Trocar `carregarConsignados();render()` por `await carregar()` |
| Lista de busca cortada no modal de consignados | `.mbox` com `overflow:auto` recortava `.sres` absolute | `.mbox { overflow: visible }` |
| Clique no produto da busca não selecionava | Handler usava `e.target.dataset` (filho) | `e.target.closest('[data-cpp]')` |
| QR Code some no PDF / Android não lê bem | Google Chart descontinuado (404) e QR pequeno | `api.qrserver.com` 500×500, `margin=2`, `ecc=H`; exibição 150×150pt |
| Texto sobreposto no PDF | PDF puro sem controle de largura | Espaço duplo rótulo/valor + espaçamento Y maior |
| Upload TUS 401 intermitente | Credenciais expiram rápido | Gerar URL de upload e usar imediatamente |

## Testes realizados e resultados

- **2026-12-09 — Estoque:** deploy verificado com HTTP 200; cache limpo.
  Usuário confirmou que a coluna Consignado passou a aparecer; o refresh
  passou a ser dispensável após salvar consignado. **Resultado: OK.**
- **2026-12-09 — PDF/Q R Code:** PDF gerado no servidor (HTTP 200) com texto
  corrigido e QR embutido. Usuário relatou leitura difícil no Android →
  aplicado tamanho 500×500 + `ecc=H` + exibição maior. **Resultado: aplicado;
  aguardando reteste do usuário com PDF novo** (arquivos antigos baixados
  não mudam).

## Próxima tarefa (exata)

1. **Reteste do usuário:** gerar um PDF **novo** de consignado e escanear o
   QR Code com Android, confirmando leitura e formatação já corrigidas.
2. Se OK, avaliar merge da branch `fix/estoque-colunas-consignado`
   (commits `d383fea`/`ea892c1` já feitos) na `master`.
3. Pendências conhecidas a priorizar (ver `ROADMAP.md`):
   - `consignado_qr.php` ainda usa Google Chart (morto) — migrar p/ `api.qrserver.com` ou remover.
   - `deploy_hostinger/` está defasado (ainda tem `case 'reset'`): sincronizar ou aposentar.

## Ponto exato onde o desenvolvimento foi interrompido

Após o deploy das correções do Estoque (colunas Consignado/Vendido + refresh
automático), em 2026-12-09. Na sequência, foi criado este sistema de
continuidade (`CLAUDE.md`/`CONTINUITY.md`/`ROADMAP.md`) **sem alterações
funcionais**. Próxima ação ao retomar: item "Próxima tarefa" acima.
