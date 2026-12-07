# Tendência real do KPI "Vendas hoje" — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Persistir um histórico diário de vendas no banco para que o card "Vendas hoje" do painel exiba tendência baseada nos últimos 7 dias, em vez de comparar apenas hoje vs ontem.

**Architecture:** Nova tabela `kpi_vendas_dia` no MySQL/MariaDB, atualizada síncronamente dentro das transações de `venda()` e `venda_op()` em `api.php`; exposta via `load()`; consumida pelo frontend `app.js` (`carregar()` armazena, `painel()` calcula a tendência).

**Tech Stack:** PHP 8 + PDO/MySQL, MySQL 5.7+ / MariaDB 10.3+, frontend vanilla JS (app.js/index.html).

**Spec:** `docs/superpowers/specs/2026-12-07-kpi-vendas-hoje-tendencia-design.md`

## Global Constraints

- Banco: MySQL 5.7+ / MariaDB 10.3+ (mesmo do `database.sql`).
- Cada operação de venda atualiza o registro do dia dentro da mesma transação.
- Apenas vendas com status `ativa` entram no histórico (não devolvidas), igual ao frontend hoje.
- Não quebrar o endpoint `load` existente.
- Sem credenciais de banco no git (`config.php` continua fora do versionamento).

## Review Focus

- Venda registrada com sucesso → histórico do dia soma o valor e a qtd (pinado na Task 3).
- Consignação convertida em venda → histórico da data da consignação subtrai, histórico da data de hoje adiciona (pinado na Task 4).
- Venda devolvida → histórico da data da venda subtrai (pinado na Task 4).
- Venda excluída (`venda_excluir`) → histórico da data da venda subtrai (pinado na Task 4).
- `load()` continua retornando todas as coleções atuais mais o novo histórico (pinado na Task 2).
- Tabela criada automaticamente por `ensureSchema()` para bancos existentes (pinado na Task 1).

---

### Task 1: Tabela `kpi_vendas_dia` no schema

**Files:**
- Modify: `database.sql` (adicionar CREATE TABLE)
- Modify: `api.php` (~linhas 69-118, `ensureSchema()`)

**Interfaces:**
- Consumes: nada (DDL autônomo)
- Produces: tabela `kpi_vendas_dia (data DATE PRIMARY KEY, valor_vendas DECIMAL(10,2) DEFAULT 0, qtd_vendas INT UNSIGNED DEFAULT 0)` criada por `database.sql` e por `ensureSchema()` em bancos existentes

- [ ] **Step 1: Adicionar CREATE TABLE em `database.sql`**

Bloco após a tabela `historico_exclusoes_vendas` (ou ao final, antes dos `INSERT` iniciais):

```sql
CREATE TABLE IF NOT EXISTS kpi_vendas_dia (
  data         DATE NOT NULL PRIMARY KEY,
  valor_vendas DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  qtd_vendas   INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

- [ ] **Step 2: Adicionar criação em `ensureSchema()` de `api.php`**

Inserir `$db->exec("CREATE TABLE IF NOT EXISTS kpi_vendas_dia (...)");` dentro de `ensureSchema()`, seguindo o padrão das outras tabelas (após `HIST_EXC_VENDAS_DDL` ou perto das outras CREATE).

- [ ] **Step 3: Verificar DDL**

Run: `php -l api.php` → Expected: "No syntax errors detected".  
Verificar visualmente que o `CREATE TABLE` está dentro do `try` de `ensureSchema()`.

- [ ] **Step 4: Commit**

```bash
git add database.sql api.php
git commit -m "feat: tabela kpi_vendas_dia para historico diario de vendas"
```

---

### Task 2: Expor histórico via `load()` em `api.php`

**Files:**
- Modify: `api.php` (case `load`, linhas 182-202)

**Interfaces:**
- Consumes: nada novo (usa a tabela criada na Task 1)
- Produces: resposta de `load()` ganha a chave `kpiVendas` com `[{data, valor, qtd}]` dos últimos 30 dias, ordenado por data

- [ ] **Step 1: Adicionar leitura de `kpi_vendas_dia` no case `load`**

Após a leitura de `hev` (linha ~188), adicionar:

```php
try {
    $kpi = array_map(fn($r) => ['data' => $r['data'], 'valor' => (float) $r['valor_vendas'], 'qtd' => (int) $r['qtd_vendas']],
        $db->query('SELECT * FROM kpi_vendas_dia WHERE data >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) ORDER BY data')->fetchAll());
} catch (PDOException $e) { $kpi = []; }
```

E adicionar `'kpiVendas' => $kpi` no `out(...)` do case `load` (linha ~201-202).

- [ ] **Step 2: Verificar resposta JSON**

Run: `php -l api.php` → Expected: "No syntax errors detected".  
Se houver um banco local disponível, acessar `api.php?a=load` autenticado e confirmar que `kpiVendas` vem no JSON (array, possivelmente vazio).

- [ ] **Step 3: Commit**

```bash
git add api.php
git commit -m "feat: api load expõe historico diario de vendas (kpiVendas)"
```

---

### Task 3: Atualizar histórico ao registrar venda (`venda()`)

**Files:**
- Modify: `api.php` (case `venda`, linhas 273-328)

**Interfaces:**
- Consumes: `$dt` (data da venda, já validada por `dataOk()`), `$t` (tipo), itens com `$q` e `$p`
- Produces: após `$db->commit()` do case `venda`, upsert em `kpi_vendas_dia` para `$dt` somando o total da venda e +1 à qtd

- [ ] **Step 1: Calcular total da venda antes do commit**

Logo antes de `$db->commit();` (linha ~328), calcular `$totalVenda = array_sum(array_column($price, 1)) * ...` — na verdade somar `q * p` de `$price` (incluindo kitDeps já adicionados a `$price`).

- [ ] **Step 2: Upsert em `kpi_vendas_dia` após o commit**

Após `$db->commit();` (linha ~328), antes de `out(['id' => $vid]);`:

```php
$total = 0.0; foreach ($price as [, $q, $p]) $total += (float)$q * (float)$p;
$db->prepare("INSERT INTO kpi_vendas_dia (data, valor_vendas, qtd_vendas) VALUES (?, ?, 1)
    ON DUPLICATE KEY UPDATE valor_vendas = valor_vendas + ?, qtd_vendas = qtd_vendas + 1")
    ->execute([$dt, $total, $total]);
```

- [ ] **Step 3: Verificar**

Run: `php -l api.php` → Expected: "No syntax errors detected".  
Se houver banco local, registrar uma venda e confirmar que `kpi_vendas_dia` tem a linha da data com o total correto.

- [ ] **Step 4: Commit**

```bash
git add api.php
git commit -m "feat: venda registrada atualiza historico diario de vendas"
```

---

### Task 4: Ajustar histórico em `venda_op()` (converter/devolver/excluir)

**Files:**
- Modify: `api.php` (case `venda_op`, linhas 390-485)

**Interfaces:**
- Consumes: `$id` (id da venda), `$op` (operação), dados da venda buscados do banco
- Produce: `kpi_vendas_dia` ajustado para a(s) data(s) afetada(s) — subtrair da data original, adicionar na data de hoje quando converter

- [ ] **Step 1: Helper de ajuste de histórico**

Adicionar função `ajusteKpiVendaDia($db, $data, $deltaValor, $deltaQtd)` que faz upsert somando/subtraindo (usar `ON DUPLICATE KEY UPDATE ... + ?`, garantindo que `valor_vendas` não fique negativo com `GREATEST(0, ...)` ou similar).

- [ ] **Step 2: `venda_excluir` — subtrair da data da venda excluída**

No bloco `venda_excluir` (linha ~392), antes do commit, buscar `data_operacao` da venda e chamar o helper subtraindo o total dos itens. O total já é calculado em `$itens` (linhas 398-400).

- [ ] **Step 3: `converter` / `devolver` — subtrair da data original**

Nos blocos `converter` e `devolver` (linhas ~417-422), buscar `data_operacao` da consignação e subtrair seu total da data original.

- [ ] **Step 4: `converter` — adicionar na data de hoje**

Após converter consignação em venda, adicionar o mesmo total na data atual (`date('Y-m-d')`) via helper.

- [ ] **Step 5: `converter_parcial` / `devolver_parcial` — ajustar proporcional**

Ajustar o histórico da data original subtraindo apenas os itens convertidos/devolvidos (parcial). Para `converter_parcial`, adicionar na data de hoje o valor convertido.

- [ ] **Step 6: Verificar**

Run: `php -l api.php` → Expected: "No syntax errors detectados".  
Se houver banco local, testar converter, devolver e excluir uma consignação, confirmando que `kpi_vendas_dia` reflete os ajustes.

- [ ] **Step 7: Commit**

```bash
git add api.php
git commit -m "feat: venda_op ajusta historico diario ao converter/devolver/excluir"
```

---

### Task 5: Frontend armazena histórico em `carregar()`

**Files:**
- Modify: `app.js` (linha 25, `carregar()`)

**Interfaces:**
- Consumes: resposta de `api('load')` com nova chave `kpiVendas` (Task 2)
- Produces: `S.kpiVendas = d.kpiVendas || []` armazenado no estado global

- [ ] **Step 1: Armazenar `kpiVendas` no estado**

Em `carregar()`, após `S.hev = d.hev || [];`, adicionar `S.kpiVendas = d.kpiVendas || [];`.

- [ ] **Step 2: Verificar**

Run: `node -c app.js` (ou `php -l` não serve para JS; usar node se disponível) → Expected: sem erros de sintaxe.  
Se o app estiver rodando localmente, carregar o painel e conferir no console que `S.kpiVendas` está populado.

- [ ] **Step 3: Commit**

```bash
git add app.js
git commit -m "feat: carregar() armazena historico diario de vendas no estado"
```

---

### Task 6: Painel calcula tendência a partir dos últimos 7 dias

**Files:**
- Modify: `app.js` (função `painel()`, linhas 53-100, especialmente 64-85)

**Interfaces:**
- Consumes: `S.kpiVendas` (Task 5), `hoje()` (linha 170), `trend()` (linha 285)
- Produces: card "Vendas hoje" exibe tendência baseada nos últimos 7 dias de `S.kpiVendas`; fallback para hoje vs ontem quando não houver histórico suficiente

- [ ] **Step 1: Calcular tendência dos últimos 7 dias**

Em `painel()`, substituir o cálculo atual (linhas 64-70) por uma lógica que:
1. Filtra `S.kpiVendas` para os últimos 7 dias incluindo hoje.
2. Se houver pelo menos 2 dias com dados, usa `trend()` comparando o valor de hoje com o do primeiro dia disponível (ou compara hoje vs média dos dias anteriores).
3. Se não houver histórico suficiente, cai de volta para `vendasHoje` vs `vendasOntem` (comportamento atual).

- [ ] **Step 2: Manter subtítulo "X venda(s) · Y ontem"**

O subtítulo do card continua usando `vendasHoje.length` e `vendasOntem.length` do array `S.vendas` (comportamento atual), só o indicador de tendência (`trend`) muda de base.

- [ ] **Step 3: Verificar**

Rodar o app localmente, abrir o painel, confirmar que o card "Vendas hoje" exibe a seta de tendência (↑/↓/→) baseada no histórico quando disponível.

- [ ] **Step 4: Commit**

```bash
git add app.js
git commit -m "feat: painel exibe tendencia de vendas basada nos ultimos 7 dias"
```

---

### Task 7: Revisão final e commit da branch

**Files:**
- Modify: nenhum (revisar todos os acima)

- [ ] **Step 1: Revisar diff completo**

Run: `git log --oneline -7` e `git diff master..feature/kpi-painel-clicavel --stat` para confirmar que todos os arquivos esperados foram modificados.

- [ ] **Step 2: Verificar sintaxe de todos os arquivos modificados**

Run: `php -l api.php` e verificação visual de `database.sql` e `app.js`.

- [ ] **Step 3: Commit final (se houver ajustes pendentes)**

```bash
git add -A
git commit -m "feat: tendencia real do KPI Vendas hoje com historico diário no banco"
```

---

**Plano salvo em `docs/superpowers/plans/2026-12-07-kpi-vendas-hoje-tendencia-plan.md`.**

Por favor, revise o plano. Se estiver de acordo, me diga qual abordagem de execução prefere:

- **Subagent-driven** — um subagent implementa cada tarefa e um revisor independente confere antes da próxima; mais demorado, mas cada etapa é revisada. Recomendado aqui porque as tarefas têm dependências claras de interface (Task 1 cria a tabela que Task 2 consome, etc.) e um erro no schema afetaria tudo depois.
- **Native** — eu implemento todas as tarefas nesta sessão, com uma revisão final no branch inteiro. Mais rápido; revisão só no final.

Qual você escolhe?
