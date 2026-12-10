# Continuidade — Unique Formas

> Registro vivo de estado. Atualizar ao concluir cada tarefa relevante e antes
> de encerrar a sessão. Na próxima sessão, começar por aqui + `CLAUDE.md`.

## Última atividade

**2026-12-09** — Implementado o sistema profissional de memória/continuidade
(documentação), **sem alterar funcionalidades**: criados `CLAUDE.md`,
`CONTINUITY.md` e `ROADMAP.md` na raiz a partir de diagnóstico do projeto.

**2026-12-09 (esta sessão)** — Melhoria de responsividade mobile da tela
pública do cliente (`consignado_cliente.php`), branch
`feat/consignado-cliente-mobile-responsive` (commit `16eb991`):

- CSS inline reescrito com variáveis de marca (laranja #f57c00), radius,
  sombras suaves e tipografia sistema
- Desktop: tabela limpa com cabeçalho, boa padronização e espaçamento;
  envolvida em `.table-wrap` com `overflow-x:auto` para nao cortar o input
  de quantidade quando a tela nao comportar todas as colunas
- Mobile (<=760px): cada linha da tabela vira um card com label/valor
  (`data-l`), thead oculto, sem texto cortado
- Inputs de quantidade com `font-size: 16px` (evita zoom no iOS),
  `min-height: 48px`, touch targets >= 44px
- Botão CTA full width, `min-height: 52px`, feedback hover/ativo/desabilitado
- Breakpoints em 760px e 480px
- Merge na `master` (commit `9549848`, --no-ff) e **deploy na Hostinger**
  realizado: job `01a25ad1-70af-7d4f-bdcd-c0b3a0125e5a`, status `succeeded`.
  Enviado somente o zip com os arquivos alterados (`consignado_cliente.php`,
  `consignado_qr.php`), nunca o projeto inteiro (REGRA MASTER).

**2026-12-09 (esta sessão)** — Concluídas as pendências do passo 2 e 3:

- **Merge da branch `fix/estoque-colunas-consignado` na `master`** (commit
  `3a585f5`, merge --no-ff): inclui `ea892c1` (colunas Consignado/Vendido do
  módulo novo + refresh automático ao salvar consignado) e `13cde75`
  (migração do QR Code do Google Chart para `api.qrserver.com`).
- **`consignado_qr.php` migrado do Google Chart (morto/404) para
  `api.qrserver.com`** (`size=500x500`, `margin=2`, `ecc=H`), seguindo o mesmo
  padrão já usado em `consignado_pdf.php`. A URL do cliente é montada a
  partir de `$_SERVER` (scheme/host/base).
- **`deploy_hostinger/` aposentado e removido** (cópia antiga defasada, ainda
  com `case 'reset'` removido da raiz — CLAUDE.md item 3: não usar como
  referência).

Atividade funcional anterior (deployado em 2026-12-09 via MCP da Hostinger):

- Correção das colunas **Consignado/Vendido** do menu Estoque para ler o
  módulo novo (`consignado_itens`) em vez só da tabela legada `vendas`.
- Correção de refresh: ao salvar um consignado, `app.js` passou a chamar
  `await carregar()` (recarrega `load`/`consItens`) em vez de só
  `carregarConsignados();render()`. Resultado: o Estoque atualiza sem F5.

Deploy Hostinger:
- job `01a258fe-bb07-7e2d-b388-17ffdbe81343`, HTTP 200, cache servidor+CDN
  limpo (envio anterior: `api.php` e `app.js`).
- job `01a25ad1-70af-7d4f-bdcd-c0b3a0125e5a`, status `succeeded` (envio
  deste deploy: somente `consignado_cliente.php` e `consignado_qr.php`).
- **Incidente 403 Forbidden:** o deploy de archive estático sobrescreve todo
  o `public_html`; enviar apenas 2 arquivos removeu `index.html`/`app.js`/
  `api.php` etc., derrubando o site.
- job `01a25ad6-0813-7def-ad37-62fcdf2892b4`, status `succeeded`
  (restauração: envio do site completo com `index.html`, `app.js`, `style.css`,
  `api.php`, `config.php` de produção, `consignado_*.php`, `.htaccess`,
  `assets/`). Site voltou ao ar.
- job `01a25b26-b41f-71d2-8bc7-30ce17e46b35`, status `succeeded` (envio
  deste deploy: `api.php` e `app.js` com busca/filtros de consignados,
  filtro de periodo, coluna Criado em dd/mm/aaaa hh:mm). Site no ar.
- job `01a25b3e-b6eb-732b-b248-cf212b41868b`, status `succeeded`
  (restauração completa: envio do site completo com todos os arquivos
  `index.html`, `app.js`, `style.css`, `api.php`, `config.php`,
  `consignado_*.php`, `.htaccess`, `assets/`). Site de volta ao ar após
  incidente 403.

Branch atual de trabalho: `master` (merge de `fix/estoque-colunas-consignado`,
de `feat/consignado-cliente-mobile-responsive` e de
`feat/consignados-filtros-busca` concluídos).

**2026-12-09 (esta sessão) — Nova branch em desenvolvimento:**
- `feat/consignados-filtros-busca` (commit `b44397e`, nao mergada na master,
  aguardando autorizacao para deploy): busca e filtros na tela administrativa
  de Consignados:
  - Barra de pesquisa por nome do cliente, telefone ou numero do consignado
  - Filtro de status: Todos / Ativo / Concluido
  - Filtro de data: de ... ate ...
  - Todos os controles na mesma linha do botao "+ Novo consignado"
  - Backend (api.php): op 'listar' faz LEFT JOIN em clientes para trazer
    o telefone (cl.telefones as tel) e inclui o campo na resposta JSON
  - Frontend (app.js): estado CONS.filtro preservado entre renderizacoes,
    filtros aplicados no lado do cliente

## Arquivos efetivamente modificados (sessões recentes, deployados)

| Arquivo | O que mudou |
|---|---|
| `api.php` | `load` retorna `usuario`, `permissoes` e `consItens`; case `reset` removido |
| `app.js` | Menu filtrado por permissões; ordem do menu; KPI consignados; campo cliente por digitação no consignado; `closest('[data-cpp]')`; modal QR com Abrir/Copiar; formatação de telefone `(dd) 99999-9999`; card "Zerar banco" removido; salvar consignado usa `carregar()` |
| `style.css` | `.mbox` com `overflow: visible` (lista de busca do modal não fica cortada) |
| `consignado_cliente.php` | Tela do cliente responsiva/moderna; "Consignado Finalizado" (número, cliente, valores, última venda); coluna "Qtd vendidas"; limpa "0" ao focar |
| `consignado_pdf.php` | Espaçamento entre rótulo/valor (texto não sobreposto); link em linha própria; QR Code embutido via `api.qrserver.com` (Google Chart foi descontinuado) |
| `consignado_qr.php` | QR Code migrado do Google Chart (morto) para `api.qrserver.com` (500x500, margin=2, ecc=H); URL do cliente montada via `$_SERVER` |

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

1. **Reteste do usuário do QR Code no Android** (pendente — depende do
   usuário com o aparelho em mãos): gerar um PDF **novo** de consignado (já
   com o QR `api.qrserver.com` 500×500 `ecc=H`) e escanear o QR Code,
   confirmando leitura e formatação já corrigidas.
2. **Testar a tela pública do cliente em mobile real** (já deployado na
   Hostinger, uniqueformas.com.br): confirmar que as linhas da tabela
   aparecem como cards, os campos de quantidade são fáceis de tocar e o
   botão "Confirmar venda" funciona.

Pendências conhecidas restantes (ver `ROADMAP.md`):
- Importação do banco na Hostinger: banco criado; import do SQL é manual via
  phpMyAdmin (MCP não expõe SQL) — ⏳ pendente (manual).

## Ponto exato onde o desenvolvimento foi interrompido

Após o merge da branch `feat/produto-cores-arquivos` na `master` (commit
`d4fab66`) e o `push origin master` com deploy automático na Hostinger
(`uniqueformas.com.br` verificado no ar, `uploads/.htaccess` retornando
403), em 2026-12-09. A branch trouxe: cores de filamento por busca no
cadastro (nova cor vazia, foco pula para gramas, custo por cor respeitando
preço/kg do cadastro de cada cor), arquivos 3MF/STL e imagem de referência
com upload autenticado, modal de produto compacto fiel ao layout de
referência (sem rolagem em desktop) e filtro Período exato em Consignados.

**Fluxo obrigatório daqui em diante (hooks ativos, `jq` no PATH):**
branch `feat/<nome>` → desenvolve e commita **local** → usuário testa em
localhost:8080 → **só com "pode subir" explícito** publica (merge + push na
`master`, que dispara o deploy automático). Hook `PreToolUse` bloqueia
fisicamente `git push origin master` sem essa autorização.

Próxima ação ao retomar: aguardar a próxima demanda do usuário, pelo fluxo
acima. Pendência antiga de reteste do QR Code no Android segue aberta (ver
"Próxima tarefa").
