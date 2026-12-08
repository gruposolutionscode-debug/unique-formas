# Design — Módulo Gestão de Consignados

**Projeto:** Unique Formas | Custos 3D
**Data:** 2026-12-08
**Branch:** `feature/gestao-consignados`
**Status:** Aprovado pelo usuário

## 1. Intenção e por quê

O administrador da oficina de impressão 3D precisa entregar produtos a clientes em consignação, acompanhar o que foi vendido, o que restou e quanto está pendente, sem que o cliente acesse o painel administrativo. O cliente escaneia um QR Code, vê apenas os produtos daquele consignado e confirma quantas unidades vendeu. O administrador recebe notificação de cada venda confirmada.

## 2. Objetivos, não-objetivos e anti-objetivos

### Objetivos
- Admin cadastra consignado: cliente, produtos, quantidades, preços.
- Geração de número único (ex: CONS-0001), token seguro e QR Code com link externo.
- PDF do consignado com dados do cliente, produtos, quantidades, valores e QR Code.
- Página pública do cliente (via QR Code/token), sem autenticação de admin.
- Cliente confirma quantidades vendidas por produto; sistema impede venda acima do disponível.
- Registro de data/horário, valor vendido, quantidade restante.
- Notificação ao administrador a cada venda confirmada pelo cliente.
- Painel administrativo: consignados ativos, entregues, vendidos, restantes, valores vendidos/pendentes, histórico, notificações.

### Não-objetivos (nesta versão)
- Não enviar notificação por e-mail ou push (não existe no projeto).
- Não permitir edição de preços ou produtos pelo cliente externo.
- Não duplicar cadastros de clientes/produtos (reusa as tabelas existentes).
- Não alterar funcionalidades já existentes (vendas, consignações atuais, estoque, auth).

### Anti-objetivos (falha mesmo que funcione tecnicamente)
- Cliente consegue acessar consignado de outro cliente.
- Cliente consegue editar preço ou produto do consignado.
- Venda confirmada acima da quantidade restante.
- Dois clientes confirmando venda simultâneo geram saldo negativo (race condition).

## 3. Restrições

- Stack existente: PHP 8 + MySQL/MariaDB + vanilla JS, sem framework.
- Ponto único de entrada do backend: `api.php` (responde sempre JSON).
- Autenticação admin por sessão (`ADMIN_SENHA` / RBAC). Página externa do cliente usa token, não sessão de admin.
- CSRF em POSTs que modificam dados (`X-Requested-With: fetch` + `X-CSRF-Token`).
- PDF existente gerado no navegador via JS puro (`pdfVenda` em `app.js`).
- Não há QR Code no projeto ainda — nova dependência leve (CDN) ou geração server-side.
- Trabalhar em nova branch (`feature/gestao-consignados`), não commitar direto no `master`.

## 4. Abordagens consideradas

| Abordagem | Trade-off | Decisão |
|-----------|-----------|---------|
| **A — Novo `case 'consignado'` em `api.php` + página externa PHP separada** | Reusa auth/RBAC, clientes e produtos existentes. Mais simples. | Escolhida. |
| **B — Módulo separado em nova pasta/banco** | Duplica auth, clientes, produtos. Viola "não duplicar cadastros". | Rejeitada. |
| **C — Estender `vendas` existente (tipo consignacao)** | Regras de QR/link externo/venda parcial pelo cliente ficariam estranhas em `vendas`. | Rejeitada. |

## 5. Arquivos existentes a modificar (adição, não quebra nada)

| Arquivo | Mudança |
|---------|---------|
| `api.php` | Novo `case 'consignado'` com sub-ops: `criar`, `listar`, `detalhar`, `atualizar_venda_cliente`, `notificacoes`, `marcar_lida`, `qr`, `pdf`. |
| `app.js` | Nova aba/secao "Consignados" no SPA: CRUD, lista, geração de QR/PDF, visualização de notificações. |
| `style.css` | Estilos da nova aba e da página externa do cliente. |
| `database.sql` | `INSERT` das novas tabelas (não altera tabelas existentes). |
| `index.html` | Link/nova aba no menu, se aplicável. |

## 6. Novos arquivos a criar

| Arquivo | Finalidade |
|---------|------------|
| `consignado_cliente.php` | Página pública externa (via QR Code/token). Sem auth de admin. Validação por token. |
| `consignado_qr.php` | Geração da imagem do QR Code (server-side ou via lib leve CDN). |
| `consignado_pdf.php` | Geração do PDF do consignado para o admin (server-side, reusando dados do backend). |
| `docs/superpowers/specs/2026-12-08-gestao-consignados-design.md` | Este documento (commitado). |

## 7. Tabelas e relacionamentos

```
consignados
- id INT UNSIGNED PK
- numero VARCHAR(20) UNIQUE (ex: CONS-0001)
- cliente_id INT UNSIGNED NULL -> clientes.id
- cliente_nome VARCHAR(120) (denormalizado)
- status ENUM('ativo','concluido','cancelado') DEFAULT 'ativo'
- token VARCHAR(64) UNIQUE (aleatorio seguro, acesso externo)
- data_criacao TIMESTAMP
- valor_total DECIMAL(10,2) DEFAULT 0
- valor_vendido DECIMAL(10,2) DEFAULT 0
- observacao VARCHAR(255)

consignado_itens
- id INT UNSIGNED PK
- consignado_id INT UNSIGNED FK -> consignados.id
- produto_id INT UNSIGNED NULL -> produtos.id
- produto_nome VARCHAR(150) (denormalizado)
- qtd_entregue INT UNSIGNED DEFAULT 0
- qtd_vendida INT UNSIGNED DEFAULT 0
- preco_unit DECIMAL(10,2) DEFAULT 0
- subtotal DECIMAL(10,2) DEFAULT 0

consignado_vendas (historico de confirmacoes do cliente)
- id INT UNSIGNED PK
- consignado_id INT UNSIGNED FK -> consignados.id
- consignado_item_id INT UNSIGNED FK -> consignado_itens.id
- qtd_vendida INT UNSIGNED
- valor DECIMAL(10,2)
- data_hora DATETIME
- ip VARCHAR(45)

consignado_notificacoes
- id INT UNSIGNED PK
- consignado_id INT UNSIGNED FK -> consignados.id
- tipo ENUM('nova_venda','estoque_baixo','concluido') DEFAULT 'nova_venda'
- lida TINYINT(1) DEFAULT 0
- data_criacao TIMESTAMP

Relacionamentos:
consignados 1:N consignado_itens
consignados 1:N consignado_vendas
consignados 1:N consignado_notificacoes
consignado_itens 1:N consignado_vendas
clientes 1:N consignados
produtos 1:N consignado_itens
```

## 8. Comunicacao pagina externa <> sistema principal

1. Admin cria consignado via `api.php?a=consignado&op=criar`. Sistema gera `numero` e `token` (`bin2hex(random_bytes(16))`).
2. QR Code encoda URL: `https://site.com/consignado_cliente.php?token=<token>`.
3. Cliente escaneia -> acessa `consignado_cliente.php?token=<token>`.
4. Página valida token no backend (`api.php?a=consignado&op=detalhar&token=...`) sem sessão de admin.
5. Cliente informa quantidades vendidas -> `api.php?a=consignado&op=atualizar_venda_cliente` com token + itens.
6. Backend valida em transacao: qtd não excede restante (`SELECT ... FOR UPDATE`), registra em `consignado_vendas`, atualiza `qtd_vendida` e `valor_vendido`, insere notificação.
7. Admin vê notificações na aba Consignados (`op=listar` + `op=notificacoes`).

## 9. QR Code, PDF e notificacoes

| Item | Como |
|------|------|
| QR Code | Biblioteca JS leve via CDN na tela de criacao do consignado (admin), ou gerado server-side em `consignado_qr.php`. URL aponta para `consignado_cliente.php?token=X`. |
| PDF | Reusar lógica de `pdfVenda` (JS puro no navegador) adaptada para consignado, ou `consignado_pdf.php` server-side. Dados: cliente, produtos, qtds, valores, QR Code. |
| Notificacoes | Tabela `consignado_notificacoes` + endpoint `listar_notificacoes`. Frontend exibe lista na aba Consignados. Sem email/push nesta versao. |

## 10. Riscos de compatibilidade

1. **Token na URL longa** — QR Code em câmeras antigas pode falhar. Mitigacao: token de 32 hex chars.
2. **Página externa sem sessão admin** — validação rigorosa por token; rate limit por IP; expiração opcional.
3. **Concorrencia no estoque restante** — transacao + `SELECT ... FOR UPDATE` para evitar venda acima do disponível.
4. **Nova dependencia QR Code** — usar CDN de biblioteca estabelecida ou geracao server-side sem dependencia.
5. **PDF server-side vs navegador** — consistencia com `pdfVenda` existente; layout com QR Code pode exigir server-side.
6. **Mobile** — página externa acessada via celular; usar CSS mobile existente como base.

## 11. Fluxo de implementacao (plano proximo passo)

1. Criar tabelas no `database.sql` e endpoint de instalacao.
2. Adicionar `case 'consignado'` em `api.php` (CRUD, detalhamento por token, atualizacao de venda cliente, notificacoes).
3. Criar `consignado_cliente.php`, `consignado_qr.php`, `consignado_pdf.php`.
4. Adicionar aba "Consignados" em `app.js` e estilos em `style.css`.
5. Commitar na `feature/gestao-consignados`, depois merge para `master` com aprovacao do usuario.

---

**Próximo passo:** invocar `superpowers:writing-plans` para gerar o plano detalhado de implementação, com tarefas sequenciais e critérios de aceite.