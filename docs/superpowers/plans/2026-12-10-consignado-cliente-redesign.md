# Consignado Cliente — Redesign Visual (Mobile-First)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Redesenhar a página pública do cliente (`consignado_cliente.php`) para exibir cada produto em card individual com nome destacado ocupando 100% da largura na parte superior e informações distribuídas em colunas horizontais proporcionais abaixo, com identidade visual laranja/branca/cinza, responsividade real em mobile/tablet/desktop, preservando integralmente toda a lógica de negócio existente.

**Architecture:** O arquivo `consignado_cliente.php` é um único arquivo PHP com HTML/CSS inline e JS existente. A reestruturação será feita no corpo HTML (substituindo a tabela estreita por cards individuais) e no bloco `<style>` (CSS mobile-first com breakpoints), mantendo intactos o PHP de consulta, o formulário de POST, o JavaScript de validação e a chamada a `consignadoVenderCliente()`.

**Tech Stack:** PHP 8 (sem framework), HTML5, CSS3 (variáveis CSS, flexbox/grid mobile-first), JavaScript vanilla existente. Nenhuma biblioteca externa.

**Spec:** Requisitos do usuário (mockups + instruções detalhadas coladas na conversa). Não há arquivo de spec separado.

## Global Constraints

- Nenhuma alteração em `api.php`, `database.sql`, `consignado_core.php` ou qualquer regra de negócio.
- Preservar integralmente: cálculos, quantidades, validações, estoque, confirmação de vendas, notificações, totais, botão Confirmar/Finalizar venda e botão Voltar.
- O endpoint `consignado?op=atualizar_venda_cliente` e o fluxo de token continuam inalterados.
- Sem `overflow-x` para esconder problemas de layout; sem largura fixa que cause cortes.
- Rolagem vertical natural quando houver muitos produtos.
- Botão Confirmar/Finalizar venda ocupando 100% da largura.
- Botões + e - com toque mínimo 44px.
- Testar em 320px, 360px, 375px, 390px, 430px, tablets e desktop.

## Review Focus

1. **Inputs negativos ou não numéricos no campo de quantidade:** o JS existente já limpa e valida; o redesign não deve quebrar isso.
2. **Quantidade excedendo o restante:** o backend `consignadoVenderCliente()` já valida com `FOR UPDATE` e retorna erro 409; o frontend deve exibir esse erro corretamente.
3. **Envio do formulário com múltiplos itens:** o PHP espera `$_POST['itens'][id][qtd]`; o HTML dos cards deve manter essa estrutura.
4. **Botão Confirmar desabilitado quando nenhuma quantidade > 0:** o JS existente já faz isso; não deve ser perdido no redesign.
5. **Mensagem de sucesso/erro após POST:** o PHP renderiza `sucessoVenda`/`erroVenda`; o redesign deve preservar a exibição desses blocos.

---

### Task 1: Analisar componentes atuais e mapear HTML/CSS/JS envolvidos

**Files:**
- Read: `consignado_cliente.php` (leitura completa)

**Interfaces:**
- Consumes: estrutura atual do `consignado_cliente.php` (tabela, formulário, totais, botões, scripts JS).
- Produces: lista anotada de seções a serem substituídas (tabela de produtos, totais, botões, scripts JS).

- [ ] **Step 1: Ler `consignado_cliente.php` completo e identificar cada bloco**

  Mapear:
  - Cabeçalho (número, cliente, criado)
  - Tabela de produtos (`table.cons-table`)
  - Colunas: Produto, Entregue, Vendido, Restante, Qtd vendidas (input)
  - Totais (valor total, valor já vendido)
  - Botão "Confirmar venda" e link "Voltar"
  - JS de `focus`/`blur` nos inputs `qty`
  - JS de submit do form (valida pelo menos uma quantidade > 0, desabilita botão, mostra "Processando…")
  - Blocos `sucessoVenda` e `erroVenda`

- [ ] **Step 2: Commit da análise**

```bash
git add docs/superpowers/plans/2026-12-10-consignado-cliente-redesign.md
git commit -m "chore(plano): registra analise do consignado_cliente.php para redesign visual"
```

---

### Task 2: Reestruturar HTML — substituir tabela por cards individuais

**Files:**
- Modify: `consignado_cliente.php` (bloco da tabela de produtos e totais)

**Interfaces:**
- Consumes: dados de `$consignado['itens']` já disponíveis no PHP.
- Produces: HTML de cards por produto, mantendo nomes de input `itens[id][qtd]`, valores `data-id`, `data-max`, placeholders e validações JS existentes.

- [ ] **Step 1: Substituir `<table class="cons-table">` por cards de produto**

  Cada card:
  - Linha superior: nome do produto (ocupando 100% da largura), com quebra automática de texto.
  - Linha de informações: colunas proporcionais (Qtd Vendido, Estoque/Restante, Valor Unitário).
  - Linha de controles: input numérico + botões `-` e `+` (toque ≥ 44px).
  - Manter `name="itens[<?= $it['id'] ?>][qtd]"`, `min="0"`, `max="<?= $it['qtd_restante'] ?>"`, `value="0"`, `data-id`, `data-max`.
  - Manter cor do restante (vermelho se ≤ 0, verde se > 0).

- [ ] **Step 2: Manter blocos de totais, sucessoVenda, erroVenda e botões**

  - Totais em linhas (descrição esquerda, valor direita).
  - `<div class="msg ok">` / `<div class="msg erro">` preservados.
  - Botão "Confirmar venda" com `id="btnConfirmar"` e `type="submit"`.
  - Link "Voltar" (`javascript:history.back()`).

- [ ] **Step 3: Commit do HTML reestruturado**

```bash
git add consignado_cliente.php
git commit -m "feat(consignado-cliente): reestrutura HTML em cards individuais por produto"
```

---

### Task 3: Implementar CSS mobile-first com breakpoints

**Files:**
- Modify: `consignado_cliente.php` (bloco `<style>`)

**Interfaces:**
- Consumes: HTML dos cards criado na Task 2.
- Produces: CSS que define cards, colunas proporcionais, cores laranja/branca/cinza, botões toque-amigáveis, e responsividade.

- [ ] **Step 1: CSS base (mobile-first)**

  - Cards com borda suave, sombra leve, espaçamento equilibrado.
  - Nome do produto em destaque (fonte maior, negrito, largura 100%).
  - Colunas em flex/grid com proporções iguais ou proporcionais.
  - Cores: laranja (`#f57c00` / `#e65100`), branco, cinza (`#666`, `#e0e0e0`).
  - Botões `-` e `+` com largura/altura ≥ 44px, fundo laranja.
  - Input numérico com largura adequada, texto centralizado.
  - Botão "Confirmar venda" 100% largura, fundo laranja, texto branco.
  - Link "Voltar" visível e acessível.
  - Rolagem vertical natural (sem `overflow-x` para esconder layout).

- [ ] **Step 2: Breakpoints para tablet e desktop**

  - Em telas maiores (≥ 768px), cards podem exibir colunas lado a lado com mais espaço.
  - Manter legibilidade e alinhamento.

- [ ] **Step 3: Telas muito estreitas (≤ 320px)**

  - Reorganizar colunas em duas colunas ou linhas adicionais, sem esconder informações.
  - Sem cortes ou sobreposições.

- [ ] **Step 4: Commit do CSS**

```bash
git add consignado_cliente.php
git commit -m "style(consignado-cliente): CSS mobile-first com cards, colunas proporcionais e breakpoints"
```

---

### Task 4: Preservar JS existente e validar comportamento

**Files:**
- Modify: `consignado_cliente.php` (bloco `<script>` existente, apenas garantir integridade)

**Interfaces:**
- Consumes: HTML dos cards (Task 2) e CSS (Task 3).
- Produces: JS inalterado funcionando com o novo HTML.

- [ ] **Step 1: Verificar que os seletores JS ainda funcionam**

  - `form.querySelectorAll('input.qty')` — inputs devem ter classe `qty`.
  - `inp.dataset.max` — atributo `data-max` deve existir.
  - `inp.dataset.id` — atributo `data-id` deve existir.
  - Foco/blur: limpar "0" ao focar, restaurar "0" ao blur.
  - Submit: validar pelo menos uma qtd > 0, desabilitar botão, mostrar "Processando…".

- [ ] **Step 2: Commit da verificação de JS**

```bash
git add consignado_cliente.php
git commit -m "chore(consignado-cliente): garante integridade do JS existente com novo HTML"
```

---

### Task 5: Testar responsividade em diferentes larguras

**Files:**
- Nenhum (teste manual/visual)

**Interfaces:**
- Consumes: `consignado_cliente.php` finalizado.
- Produces: confirmação de que a página renderiza corretamente em 320px, 360px, 375px, 390px, 430px, tablets e desktop.

- [ ] **Step 1: Testar em larguras móveis (320px – 430px)**

  - Sem rolagem horizontal.
  - Nome do produto com quebra automática.
  - Botões + e - tocáveis.
  - Cards separados com espaçamento consistente.

- [ ] **Step 2: Testar em tablet e desktop**

  - Colunas proporcionais exibidas corretamente.
  - Nenhum elemento cortado ou sobreposto.

- [ ] **Step 3: Verificar funcionalidade completa**

  - Inserir quantidades, submeter, receber sucesso/erro.
  - Totais atualizados corretamente.
  - Botão Voltar funciona.
  - Blocos de sucesso/erro exibidos.

- [ ] **Step 4: Commit final**

```bash
git add consignado_cliente.php
git commit -m "feat(consignado-cliente): redesign visual concluido e testado em multiplas larguras"
```

---

## Self-Review

1. **Spec coverage:** Todos os requisitos (nome do produto em destaque largura 100%, colunas proporcionais, cards individuais, cores laranja/branca/cinza, botões toque ≥ 44px, responsividade 320–430px+tablet+desktop, sem overflow-x, totais em linha, botão Confirmar 100%, botão Voltar, rolagem vertical, reorganização em telas estreitas) têm tarefa dedicada.
2. **Step scan:** Cada passo permite escrever exatamente uma coisa razoável. Nenhum passo carrega mais do que deveria.
3. **Type consistency:** Nomes de input (`itens[id][qtd]`), atributos (`data-id`, `data-max`), classes (`qty`, `msg ok/erro`) e IDs (`btnConfirmar`, `formVenda`) são consistentes entre HTML, CSS e JS.
4. **Review Focus:** As 5 falhas mais prováveis (input inválido, qtd excede restante, envio múltiplo de itens, botão desabilitado sem qtd, mensagens de sucesso/erro) são cobertas pelas Tasks 1, 2, 4 e 5.
5. **Proportion:** O plano tem 5 tasks focadas em um único arquivo (`consignado_cliente.php`), proporcional ao escopo (redesign visual de uma única página, sem alteração de API/banco).
