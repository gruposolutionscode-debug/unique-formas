# Design — Tendência real do KPI "Vendas hoje" com histórico no banco

## Intent e porquê

O card "Vendas hoje" do painel hoje só compara o valor de hoje com o de ontem, calculado no frontend filtrando o array de vendas (`app.js:64-85`). Isso não mostra uma tendência real ao longo do tempo e some quando não há venda ontem. O objetivo é persistir um histórico diário de vendas no banco para que o card possa exibir uma série curta (últimos 7 dias) e uma tendência baseada em dados reais, não apenas numa comparação de dois dias.

## Quem atende

Usuário da oficina de impressão 3D que acompanha o painel diariamente e quer ver se as vendas estão subindo, caindo ou estáveis nos últimos dias.

## Goals

1. Criar tabela de histórico diário de vendas no banco (`kpi_vendas_dia`).
2. Atualizar esse histórico a cada venda registrada, convertida, devolvida ou excluída (consistência em tempo real).
3. Expor o histórico via API para o frontend consumir.
4. No painel, mostrar no card "Vendas hoje" o valor de hoje mais uma tendência baseada no histórico dos últimos dias (ex.: 7 dias), mantendo o comportamento atual (hoje vs ontem) como fallback quando não houver histórico suficiente.

## Non-goals

- Gráfico interativo completo no painel (fica para etapa posterior).
- Previsão de vendas.
- Histórico de outros KPIs (margem, estoque, lucro).

## Anti-goals (falha mesmo que funcione)

- Histórico que desincroniza das vendas reais após edições/exclusões.
- Credenciais de banco no git (`config.php` continua fora do versionamento).
- Quebra do endpoint `load` existente para clientes que já usam o sistema.

## Constraints

- Banco: MySQL 5.7+ / MariaDB 10.3+ (mesmo do `database.sql`).
- Cada operação de venda deve atualizar o registro do dia afetado dentro da mesma transação.
- O histórico deve considerar apenas vendas com status `ativa` (não devolvidas), igual ao frontend já faz.
- Não depender de cron/job externo; atualização é síncrona na operação de venda.

## Approaches consideradas

**A) Nova tabela `kpi_vendas_dia` com atualização em tempo real (escolhida)**
- Tabela dedicada: `data` (DATE, UNIQUE), `valor_vendas` (DECIMAL(10,2)), `qtd_vendas` (INT).
- Atualizada em `venda()`, `venda_op()` (converter/devolver/excluir) e `ajuste()` quando afetar vendas.
- Consulta rápida; histórico persistido independente de recálculo.
- Trade-off: mais uma tabela para manter sincronizada.

**B) Agregação direta na tabela `vendas` (GROUP BY `data_operacao`)**
- Sem tabela nova; consulta agrega as vendas por dia no voo.
- Trade-off: consulta mais pesada à medida que o histórico cresce; não é um "histórico" persistido, só uma vista dos dados existentes.

**C) Snapshot diário (job/cron grava um registro por dia)**
- Mais simples de manter, mas perde precisão entre snapshots (vendas do dia ainda em andamento não aparecem até o snapshot).
- Trade-off: não atende o requisito de consistência em tempo real.

Decisão: **Approach A**, por ser consistente com o padrão do sistema (tabelas dedicadas por entidade) e permitir consultas rápidas no frontend.

## How (partes já decididas)

### Banco (`database.sql` + `api.php::ensureSchema`)
- Nova tabela:
  ```sql
  CREATE TABLE IF NOT EXISTS kpi_vendas_dia (
    data         DATE NOT NULL PRIMARY KEY,
    valor_vendas DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    qtd_vendas   INT UNSIGNED NOT NULL DEFAULT 0
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
  ```
- `ensureSchema()` cria a tabela se não existir (mesmo padrão das outras tabelas em `api.php`).
- `load()` retorna o histórico dos últimos 30 dias (ou todos) junto com as demais coleções, ou via novo endpoint `kpi`.
- `venda()` e `venda_op()` atualizam `kpi_vendas_dia` para a data da operação após o commit, somando/subtraindo conforme o caso (INSERT ... ON DUPLICATE KEY UPDATE).

### API (`api.php`)
- Novo endpoint opcional `kpi` que recebe `dias` (int) e retorna `[{data, valor, qtd}]` ordenado por data. Alternativamente, incluir `kpi_vendas` na resposta de `load()`.
- Validação: `data` deve ser DATE válida.

### Frontend (`app.js` + `index.html`)
- `carregar()` armazena o histórico em `S.kpiVendas` (ou similar).
- `painel()` calcula a tendência do card "Vendas hoje" a partir do histórico dos últimos 7 dias (incluindo hoje), em vez de apenas hoje vs ontem.
- O sub-título do card continua mostrando "X venda(s) · Y ontem" quando aplicável.
- Se não houver histórico suficiente, cai de volta para a comparação hoje vs ontem (comportamento atual).

## O que fica para o builder decidir

- Nome exato da tabela (`kpi_vendas_dia` vs `historico_vendas_dia` vs outro).
- Quantos dias de histórico exibir no painel (sugestão: 7).
- Se o novo dado vem no endpoint `load()` ou num endpoint separado `kpi`.
- Se a tabela é atualizada também pelo endpoint `ajuste()` quando um ajuste de estoque toca vendas (ou só pelos endpoints de venda).

---

**Aguardando sua aprovação deste design antes de começar a implementar.** Se tudo estiver certo, o próximo passo é o plano de implementação (`superpowers:writing-plans`) e depois o código.
