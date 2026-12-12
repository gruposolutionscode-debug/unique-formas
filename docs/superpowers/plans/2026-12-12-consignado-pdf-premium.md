# PDF Premium de Consignado — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Reformular a apresentação do PDF `consignado_pdf.php` para padrão SaaS premium (logo oficial, cliente, 3 indicadores financeiros, tabela grafite/cinza com zebra, QR Code com quiet zone, rodapé paginado, A4), preservando integralmente consultas, cálculos, tokens, link público e o mecanismo já corrigido de geração do QR Code.

**Architecture:** Manter o gerador PHP puro atual (sem biblioteca nova). Toda a reformulação fica na camada de apresentação: extrair helpers de layout (`logoImage`, `wrapName`, `box`, `zipf`, tokens) e reescrever `drawHeader/drawInfo/drawTableHeader/drawItem` + bloco QR/link/rodapé, **sem tocar** em `qrImage()`, no objeto XObject do QR (`DeviceRGB`/`FlateDecode`/`gzcompress`), no cálculo do xref (offset inicial `strlen('%PDF-1.4'."\n")`) nem nas quebras `>>\nstream`/`endstream`. Páginas viram A4 (595×842); paginação passa a preservar itens inteiros, repetir o cabeçalho da tabela e numerar o rodapé.

**Tech Stack:** PHP 8.2 (Docker `unique-web-1`), GD para PNG→Image XObject, cURL para `api.qrserver.com`, PDF 1.4 montado à mão com Helvetica/Type1, Playwright/Chrome DevTools para validação visual local.

**Spec:** brief do usuário “REFORMULAÇÃO VISUAL PREMIUM — PDF DE COMPROVANTE DE CONSIGNADO | UNIQUE FORMAS” (colado na sessão de 2026-12-12).

## Global Constraints

- Não alterar banco de dados, SQL (`SELECT * FROM consignados/consignado_itens`), relacionamentos, IDs, `token`, rotas, endpoints, regras de cálculo (`valor_total`, `valor_vendido`, restante = total − vendido), estoque/vendas, autenticação ou permissões.
- **Preservar integralmente** `qrImage($token)` e o objeto do QR Code: URL pública `consignado_cliente.php?token=…` construída via `$_SERVER`, download `api.qrserver.com` 500×500 `margin=2&ecc=H` (cURL primeiro), GD→truecolor, `gzcompress()`, `/ColorSpace /DeviceRGB`, `/Filter /FlateDecode`, `/Im1`. Nenhum elemento gráfico sobre o QR.
- Também são **intocados**: xref com `$offset = strlen('%PDF-1.4' . "\n")`, ids de objetos (`addObj`), montagem `stream`/`endstream`, e as 4 correções já publicadas (`0832ceb`/`fb86393`/`4f8bbdf`/`f6f274e`).
- Logo oficial de `assets/logo-unique.png`, sem recriar/distorcer o desenho — apenas escala proporcional.
- Identidade: grafite/preto `#1C1917`, branco, laranja `#f57c00`; contraste de texto ≥ 4.5:1 (AA). Pendente em laranja escurecido (ver Task 3) — laranja puro `#f57c00` sobre branco é ~2.9:1 e **reprova** AA para texto comum.
- Branch `feat/consignado-pdf-premium` a partir da `master`; commits **locais**; `push origin master` somente com “pode subir” explícito do usuário nesta sessão (push na master = deploy Hostinger).
- Antes de recomendar publicar: `php -l consignado_pdf.php` sem erro + smoke **5/5** (`npm test` em `local-tests/`) contra `localhost:8080` — nunca contra produção primeiramente.
- Nunca commitar `config.php` nem backups `.sql`; nunca usar `hosting_websites_deploy-static-site-archive`.

## Review Focus

- **Regressão do QR (maior risco):** qualquer toque em `qrImage()`, no XObject ou na quiet zone pode reintroduzir o “bloco preto sólido” ou URL errada — esperar QR escaneável apontando para o `token` correto, com módulo branco/preto no screenshot.
- **Nome longo sem truncar:** produto com nome muito longo (token sem espaços, ex.: SKU colado) não pode vazar sobre “Entregue” nem gerar linha >220pt — esperar quebra por palavra e, em token único gigante, corte forcado por largura.
- **Linha cortada entre páginas:** item de 3 linhas de nome + preço não pode partir entre duas páginas — esperar `ns()` medido pela altura real do item.
- **Cliente/valor com acento ou nome longo:** “MOSTRUÁRIO”, cliente com 60+ caracteres e valor ≥ R$ 1.000,00 não podem colidir com a coluna direita nem estourar a caixa — esperar truncamento só do cliente (não do produto) e números intactos.
- **GD ausente/rede fora ( fallback ):** sem GD ou sem rede, o PDF ainda deve nascer (sem QR, com a mensagem atual) em vez de tela branca/500 — esperar HTTP 200 e texto completo.

---

### Task 1: Branch, baseline funcional e guarda de regressão do QR

**Files:**
- Create: branch `feat/consignado-pdf-premium`
- Create: `local-tests/tools/pdf-baseline.php` (script temporário de auditoria; não commitar — `local-tests/` está no `.gitignore`)
- Modify: nenhum em produção nesta tarefa.

**Interfaces:**
- Consumes: `consignado_pdf.php` atual (`0405c83`), Docker `unique-web-1`/`unique-db-1`, `localhost:8080` com GD OK.
- Produces: PDFs de baseline em `/tmp/pdf-premium-baseline/` para os cenários da Task 7; extrato de texto esperado (cliente, número, valores, produtos, link) para comparação campo a campo na Task 8.

- [ ] **Step 1: Criar a branch**

```bash
cd "C:\Users\DELL\Documents\Projetos\Unique"
git checkout -b feat/consignado-pdf-premium
docker exec unique-web-1 php -r 'echo function_exists("imagecreatefromstring")?"GD:OK\n":"GD:MISSING\n";'
```

Expected: branch ativa; `GD:OK`.

- [ ] **Step 2: Escrever o script de auditoria (baseline + regressão)**

Criar `local-tests/tools/pdf-baseline.php` com uma função `auditar($id, $dir)` que, via cURL para `http://localhost:8080/consignado_pdf.php?id=<id>`, valida e salva: status HTTP, `Content-Type`, tamanho, header `%PDF-`, presença de `/Type /XObject /Subtype /Image`, `/DeviceRGB`, `/FlateDecode`, `/Im1`, `/MediaBox`, e todos os literais esperados (`UNIQUE FORMAS`, `COMPROVANTE DE CONSIGNADO`, número `CONS-xxxx`, `Cliente`, `TOTAL VENDIDO`, `QR Code do cliente`, `http://localhost:8080/consignado_cliente.php?token=` e o token do banco). Para o QR: extrair o stream do objeto `/Im1`, descompactar (`gzinflate`/zlib), contar pixels brancos/pretos e gravar a imagem decodificada em PNG para inspeção; pixéis brancos devem estar entre 30%–70% (bloco preto sólido = ~0% branco, falha).

- [ ] **Step 3: Rodar a auditoria e confirmar o comportamento atual**

```bash
docker exec unique-web-1 php /var/www/html/local-tests/tools/pdf-baseline.php 70 74 71
```

Expected: PASS nos 3 cenários vivendo no banco local — **parcial** `id=70` (CONS-0001, ativo, vários itens), **concluído** `id=74`, **zerado** `id=71` (vendido 0). Salvar cada PDF também em `/tmp/pdf-premium-baseline/antes-<id>.pdf` e o extrato de texto em `antes-<id>.txt`. Se qualquer checagem de QR falhar aqui, **parar**: o problema é pré-existente e não pode ser mascarado pelo redesenho.

- [ ] **Step 4: Commit (só a branch vazia + este plano)**

```bash
git add docs/superpowers/plans/2026-12-12-consignado-pdf-premium.md
git commit -m "docs(consignado-pdf): plano da reformulacao visual premium (preservando QR Code)"
```

---

### Task 2: Infraestrutura de layout — novos helpers e tokens (sem mudar a saída ainda)

**Files:**
- Modify: `consignado_pdf.php` — helpers em torno de `pdfStr`/`numWidth`/`Re`/`Line` (linhas 48–110).

**Interfaces:**
- Consumes: `toLatin1`, `numWidth`, `escPdf` existentes.
- Produces (assinaturas exatas para as Tasks 3–6):
  - `function textWidth($s, $size, $bold = false)` — largura real via `numWidth` (bold ×1.06 apenas para estimativa de truncamento; os `T`/`Tr` atuais são mantidos).
  - `function wrapText($s, $size, $maxW)` → `array` de linhas (greedy por palavras; token único maior que `$maxW` é fatiado por caracteres; linha vazia de entrada vira `['']`).
  - `function box($x, $y, $w, $h, $r, $g, $b)` → string `re f` **sem** reutilizar `Re()` (hoje `Re` tem bug histórico já corrigido; não confiar nele para caixas novas).
  - `function hline($x1, $x2, $y, $gray, $lw)` → linha fina (pode delegar a `Line()`).
  - `function logoImage()` → `['w'=>…, 'h'=>…, 'data'=>gzcompress(…)]` no **mesmo formato** de `qrImage()` (leitura via GD de `assets/logo-unique.png`, conversão truecolor, `gzcompress`), ou `''` se o arquivo/GD faltar (fallback: cabeçalho só com texto).
  - Constantes de layout: `$PAGE_W = 595; $PAGE_H = 842; $ML = 42; $MR = 553;` e tokens RGB: grafite `[0.11,0.10,0.09]` ≈ `#1C1917`, cinza texto `[0.28,0.27,0.26]` ≈ `#47403C`, fundo zebra `[0.95,0.94,0.93]`, header tabela grafite `[0.16,0.15,0.14]`, laranja marca `[0.96,0.486,0]` (#f57c00), laranja-texto AA `[0.72,0.35,0.0]` (≈ `#B85900`, ≥4.5:1 sobre branco).

- [ ] **Step 1: Escrever teste que falha (helpers ausentes)**

Criar `local-tests/tools/pdf-premium-check.php` (temporário) com asserções: `wrapText('CHAVEIRO DE NOME COM LETRA EM DESTAQUE PARA TESTE', 9, 200)` retorna ≥2 linhas e cada linha `textWidth ≤ 200`; `wrapText('AAAA…(80 As)', 9, 100)` não estoura 100; `box(…)` contém `re f`; `logoImage()` retorna array com `w>0` ou `''`. Rodar **antes** da implementação: deve falhar com “Call to undefined function”.

- [ ] **Step 2: Rodar para confirmar a falha**

```bash
docker exec unique-web-1 php -l consignado_pdf.php
docker exec unique-web-1 php /var/www/html/local-tests/tools/pdf-premium-check.php
```

Expected: sintaxe OK; check falha (funções inexistentes).

- [ ] **Step 3: Implementar os helpers**

Adicionar `textWidth`, `wrapText`, `box`, `hline`, `logoImage` e as constantes/tokens acima **sem alterar** `qrImage()`, `T`, `Tr`, `pdfStr`, `numWidth`, `Re`, `Line` nem a montagem de objetos. `logoImage()` lê `__DIR__ . '/assets/logo-unique.png'` com `imagecreatefromstring` + `imagecreatetruecolor` + loop `imagecolorat` → `gzcompress($rgb, 6)` (idêntico ao padrão do QR).

- [ ] **Step 4: Rodar os testes**

Expected: `php -l` sem erro; check PASS (wrap respeita largura; logo decodifica ou cai no fallback `''` documentado).

- [ ] **Step 5: Commit**

```bash
git add consignado_pdf.php
git commit -m "feat(consignado-pdf): helpers de layout premium (wrap, caixa, logo) sem alterar o QR Code"
```

---

### Task 3: Cabeçalho premium + bloco do cliente + indicadores financeiros

**Files:**
- Modify: `consignado_pdf.php` — `drawHeader()` (linha 224), `drawInfo()` (linha 233) e a chamada na página 1 (linha ~319).

**Interfaces:**
- Consumes: `logoImage()`, `box()`, `hline()`, `T()`, `Tr()`, `textWidth()` da Task 2; variáveis `$c['numero']`, `$c['cliente_nome']`, `$c['data_criacao']`, `$c['status']`, `$c['valor_total']`, `$c['valor_vendido']` e `$restante` já calculados.
- Produces: `drawHeader($numero, $y)` com logo (se houver) à esquerda ~110pt de largura proporcional, “GESTÃO DE CONSIGNADOS” pequena, título “COMPROVANTE DE CONSIGNADO” e “Nº <numero>” em destaque; bloco cliente em caixa clara; faixa de 3 indicadores (Total | Vendido | Pendente em laranja-texto AA) e status como texto (nunca só cor). Paginação A4: `$y` inicial passa a `842-56`.

- [ ] **Step 1: Escrever o teste que falha**

Em `pdf-premium-check.php`, adicionar asserções sobre a **saída gerada** (via `auditar()` da Task 1 com novos literais): PDF contém `GESTÃO DE CONSIGNADOS` (em Latin-1: `GEST` + `Ã`/`O` conforme `toLatin1`), os três rótulos `Valor total`, `Valor vendido` e `Valor restante (pendente)` **e** os valores formatados `R$ 390,00` / `R$ 270,00` / `R$ 120,00` do cenário `id=70`, e um segundo objeto de imagem (logo) quando `assets/logo-unique.png` existe. Rodar antes: falha (literais ausentes hoje).

- [ ] **Step 2: Rodar e confirmar a falha**

```bash
docker exec unique-web-1 php /var/www/html/local-tests/tools/pdf-premium-check.php
```

Expected: FAIL nos literais novos.

- [ ] **Step 3: Implementar cabeçalho + cliente + indicadores**

Reescrever `drawHeader`/`drawInfo`: caixa grafite-clara no topo com logo (escala proporcional, sem distorcer; se `logoImage()===''` mantém só o texto), título e número; abaixo, bloco do cliente (`Cliente:` + nome, truncado com `…` somente se exceder a largura útil — cliente **pode** truncar, produto **não**) e, à direita, `Data:` + status em texto. Em seguida, três caixas lado a lado (Total, Vendido, Pendente) com valores `number_format(...,2,',','.')` **existentes**; pendente usa o token laranja-texto AA. Não tocar em `qrImage`, link ou cálculos.

- [ ] **Step 4: Rodar os testes**

```bash
docker exec unique-web-1 php -l consignado_pdf.php
docker exec unique-web-1 php /var/www/html/local-tests/tools/pdf-premium-check.php
```

Expected: PASS nos literais/valores da Task 3; regressão do QR da Task 1 continua PASS (mesma contagem de brancos, `/DeviceRGB`, `/FlateDecode`).

- [ ] **Step 5: Commit**

```bash
git add consignado_pdf.php
git commit -m "feat(consignado-pdf): cabecalho premium, cliente e indicadores financeiros"
```

---

### Task 4: Tabela premium — cabeçalho grafite, zebra, quebra de nome (sem truncar) e total destacado

**Files:**
- Modify: `consignado_pdf.php` — colunas (linhas 269–274), `drawTableHeader()` (276), `drawItem()` (290) e o loop de itens (332–337).

**Interfaces:**
- Consumes: `wrapText()`, `textWidth()`, `box()`, tokens da Task 2/3; colunas finais em A4: `Produto` esquerda, `Entregue/Vendido/Restante` direita, `Preço unit.` direita, `Subtotal` direita.
- Produces: `drawItem()` que (a) quebra o nome com `wrapText($nome, 9, $larguraProduto)` e desenha **todas** as linhas, (b) desenha quantidades/valores apenas na **primeira** linha do item, (c) retorna a nova `$y` descontando `linhas*12 + detalhe 12 + respiro 8`, (d) mantém a linha “Preço unit.: R$ …” pequena abaixo do nome. Cabeçalho em grafite com texto branco; zebra em linhas alternadas pares; total vendido em caixa laranja-clara com valor em grafite/negrito.

- [ ] **Step 1: Escrever o teste que falha**

Asserções novas no check: nome longo de teste (“CHAVEIRO DE NOME COM LETRA EM DESTAQUE PARA TESTE DE QUEBRA”, ≥2 linhas em 220pt) aparece **integralmente** no stream (sem `...` no produto), nenhum `T` de produto ultrapassa `colEntregue`; e a tabela do cenário `id=70` contém os 4 nomes completos do baseline. Rodar antes: falha (hoje trunca com `...`).

- [ ] **Step 2: Rodar e confirmar a falha**

Expected: FAIL — produto truncado presente no stream atual.

- [ ] **Step 3: Implementar a tabela**

Atualizar as constantes de coluna para A4 (`$MR=553`), cabeçalho grafite + zebra via `box()`, e `drawItem()` com quebra real por `wrapText`. Remover o truncamento com `...` do produto e a duplicidade preço (manter **uma** coluna Preço unit. + detalhe pequeno). Ajustar o loop para `ns($alturaItem)` calculado por item (Task 5 consome esse valor).

- [ ] **Step 4: Rodar os testes**

Expected: PASS — nome longo completo no stream, nenhum `...` em produto, quantidades/valores da Task 1 idênticos ao baseline, QR continua PASS.

- [ ] **Step 5: Commit**

```bash
git add consignado_pdf.php
git commit -m "feat(consignado-pdf): tabela premium com quebra de nome, zebra e total destacado"
```

---

### Task 5: Área do QR Code premium + link (mecanismo intacto) e rodapé/paginação A4

**Files:**
- Modify: `consignado_pdf.php` — bloco do QR (linhas 345–356), link do cliente (358–373), rodapé (375–379), `ns()`/loop quando quebra (208–213, 332–337) e a montagem de páginas/objetos (384–415) **apenas** no que diz respeito a `/MediaBox`, recursos `/Im2` (logo) e rodapé por página.

**Interfaces:**
- Consumes: `$qr = qrImage($c['token'])` **inalterado**, `$link` montado como hoje, `logoImage()` da Task 2.
- Produces: seção “ACOMPANHE SEU CONSIGNADO” + texto explicativo + QR a **120pt** com borda branca/quiet zone de 12pt (fundo branco desenhado **atrás**, nunca sobre os módulos), link do cliente logo abaixo inalterado; `/MediaBox [0 0 595 842]`; logo registrada como `/Im2` **somente** nas páginas que a desenham; cabeçalho da tabela repetido após cada `np()`; rodapé fixo por página com número `Página X de Y` quando `count($pages) > 1` (exige montar as páginas primeiro e só então carimbar o rodapé — reestruturar a finalização, sem tocar no QR/xref).

- [ ] **Step 1: Escrever o teste que falha**

Asserções: PDF contém `ACOMPANHE SEU CONSIGNADO`, o texto explicativo, `/MediaBox [0 0 595 842]`, e o link completo `.../consignado_cliente.php?token=<token do banco>`; `/Im1` continua único/inalterado e o PNG decodificado do stream bate com o baseline da Task 1 (mesma URL, mesma contagem de brancos ±2%). Rodar antes: falha (literais/MediaBox novos ausentes).

- [ ] **Step 2: Rodar e confirmar a falha**

Expected: FAIL nos literais A4/QR-premium.

- [ ] **Step 3: Implementar QR premium + rodapé paginado**

Desenhar o título e o texto, o fundo branco de quiet zone (12pt) e então o `/Im1 Do` a 120pt na mesma posição relativa; manter o fallback “(QR code indisponível…)”. Trocar a quebra ingênua por: antes de cada item, `ns(alturaDoItem)`; ao quebrar, redesenhar `drawTableHeader`. Montar `$pages` primeiro; depois, para cada página, anexar o rodapé com posição fixa e, se houver mais de uma, `Página i de N`. Registrar `/Im2` (logo) só onde desenhada. **Não** alterar `qrImage()`, o dict do XObject do QR nem o cálculo do xref.

- [ ] **Step 4: Rodar os testes**

Expected: PASS — literais novos presentes, `/MediaBox` A4, link idêntico ao baseline, QR decodificado idêntico (regressão), `php -l` limpo.

- [ ] **Step 5: Commit**

```bash
git add consignado_pdf.php
git commit -m "feat(consignado-pdf): area do QR premium, A4 e rodape paginado"
```

---

### Task 6: Validação visual e estrutural completa (sem publicar)

**Files:**
- Create: `local-tests/tools/pdf-premium-check.php` (estender), `local-tests/tools/pdf-scenarios.php` (temporários; não commitar)
- Modify: nenhum em produção salvo correção localizada aprovada pelo revisor.

**Interfaces:**
- Consumes: baseline da Task 1, PDFs novos das Tasks 3–5.
- Produces: relatório de validação anexado ao PR/commit de entrega (valores conferidos cenário a cenário, screenshot do navegador, QR decodificado e escaneado).

- [ ] **Step 1: Gerar os 3 cenários e conferir valores/quantidades**

Pelo navegador em `localhost:8080` (login `admin`/`password` → Consignados → PDF) e por cURL: gerar `id=70` (parcial), `id=74` (concluído/tudo vendido) e `id=71` (vendido zero). Conferir no stream/screenshot: cliente, número, data, status, Total/Vendido/Pendente, e por item Entregue/Vendido/Restante/Preço/Subtotal — batendo com `SELECT` no MariaDB local. Extrair texto (strings do stream decodificado) e confirmar que todo campo do baseline existe no novo PDF (nenhum campo perdido).

- [ ] **Step 2: Conferir o QR de verdade**

Decodificar o PNG do stream `/Im1` do PDF **novo**, salvar como imagem e escanear (leitor local) — o conteúdo deve ser exatamente a URL do baseline daquele `id`. Abrir essa URL sem sessão e confirmar que cai no consignado certo. Se o scanner falhar por resolução, manter 120pt + quiet zone e repetir; **não** reduzir o QR nem adicionar arte sobre ele.

- [ ] **Step 3: Conferir impressão/paginação**

Criar cenário temporário com item de nome longo (UPDATE só no banco **local** de testes, revertido em seguida) e um consignado com itens suficientes para ≥2 páginas (inserir itens temporários locais, removidos depois): confirmar cabeçalho da tabela repetido, nenhuma linha cortada, QR inteiro numa página só, rodapé com `Página X de Y`. Screenshot no Chrome (DevTools/Playwright) de cada cenário. Conferir também o fallback: rodar com GD desligado no container (`docker exec … php -d extension=…` não se aplica — simular renomeando temporariamente a função via `auto_prepend` não é necessário; basta validar o ramo `qrImage()===''` já existente por leitura de código + um run com rede externa bloqueada se disponível) — PDF deve nascer sem QR e sem 500.

- [ ] **Step 4: Gate de qualidade**

```bash
docker exec unique-web-1 php -l consignado_pdf.php
docker exec unique-web-1 php /var/www/html/local-tests/tools/pdf-premium-check.php
cd local-tests && npm test
```

Expected: `php -l` limpo; check PASS; smoke **5/5**. Qualquer falha: corrigir e repetir a partir do Step 1 (não publicar com falha).

- [ ] **Step 5: Commit da validação (se houve ajuste)**

```bash
git add consignado_pdf.php CONTINUITY.md
git commit -m "test(consignado-pdf): validacao premium (valores, QR escaneavel, paginacao A4)"
```

---

### Task 7: Documentação do ponto de restauração e entrega (sem push sem autorização)

**Files:**
- Modify: `CONTINUITY.md` (seção “Ponto exato…” + “Próxima tarefa”), memória `pdf-consignado-qr-ponto-restauracao.md`.

**Interfaces:**
- Consumes: resultado da Task 6.
- Produces: registro do novo ponto de restauração (commit da Task 6) e instruções de retorno ao `0832ceb` se a Hostinger falhar.

- [ ] **Step 1: Atualizar CONTINUITY.md e a memória**

Registrar arquivos alterados (só `consignado_pdf.php` + este plano), recursos visuais, testes executados com resultado real, confirmação de preservação do QR/banco, e o comando de restauração: `git show <commit-da-Task6>:consignado_pdf.php` ou retorno ao merge `0832ceb` publicado.

- [ ] **Step 2: Apresentar a entrega ao usuário e parar**

Mensagem final da implementação (Fase 5 do spec): arquivos, o que mudou visualmente, testes com resultado, e a frase-gate. **Não** executar `push origin master` sem o usuário digitar “pode subir” nesta sessão; com a autorização, publicar removendo temporariamente o hook de bloqueio de `.claude/settings.json`, push, restaurar o hook e validar o JSON com `jq`.

- [ ] **Step 3: Commit de documentação**

```bash
git add CONTINUITY.md
git commit -m "chore(continuity): registra reformulacao premium do PDF e ponto de restauracao"
```

---

## Self-Review

- **Cobertura do spec:** identidade (§1→Tasks 2–3, tokens grafite/branco/laranja, logo existente sem distorção); estrutura — cabeçalho/cliente/resumo/tabela/QR/rodapé (§2→Tasks 3–5); acessibilidade AA/texto selecionável/hierarquia (§3→tokens AA na Task 2, texto vetorial mantido, instrução no QR); A4/paginação/cabeçalho repetido (§4→Task 5); preservação (§5→Global Constraints + regressão da Task 1/5); testes obrigatórios 1–11 (§6→Task 6, incluindo escanear o QR real e comparação campo a campo com o baseline); fluxo em fases (§7→Tasks 1→7). Fontes incorporadas/Tagged PDF: avaliados e **descartados com justificativa** (nova dependência violaria a preservação; Helvetica/Type1 é portátil, selecionável e sem download) — registrado como decisão na Task 2.
- **Ambiguidade:** assinaturas de `wrapText/box/textWidth/logoImage` e constantes de coluna/A4 estão fixadas nas Interfaces; nenhum passo depende de “escolha livre” de layout além dos tokens dados.
- **Consistência:** `qrImage()` nunca é reescrito nas tarefas — só consumido; `/Im1` (QR) e `/Im2` (logo) não se misturam; `$restante` continua derivado de `valor_total − valor_vendido` em todo o plano.
