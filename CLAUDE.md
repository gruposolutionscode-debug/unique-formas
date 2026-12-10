# Unique Formas — Guia permanente do projeto

> Documento de referência para sessões futuras. Antes de qualquer alteração,
> leia este arquivo **e** `CONTINUITY.md`. Não releia o projeto inteiro a cada
> sessão — consulte só os arquivos da tarefa atual e use o Git + `CONTINUITY.md`
> para saber o que mudou e onde parou.

## 1. O que é o sistema

**Unique Formas | Custos 3D** — sistema de gestão para impressão 3D:
produtos/lotes, clientes, vendas, consignados (com QR Code para o cliente),
estoque, simulador de custos, usuários/níveis/permissões (RBAC) e configurações.

## 2. Stack e arquitetura

- **Backend:** PHP 8 (sem framework), PDO/MySQL. Arquivo único `api.php`
  (router por `case` sobre `?a=<ação>`), respostas JSON via `out()`.
- **Frontend:** SPA vanilla em `index.html` + `app.js` + `style.css`
  (sem bundler/framework). Estado global em `S`, módulo ativo em `tab`,
  constante `TABS` define a ordem dos itens do menu.
- **Banco:** MySQL 5.7+/MariaDB 10.3+, InnoDB, `utf8mb4`.
- **Páginas públicas (sem login, via token):**
  - `consignado_cliente.php` — cliente confirma venda pelo QR Code/token.
  - `consignado_pdf.php` — gera o PDF do comprovante (PHP puro, sem libs).
  - `consignado_qr.php` — proxy de imagem do QR Code.
- **Dev local:** Docker (`docker-compose.yml` → PHP 8.2 + MariaDB 10.6 em
  `http://localhost:8080`; `config.docker.php` é montado sobre `config.php`).

## 3. Estrutura de diretórios

```
index.html             casca da SPA (16 linhas)
app.js                 frontend inteiro (telas, modais, chamadas à API)
style.css              estilos + regras responsivas/mobile
api.php                backend (ações, auth, RBAC, schema)
consignado_cliente.php página pública do cliente (token)
consignado_pdf.php     PDF do comprovante de consignado
consignado_qr.php      imagem do QR Code
config.php             segredos/credenciais — NUNCA commitar (ver .gitignore)
config.php.example     molde de configuração
config.docker.php      config de desenvolvimento (Docker)
database.sql           schema completo do banco
sql/consignados.sql    schema das tabelas de consignado
assets/logo-unique.png logo
docs/superpowers/      specs/planos de funcionalidades
deploy_hostinger/      cópia antiga de deploy — NÃO usar como referência
old_files/             legado (bloqueado no .htaccess)
```

## 4. Banco de dados

Tabelas principais (ver `database.sql` — fonte da verdade do schema):

- **Operação:** `configuracao`, `filamentos`, `produtos`, `clientes`,
  `vendas`, `venda_itens`, `formas_pagamento`, `estoque_ajustes`,
  `exclusoes`, `historico_exclusoes_vendas`, `kpi_vendas_dia`
- **Produtos compostos:** `produto_componentes`, `montagens`, `montagem_itens`
- **RBAC/Auth:** `niveis_acesso`, `usuarios`, `permissoes`,
  `log_atividades`, `tentativas_login`
- **Consignados (módulo novo):** `consignados`, `consignado_itens`,
  `consignado_vendas`, `consignado_notificacoes`

> As tabelas são criadas/atualizadas também por `ensureSchema()`/`CONSIGNADOS_DDL`
> no `api.php` (migração preguiçosa). Não assuma que `database.sql` é a única fonte.

## 5. Módulos (frontend `TABS` / backend `case`)

Ordem atual do menu (`app.js` — `TABS`):

Painel → Clientes → Produtos → Vendas → Consignados → Estoque → Simulador →
Usuários e Permissões → Configurações

Chaves internas: `painel, clientes, produtos, vendas, consignados, estoque,
simulador, usuarios, config`. O mapa de permissões `MOD_MAP` traduz
ex.: `painel→dashboard`, `vendas→pedidos`, `config→configuracoes`.

Ações da API (`api.php`): `load, cfg, fil, fp, prod, delprod, cliente,
cliente_del, venda, ajuste, montar, venda_op, import, usuarios, permissoes,
consignado` (+ gestão de sessão/CSRF).

## 6. Regras de desenvolvimento

1. **Local primeiro:** altere e teste localmente antes de qualquer deploy.
2. **Nova branch por funcionalidade:** nunca implemente feature nova direto
   na `master`. Convenção: `feat/<nome>`, `fix/<nome>`.
3. **LOCAL PRIMEIRO — Hostinger/produção só com autorização explícita
   nesta sessão.** O usuário testa em `localhost:8080` antes de qualquer
   publicação. **`git push origin master` = deploy automático em
   produção** (hPanel configurado). Merge local na `master`, push da
   branch `feat/*` e pedidos como "merge direto" **NÃO** autorizam push
   na `master`: só o "pode subir" explícito após o teste local autoriza
   publicar. **Nunca** usar `hosting_websites_deploy-static-site-archive`
   com zip parcial — ele sobrescreve **todo** o `public_html` e causa 403.
4. **Deploy somente via Git:** repositório
   `gruposolutionscode-debug/unique-formas`, branch `master`, auto-deploy
   no hPanel. Fluxo obrigatório: `feat/<nome>` → desenvolve e commita
   **local** → usuário testa em localhost → (só com "pode subir")
   `push feat` → PR/merge na `master` → `push origin master`.
   **Nunca** committar `config.php`/backups `.sql` (`.gitignore`).
5. **Não sobrescrever funcionalidade existente sem necessidade.** Mudanças
   devem ser mínimas e cirúrgicas; preserve padrões e nomenclatura.
6. **Não considerar concluído sem verificar a implementação** no código.
7. **VALIDAÇÃO OBRIGATÓRIA ANTES DE PUBLICAR:** antes de recomendar
   qualquer publicação, executar `npm test` (suíte smoke Playwright, 5
   testes) contra o **localhost:8080** (nunca contra produção). Todos os
   5 devem **passar** — teste ignorado/não executado/inconclusivo **não**
   conta como aprovado. Se algum falhar: diagnosticar, corrigir e repetir
   até passar; **não** autorizar a publicação. Apresentar o resultado
   real da execução. Com tudo verde, informar exatamente:
   `PODE SUBIR — 5/5 Smoke Tests aprovados no localhost.`
   Com falhas: `NÃO PODE SUBIR — existem testes pendentes ou reprovados.`
   Não alterar/ignorar testes para obter aprovação.
8. **Atualizar `CONTINUITY.md`** ao concluir cada tarefa relevante e antes
   de encerrar a sessão (última atividade, arquivos, testes, próxima tarefa).

## 7. Padrões de código

- **PHP:** PDO com prepared statements; sanitização `s()` (trim + limite,
  sem depender de mbstring) e numérica `n()`; saída JSON com
  `out($data, $status)`; erros via exceção → rollback + 500 genérico.
- **Permissões:** toda ação protegida chama `requirePerm($db, $modulo, $op)`
  (`ver/criar/editar/excluir`). Menu do frontend filtra por `S.permissoes`
  retornado no `load`.
- **Sessão/CSRF:** `session_start()` + token CSRF (`hash_equals`) em
  requisições que modificam dados. Senhas com `password_hash/password_verify`.
- **JS:** estado global `S`, helpers `api()/carregar()/render()`, telas como
  funções que retornam HTML e são montadas no `#app`. Escapar saída com `esc()`.
- **Consignado novo x consignado legado:** o módulo novo usa
  `consignados/consignado_itens`; o legado usa `vendas` com
  `tipo='consignacao'`. Ao mexer em estoque/KPIs, confira os dois caminhos
  para não contar duas vezes (ver `CONTINUITY.md`).

## 8. Regras de segurança (obrigatórias)

- **Nunca** commitar `config.php`, backups `.sql` com dados reais ou segredos
  (já estão no `.gitignore` — não remover essa proteção).
- **Nunca** expor `DB_PASS`/`ADMIN_SENHA`/tokens em código, commit, log ou resposta.
- Manter rate-limit de login (`AUTH_MAX_ATTEMPTS`/`AUTH_LOCKOUT_MINUTES` em
  `config.php`, com defaults no `api.php`) e bloqueio por `tentativas_login`.
- Novas ações devem exigir sessão/permissão, exceto fluxos públicos por token
  (`consignado_cliente.php` e `consignado?op=atualizar_venda_cliente`), que
  validam token + `status='ativo'`.
- `.htaccess` bloqueia acesso direto a `config.php`, `*.sql` e `old_files/` —
  não enfraquecer essas proteções.
- O login do cliente por QR/token **não** concede acesso ao painel admin.

## 9. Protocolo de continuidade (toda sessão)

1. Ler `CLAUDE.md` + `CONTINUITY.md` antes de iniciar qualquer alteração.
2. Usar `git status`/`git log` e `CONTINUITY.md` para ver o estado recente —
   **não** fazer leitura integral do projeto por padrão.
3. Consultar apenas os arquivos necessários à tarefa atual.
4. Em caso de dúvida sobre uma implementação, verificar o código antes de afirmar.
5. Não repetir tarefas já concluídas; registrar o que foi feito em `CONTINUITY.md`.
6. Ao encerrar, deixar `CONTINUITY.md` com o estado real + a próxima tarefa exata.
