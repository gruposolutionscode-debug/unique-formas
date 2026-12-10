# Evolução do Cadastro de Produtos (Cores + Anexos) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Adicionar ao modal de produto as seções "Cores de filamento utilizadas" (até 4, soma vira gramas), "Arquivos de impressão" (.3mf/.stl com upload/download autenticado) e "Imagem de referência" (preview/substituir/remover), conforme a imagem de referência do usuário, sem alterar cálculos de custo existentes.

**Architecture:** Backend PHP monolítico (`api.php`) seguindo os padrões atuais: schema preguiçoso em `ensureSchema()` + DDLs; ação `prod` estendida para persistir cores na mesma transação; nova ação `prod_arq` para upload/download/ver/remover com arquivos físicos em `uploads/` (nomes aleatórios, acesso direto negado por `.htaccess`, servidos somente autenticados). Frontend vanilla (`app.js`/`style.css`): seções novas no modal `openPF()`, estado em `PF.cores`/`PF.anexos`/`PF.img`, uploads pendentes enviados após salvar produto novo.

**Tech Stack:** PHP 8 + PDO/MySQL (MariaDB 10.6 local via Docker), JS vanilla (sem framework/bundler), CSS do tema existente (variáveis `--accent` etc.).

**Spec:** `docs/superpowers/specs/2026-12-09-produto-cores-arquivos-design.md`

## Global Constraints

- Branch de trabalho: `feat/produto-cores-arquivos` (já criada a partir da `master`). **Nunca** push na `master` sem o usuário testar localmente (localhost:8080) e dizer "pode subir" — hook em `.claude/settings.json` bloqueia `git push origin master`.
- Banco: toda migração é **idempotente** (`CREATE TABLE IF NOT EXISTS` / `SHOW COLUMNS` antes de `ALTER`), no padrão de `ensureSchema()` em `api.php`. Espelhar em `database.sql`.
- Nunca commitar `config.php` nem backups `.sql` com dados (`.gitignore`).
- Custo: **não** alterar `calc()` nem a fórmula `gramas × preco_kg/1000`. Se houver cores com gramas > 0, `produtos.gramas = soma das cores` ao salvar; sem cores, vale o campo manual atual.
- Permissões: toda ação nova exige sessão + `requirePerm($db, 'produtos', $op)`; POSTs que modificam dados mantêm CSRF via header `X-Requested-With: fetch` (padrão atual do `api()` no front).
- Uploads: aceitar somente extensões e conteúdo validados **no servidor**; nomes físicos aleatórios (`bin2hex(random_bytes(16))` + extensão); arquivos originais preservados byte a byte; limite efetivo = menor entre 10MB (modelos) / 2MB (imagem) e `upload_max_filesize`/`post_max_size` do `php.ini` (`ini_get`), exibido no front.
- Não armazenar binários em colunas de texto/BLOB no banco.
- Sem refatorações fora do escopo: não tocar em vendas/estoque/consignados, não dividir `api.php`/`app.js`.
- Testes: validação manual/local via Docker (`docker compose up -d`, `http://localhost:8080`) + `node --check app.js` + `php -l` dentro do container (`docker exec unique-web-1 php -l api.php`). Não há suíte automatizada no projeto.

## Review Focus

1. **Arquivo com extensão trocada / conteúdo inválido** (ex.: `.exe` renomeado para `.3mf`) → servidor rejeita por assinatura; produto salvo não é corrompido.
2. **5ª cor** (front desabilita, mas payload forjado via API) → backend rejeita e faz rollback (nada parcial persiste).
3. **Produto antigo sem cores/anexos** aberto e salvo → comportamento e custo idênticos aos atuais; nenhum campo novo obrigatório.
4. **Falha de um anexo após salvar produto novo** → produto permanece salvo, erro reportado por arquivo, demais anexos continuam (sem estado inconsistente visível).
5. **Acesso direto a `uploads/`** (URL pública adivinhada) → 403/404; somente endpoint autenticado serve o arquivo.

---

### Task 1: Schema — tabelas `produto_cores` e `produto_arquivos`

**Files:**
- Modify: `api.php` (`ensureSchema()`, junto às criações de `kpi_vendas_dia`/`formas_pagamento`)
- Modify: `database.sql` (espelho das duas tabelas, após `produtos`)

**Interfaces:**
- Consumes: padrão `SHOW COLUMNS`/`CREATE TABLE IF NOT EXISTS` já usado em `ensureSchema()`; `PRODUTOS_DDL`-equivalente local (`api.php` usa DDLs inline em `ensureSchema`).
- Produces: tabelas `produto_cores(id, produto_id, ordem, cor, nome_cor, gramas, criado_em, atualizado_em)` e `produto_arquivos(id, produto_id, tipo ENUM('modelo','imagem'), nome_original, caminho, mime, tamanho, criado_em)` com FK `ON DELETE CASCADE` para `produtos(id)` e índices por `produto_id`.

- [ ] **Step 1: Adicionar as DDLs em `ensureSchema()`** — logo após a criação de `formas_pagamento`, executar (idempotente) os dois `CREATE TABLE IF NOT EXISTS` com as colunas acima; `produto_cores` com `UNIQUE KEY uq_prod_cor (produto_id, ordem)`; `produto_arquivos` com `KEY idx_pa_produto (produto_id)`.
- [ ] **Step 2: Espelhar em `database.sql`** — mesmos `CREATE TABLE IF NOT EXISTS` logo após a tabela `produtos`.
- [ ] **Step 3: Validar sintaxe** — `docker exec unique-web-1 php -l api.php` → `No syntax errors detected`.
- [ ] **Step 4: Validar migração no Docker local** — subir (`docker compose up -d`), abrir o sistema uma vez (dispara `ensureSchema` no `load`) e conferir via `docker exec unique-db-1 mysql -ucustos -pcustos custos -e "SHOW TABLES LIKE 'produto_%'; DESCRIBE produto_cores; DESCRIBE produto_arquivos;"` → duas tabelas criadas com as colunas esperadas.
- [ ] **Step 5: Commit** — `feat(produto): schema produto_cores e produto_arquivos`

### Task 2: Backend — cores no `case 'prod'` (soma vira gramas)

**Files:**
- Modify: `api.php` — `prodVals()` (manter assinatura; **não** incluir cores ali), `COLS` (inalterado), `case 'prod'` (linhas ~507-544: criar, novo lote e editar)

**Interfaces:**
- Consumes: payload atual do front `api('prod', body)` + novo campo opcional `cores: [{cor:'#RRGGBB', nome_cor:string, gramas:number}]` (máx. 4, ordem = posição no array).
- Produces: ao salvar (criar/editar/novo lote), dentro da **mesma transação**: apaga cores anteriores do lote (`DELETE FROM produto_cores WHERE produto_id=?`, somente quando `cores` vier no payload) e reinsere as novas; se `count(cores) > 4` → rollback + `out(['erro'=>...], 422)`; se houver ≥1 cor com `gramas > 0`, `produtos.gramas` gravado = soma das gramas das cores (substituindo o valor manual no `UPDATE`/`INSERT` via `$v` ajustado antes do execute); resposta mantém `['id'=>..., 'cod'=>...]` (nada muda para o front atual).

- [ ] **Step 1: Escrever o teste manual (red)** — via Docker local: salvar um produto com payload `cores` contendo 5 itens através da API (`curl` autenticado ou DevTools) e observar que, antes da correção, o servidor ignora/`500`— registrar o comportamento atual.
- [ ] **Step 2: Implementar em `case 'prod'`** — após obter `$cores = $in['cores'] ?? null` (validar array; limpar entradas com `cor` fora de `/^#[0-9a-fA-F]{6}$/` → fallback `#f57c00`; `nome_cor=s(...,60)`; `gramas=n(...,100000)`): (a) se `is_array` e `count>4` → `out` 422 **antes** de qualquer escrita; (b) se soma > 0, ajustar o índice de `gramas` em `$v` (posição definida por `prodVals()`: `[data, nome, filamento, qtd, gramas, ...]` — conferir a ordem ao implementar, não assumir índice); (c) nos três fluxos (insert/update/novo lote), dentro da transação existente, `DELETE` + `INSERT` em `produto_cores` com `ordem` = índice+1.
- [ ] **Step 3: Validar sintaxe** — `docker exec unique-web-1 php -l api.php` → OK.
- [ ] **Step 4: Testar no navegador local** — criar produto com 1 cor (conferir `gramas` = valor da cor), produto com 4 cores (soma), payload com 5 cores via DevTools/`fetch` (esperado: erro 422 e produto **não** criado/alterado), produto sem cores (gramas manual inalterado), editar existente preservando cores quando `cores` não é enviado.
- [ ] **Step 5: Commit** — `feat(produto): persistir cores de filamento no salvamento (soma vira gramas)`

### Task 3: Backend — anexos (`prod_arq`: upload, ver/baixar, remover)

**Files:**
- Create: `uploads/.htaccess` (negar acesso direto: `Require all denied`) + `uploads/.gitkeep`
- Modify: `api.php` (novo `case 'prod_arq'` após `delprod`; limpeza de arquivos no `delprod`; helper de validação/servir arquivo junto às funções existentes)

**Interfaces:**
- Consumes: `$_FILES['arq']`, `$_POST['produto_id']`, `$_POST['tipo']` (`modelo`|`imagem`); sessão/permissão já validadas pelo bootstrap do arquivo.
- Produces:
  - `case 'prod_arq'` com `op` em `upload|ver|remover|:; upload` exige `produtos editar` (e produto existente), valida extensão+assinatura+tamanho (modelo ≤ min(10MB, ini); imagem ≤ min(2MB, ini); imagem única por lote — substituir apaga o arquivo anterior), grava em `uploads/<bin2hex(random_bytes(16))>.<ext>` via `move_uploaded_file`, insere registro e responde `{ok:1, arq:{id, nome_original, tamanho, tipo}}`.
  - `ver` exige `produtos ver|editar`, serve o arquivo com `Content-Type` do registro (+ `image/*` inline para imagem; `application/octet-stream` + `Content-Disposition: attachment` para modelo), `X-Content-Type-Options: nosniff`.
  - `remover` exige `produtos editar`: apaga registro e arquivo físico (`@unlink`), responde `{ok:1}`.
  - `delprod` passa a apagar também os arquivos físicos de `produto_arquivos` do lote excluído (dentro da transação lógica atual; unlink após commit quando viável, sem falhar a exclusão se o unlink falhar).

- [ ] **Step 1: Criar `uploads/.htaccess` + `.gitkeep`** com negação total de acesso direto; confirmar que o deploy via Git carrega a pasta.
- [ ] **Step 2: Implementar o helper de validação** — extensão permitida por tipo + assinatura: imagem via `getimagesize()` (rejeitar se falhar) **e** mime em `image/jpeg|png|webp`; modelo `.stl`: aceitar binário (cabeçalho `solid` ou tamanho múltiplo compatível) ou ASCII iniciado por `solid`/terminado por `endsolid`; modelo `.3mf`: ZIP válido (`ZipArchive` abre e contém `3D/3dmodel.model` ou `[Content_Types].xml`) — se `ZipArchive` indisponível no host, fallback: assinatura `PK\x03\x04` nos 4 primeiros bytes. Qualquer falha → `out` 422 sem gravar nada.
- [ ] **Step 3: Implementar `case 'prod_arq'`** e a limpeza no `delprod`.
- [ ] **Step 4: Validar sintaxe** — `docker exec unique-web-1 php -l api.php` → OK.
- [ ] **Step 5: Testar via curl autenticado no Docker local** — upload de `.stl` válido (200 + registro), `.3mf` válido, arquivo inválido renomeado (422, nenhum registro/arquivo), imagem válida, segunda imagem no mesmo lote (substitui), `ver` sem login (401) e com login (200), acesso direto `GET /uploads/<arquivo>` (403), remover (registro e arquivo somem).
- [ ] **Step 6: Commit** — `feat(produto): anexos 3MF/STL e imagem com endpoint autenticado`

### Task 4: Frontend — seções novas no modal (cores + arquivos + imagem) e reorganização

**Files:**
- Modify: `app.js` — `openPF()` (estado `PF.cores`, `PF.anexos`, `PF.img` a partir do produto em edição; HTML das seções; wiring em `setupPFComp()`-equivalente ou função nova `setupPFMidia()`), `savePF()` (incluir `cores` no body; após salvar produto novo, enviar anexos pendentes), `updPF()` (total de cores ao vivo refletido apenas como exibição do total da seção — o campo gramas continua manual até salvar)
- Modify: `style.css` — classes `.pf-sec`, `.pf-cor-card`, `.pf-drop`, `.pf-arq-item` usando variáveis existentes; grade `.pfg` em 2 colunas (já existe) e 1 coluna via media query vigente

**Interfaces:**
- Consumes: `S.prod` estendido da Task 5 (`p.cores[]`, `p.arquivos[]`, `p.imagem`) para edição; endpoints `prod` (Task 2) e `prod_arq` (Task 3).
- Produces:
  - `PF.cores: [{cor, nome_cor, gramas}]` no estado do modal; UI com color picker (`<input type="color">`), nome, gramas (`g`), remover; "+ Adicionar cor" some em 4; total atualizado em `input`/`change`.
  - `PF.anexos: [{id?, nome, tamanho, file?}]` e `PF.img: {id?, nome, file?, previewUrl?}`; dropzones com clique + drag&drop; pré-visualização de imagem via `URL.createObjectURL`; remover/substituir; download dos já salvos via `prod_arq?op=ver&id=` autenticado (mesma sessão).
  - `savePF()`: body ganha `cores: PF.cores`; após `api('prod')` responder com `id`, envia cada anexo/imagem pendente via `FormData` + `XMLHttpRequest` com progresso na barra da seção; falhas individuais são listadas sem fechar o modal de sucesso do produto.

- [ ] **Step 1: Reorganizar o HTML de `openPF()`** na ordem do prompt (principais → tipo/data → filamento/qtd → cores → gramas/tempo/outros/preço → arquivos → imagem → observações → preview de custo → Cancelar/Salvar), preservando `data-pf`/`data-pfcomp` existentes e o comportamento de `lock` (novo lote) e `edit`.
- [ ] **Step 2: Implementar a seção de cores** (cards, remover, adicionar até 4, total ao vivo, sincronizar `PF.cores`).
- [ ] **Step 3: Implementar dropzones de modelo e imagem** (seleção + drag&drop + validação de extensão/tamanho no front + lista com nome/tamanho/status + remover/substituir + preview de imagem).
- [ ] **Step 4: Ligar o salvamento** — `cores` no body do `prod`; upload dos pendentes pós-save com progresso; em edição, upload/remove imediatos via `prod_arq`.
- [ ] **Step 5: Validar sintaxe** — `node --check app.js` → OK.
- [ ] **Step 6: Testar no navegador local (matriz do prompt)** — cadastro com 1/2/3/4 cores e bloqueio da 5ª; soma das cores gravada em gramas; upload `.3mf` e `.stl` com progresso e download; upload de imagem com preview; arquivo inválido rejeitado no front e no back; edição recuperando cores/anexos/imagem; remover/substituir anexos; F5 persiste; produto antigo (sem anexos) edita normalmente.
- [ ] **Step 7: Commit** — `feat(produto): secoes de cores, arquivos 3D e imagem no modal`

### Task 5: Backend/Frontend — leitura (`load`) dos anexos no produto

**Files:**
- Modify: `api.php` — mapeamento de `$prod` no `load` para incluir `cores`, `arquivos` (modelos) e `imagem` por lote
- Modify: `app.js` — apenas se necessário para exibir imagem na listagem de produtos (opcional nesta entrega; mínimo: edição via `openPF` já consome os dados)

**Interfaces:**
- Consumes: tabelas da Task 1.
- Produces: cada item de `prod[]` no `load` ganha `cores: [{cor, nome_cor, gramas}]`, `arquivos: [{id, nome_original, tamanho}]`, `imagem: {id, nome_original} | null` — somente metadados (nunca o binário); consultas agrupadas por `produto_id` (sem N+1 visível: duas queries `IN` ou `GROUP BY`).

- [ ] **Step 1: Estender o `load`** montando os mapas por lote e anexando aos produtos mapeados.
- [ ] **Step 2: Validar sintaxe** — `docker exec unique-web-1 php -l api.php` → OK.
- [ ] **Step 3: Testar persistência** — criar/editar produto com cores/anexos no navegador local, F5, reabrir edição e conferir recuperação completa; conferir no DevTools que o payload do `load` não contém binários.
- [ ] **Step 4: Commit** — `feat(produto): expor cores e anexos no load para edicao`

### Task 6: Fechamento — database.sql, documentação e checklist final

**Files:**
- Modify: `database.sql` (conferir espelho da Task 1)
- Modify: `CONTINUITY.md`, `ROADMAP.md` (após merge/teste, conforme protocolo do projeto)

**Interfaces:**
- Consumes: Tasks 1–5 completas e testadas localmente.
- Produces: entrega validada localmente, **sem publicação** — publicação somente após o usuário testar e dizer "pode subir" (merge na `master` + `push origin master`).

- [ ] **Step 1: Rodar a matriz completa de testes do prompt** (itens 1–12 da spec) no Docker local e anotar resultados.
- [ ] **Step 2: Conferir `database.sql`** consistente com o schema migrado.
- [ ] **Step 3: Atualizar `CONTINUITY.md`/`ROADMAP.md`** com arquivos alterados, migrations e resultados.
- [ ] **Step 4: Parar e aguardar o usuário** — não fazer push da branch nem merge sem o "pode subir" explícito.

---

## Self-review (executado pelo autor)

- **Cobertura da spec:** cores (Task 2+4), total automático (Task 2/4), arquivos 3D com progresso/download/remoção/validação (Task 3+4), imagem com preview (Task 3+4), organização visual/ordem/responsivo (Task 4), banco/migrations/endpoints (Task 1–3, 5), edição completa (Task 4+5), segurança/integridade (Task 3 + Review Focus), testes do prompt (Task 6). Sem requisitos órfãos.
- **Consistência de tipos:** `cores[]` usa sempre `{cor, nome_cor, gramas}` (front `PF.cores`, payload `prod`, tabela `produto_cores`); `tipo` de anexo é sempre `'modelo'|'imagem'`; `prod_arq` usa `op=upload|ver|remover` em todas as tarefas.
- **Proporção:** plano mais detalhado que a spec apenas nos pontos que decidem comportamento (schema, payloads, validação); corpos de função ficam a cargo do executor seguindo os padrões citados.
