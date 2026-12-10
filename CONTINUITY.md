# Continuidade — Unique Formas

> Registro vivo de estado. Atualizar ao concluir cada tarefa relevante e antes
> de encerrar a sessão. Na próxima sessão, começar por aqui + `CLAUDE.md`.

## Última atividade

**2026-12-09** — Implementado o sistema profissional de memória/continuidade
(documentação), **sem alterar funcionalidades**: criados `CLAUDE.md`,
`CONTINUITY.md` e `ROADMAP.md` na raiz a partir de diagnóstico do projeto.

**2026-12-09 (esta sessão)** — Melhoria de responsividade mobile da tela
pública do cliente (`consignado_cliente.php`), branch
`feat/consignado-cliente-mobile-responsive` (commit `16eb991`), merge na
`master` e deploy na Hostinger (job `01a25ad1-70af-7d4f-bdcd-c0b3a0125e5a`,
status `sucedido`). Enviado somente o zip com os arquivos alterados.

**Sessão atual (2026-12-10)** — Branch `feat/consignados-tempo-real-teste` criada
a partir da `master`. Implementado e validado o teste de ponta a ponta do
consignado em tempo real (`local-tests/tests/tempo-real-consignado.spec.ts`):
venda pelo link do cliente (`consignado_cliente.php?token=...`) é detectada
pelo painel administrativo via polling de ~5s, com banner de notificação e
atualização do contador/lista sem F5. Não houve alteração em `api.php`, banco
ou página do cliente — apenas o teste de validação foi adicionado (na
`local-tests/`, que esta no `.gitignore`).

## Branch atual de trabalho

`feat/produto-filamento-cores-exclusivo` (a partir da `master`, nao mergeada).
Últimos commits na branch:
| Commit | O que faz |
|--------|-----------|
| `4a32edd` | feat(produto): filamento e cores mutuamente exclusivos |
| `445f138` | fix(produto): botao Fechar fixo no rodape + ESC fecha modais |
| `842659f` | fix(produto): botao Fechar fixo no cabeçalho da ficha técnica |
| `eefa73b` | fix(produto): remove X de fechar da ficha tecnica, mantém botao Fechar |
| `2dd8633` | chore(continuity): registra estado da ficha técnica sem X de fechar |

No cadastro de produto — alterações pendentes de publicacao:
- Campo Filamento inicia VAZIO no modo novo (nao preenchido com o primeiro filamento cadastrado)
- Campo Filamento exibe placeholder "Selecione o filamento... (IMPRESSÃO COR ÚNICA)"
- Botao '+ Adicionar cor' nasce DESTRAVADO no modo novo; trava so se selecionar um filamento
- Se adicionar uma cor, o campo Filamento fica desabilitado (busca bloqueada)
- Se o usuario apagar o campo Filamento (incluindo backspace), o botao '+ Adicionar cor' reativa automaticamente (oninput limpa PF.d.f, atualiza o input e chama atualizaEstadoExclusivo(), que le o valor direto do input)
- Exclusão mútua entre filamento e cores via funcao atualizaEstadoExclusivo()
- Modal de ficha técnica: abre sobreposto e centralizado no topo, clique no nome do produto na lista abre a ficha, botao "Fechar" fixo no rodapé, tecla ESC fecha qualquer modal

Testes validados localmente: 7/7 (5 smoke + 2 ficha tecnica).
Aguardando "pode subir" do usuario para merge na master e push.

Últimos commits no topo da `master`:


| Commit | O que faz |
|--------|-----------|
| `b3a0db4` | merge(fix): consignar baixa Disponivel, devolver restaura, venda sem dupla baixa |
| `d69910e` | fix(consignado): venda pelo link não baixa o estoque uma segunda vez |
| `87f82f8` | fix(estoque): consignar baixa Disponível; devolver restaura sem inflar |
| `760cc3f` | merge(refactor): Etapa 4 — `prodVals` nomeado, handlers fatiados, core único e refresh de estoque |
| `dccfe63` | fix(estoque): reflete venda pelo link do cliente sem F5 |
| `0d1e0cc` | refactor(consignado): venda do cliente com implementação unica (core) |
| `a1acd24` | refactor(api): fatia 1 — handlers fp/cliente/cliente_del/ajuste em funções |
| `18b3906` | refactor(prod): `prodVals` associativo aposenta índices mágicos |
| `33bfc90` | merge(refactor): Etapa 3 — helpers únicos (`estoqueAjuste`, `buscaSugerida`) |
| `0f1430b` | refactor(busca): helper único `buscaSugerida` para sugestões `.sres` |

Árvore de trabalho: apenas `.claude/settings.json` modificado (não commitado).
Arquivos não rastreados que **não devem ser commitados**:
`.hostinger/`, `auditoria-funcional-final.html`, `backup_*.sql`,
`config.php.bak_local`, `deploy_unique_formas.zip`,
`docs/superpowers/specs/2026-12-08-consignado-tempo-real-design.md`,
`import_banco_hostinger.sql`.

## Arquivos efetivamente modificados (sessões recentes, deployados)

| Arquivo | O que mudou |
|---------|-------------|
| `api.php` | `load` retorna `usuario`, `permissoes` e `consItens`; case `reset` removido; endpoint `consignado op=notificacoes` (autenticado + permissão) |
| `app.js` | Menu filtrado por permissões; ordem do menu; KPI consignados; campo cliente por digitação no consignado; `closest('[data-cpp]')`; modal QR com Abrir/Copiar; formatação de telefone `(dd) 99999-9999`; card "Zerar banco" removido; salvar consignado usa `carregar()`; **polling de consignados (~5s), alerta sonoro, banner de baixa, refresh sem F5** |
| `style.css` | `.mbox` com `overflow: visible` (lista de busca do modal não fica cortada) |
| `consignado_cliente.php` | Tela do cliente responsiva/moderna; "Consignado Finalizado"; coluna "Qtd vendidas"; limpa "0" ao focar |
| `consignado_pdf.php` | Espaçamento entre rótulo/valor; link em linha própria; QR Code via `api.qrserver.com` |
| `consignado_qr.php` | QR Code migrado do Google Chart para `api.qrserver.com` (500×500, margin=2, ecc=H); URL via `$_SERVER` |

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

- Nenhuma implementação em curso. Consignado em tempo real já está no `master`.

## Erros encontrados e soluções aplicadas

| Erro | Causa | Solução |
|------|-------|---------|
| Site abria mas `api.php` dava 500 "Não consegui conectar ao banco" | Banco da Hostinger ainda não existia | Criado via MCP; `config.php` já tinha as credenciais |
| Import de SQL não automatizável | MCP da Hostinger não expõe execução/import de SQL | Importação manual via phpMyAdmin — **não feito pelo agente** |
| "Muitas tentativas" ao clicar em Usuários e Permissões após login | Rate-limit + menu sem filtro de permissão | `load` passou a retornar permissões e o menu filtra por nível |
| Coluna Consignado do Estoque sempre 0 | Estoque lia só a tabela legada `vendas` | `consItens` no `load` + soma do módulo novo em `estRows` |
| Estoque só atualizava com F5 após consignar | Salvar consignado não recarregava `load` | Trocar `carregarConsignados();render()` por `await carregar()` |
| Lista de busca cortada no modal de consignados | `.mbox` com `overflow:auto` recortava `.sres` absolute | `.mbox { overflow: visible }` |
| Clique no produto da busca não selecionava | Handler usava `e.target.dataset` (filho) | `e.target.closest('[data-cpp]')` |
| QR Code some no PDF / Android não lê bem | Google Chart descontinuado (404) e QR pequeno | `api.qrserver.com` 500×500, `margin=2`, `ecc=H`; exibição 150×150pt |
| Texto sobreposto no PDF | PDF puro sem controle de largura | Espaço duplo rótulo/valor + espaçamento Y maior |
| Upload TUS 401 intermitente | Credenciais expiram rápido | Gerar URL de upload e usar imediatamente |

## Testes realizados e resultados

- **2026-12-09 — Estoque:** deploy verificado com HTTP 200; cache limpo.
  Usuário confirmou coluna Consignado e refresh sem F5. **Resultado: OK.**
- **2026-12-09 — PDF/QR Code:** PDF gerado com QR `api.qrserver.com` 500×500 +
  `ecc=H`. Usuário relatou leitura difícil no Android → tamanho maior aplicado.
  **Resultado: aplicado; aguardando reteste do usuário com PDF novo.**
- **Consignado em tempo real (polling):** validado com teste de ponta a ponta
  (`local-tests/tests/tempo-real-consignado.spec.ts`, branch
  `feat/consignados-tempo-real-teste`): venda pelo link do cliente detectada
  pelo painel via polling ~5s, banner/notificação e atualização de lista sem
  F5. Teste passou.

## Próxima tarefa (exata)

1. **Reteste do usuário do QR Code no Android** (pendente — depende do usuário
   com o aparelho em mãos): gerar um PDF **novo** de consignado (já com o QR
   `api.qrserver.com` 500×500 `ecc=H`) e escanear o QR Code, confirmando leitura
   e formatação já corrigidas.
2. **Testar a tela pública do cliente em mobile real** (já deployado na
   Hostinger, uniqueformas.com.br): confirmar que as linhas da tabela aparecem
   como cards, os campos de quantidade são fáceis de tocar e o botão
   "Confirmar venda" funciona.

## Pendências conhecidas restantes (ver `ROADMAP.md`)

- Importação do banco na Hostinger: banco criado; import do SQL é manual via
  phpMyAdmin (MCP não expõe SQL) — ⏳ pendente (manual).
- A suíte de smoke está em `local-tests/package.json` (não versionado, por
  `.gitignore`) e roda com `npm test` contra `localhost:8080`. Já executada:
  **23/23 passou (5/5 smoke)**. Não há mais bloqueio para validação antes de
  recomendar publicação.

## Ponto exato onde o desenvolvimento foi interrompido

Após o commit `b3a0db4` na `master` (merge de fix de estoque de consignados),
em 2026-12-09. Não há branch aberta. O spec de consignado em tempo real já está
implementado no código.

**Fluxo obrigatório daqui em diante:**
branch `feat/<nome>` a partir da `master` → desenvolve e commita **local** →
usuário testa em `localhost:8080` → **só com "pode subir" explícito** publica
(merge + push na `master`, que dispara o deploy automático na Hostinger).
**Nunca** dar `push origin master` sem o usuário dizer pode subir nesta sessão.
**Nunca** usar `hosting_websites_deploy-static-site-archive`.
**Nunca** commitar `config.php` ou backups `.sql`.

## 🚨 TRAVA CRÍTICA: Nunca interpretar por conta própria que pode subir

Qualquer solicitação do usuário (correção, melhoria, nova funcionalidade, ajuste,
pergunta) **NÃO** é autorização para publicar. O único gatilho válido é o usuário
digitar explicitamente **"pode subir"** nesta sessão.

- Se houver qualquer dúvida: NÃO publicar. Pergunte ao usuário.
- O custo de perguntar é zero; o custo de publicar sem autorização é alto (deploy
  automático na Hostinger sem teste em localhost).
- Esta trava tem prioridade sobre qualquer outra instrução ou contexto.

**Histórico de violação:** em 2026-12-10, o Claude interpretou uma solicitação de
correção de ficha técnica como autorização para publicar e fez `push origin master`
sem o usuário dizer "pode subir". Erro grave. Não repetir.
