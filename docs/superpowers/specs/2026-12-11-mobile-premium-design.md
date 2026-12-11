# Reformulação Mobile Premium — Design (2026-12-11)

> Documento de design aprovado pelo usuário em 2026-12-11 (abordagem A).
> Plano de implementação: `docs/superpowers/plans/2026-12-11-mobile-premium.md`.

## Intenção e porquê

No celular, o menu superior do Unique Formas apresenta itens sobrepostos/cortados porque, em telas pequenas, o `#nav` apenas rola horizontalmente (`overflow-x:auto`, `style.css:1274-1281`) mantendo o comportamento desktop. O usuário pediu uma reformulação profissional de **toda** a experiência mobile — não apenas do menu — com padrão SaaS premium, preservando identidade visual (laranja `#f57c00`, logo, dark mode), funcionalidades, regras de negócio, permissões, autenticação, banco e rotas.

## Estado atual verificado no código

- `index.html:7`: `<header>` com logo + `<nav id="nav">` vazio (preenchido por JS).
- `app.js:1491`: `TABS` com 9 módulos (painel, clientes, produtos, vendas, consignados, estoque, simulador, usuarios, config).
- `app.js:1899-1904` (`render`): monta `#nav` com botões `data-tab` filtrados por `MOD_MAP`/permissões + `#temaBtn` + botão “Sair” (`data-logout`).
- `app.js:1972`: handler global de clique usa `closest('[data-tab]')`, `#temaBtn` e `[data-logout]` — reutilizável sem mudança de lógica.
- `app.js:1149` (`labelRT`): adiciona `data-l` às células de `table.rt`, permitindo o padrão “tabela vira cards” já existente no CSS mobile.
- CSS já tem: breakpoints mobile (≤760px), tablet (761–1024px) e desktop (>1025px); KPIs em 1 coluna no mobile; tabelas `.rt` em cards; modais `.mbox`/`.pfbox` adaptados; alvos de toque de 44px; `prefers-reduced-motion` apenas no spinner.
- Faltam: drawer/hambúrguer, ícones, safe areas (`env(safe-area-inset-*)`), gestão de foco do drawer e correções pontuais de overflow (larguras fixas: `.pn` 180px, `.fbar #fq` `min-width:230px`, `.row input` 130px, `.sres` `max-width:100vw`, inputs dentro de `.mbox table` 60px).

## Abordagens consideradas

| Abordagem | Descrição | Decisão |
|---|---|---|
| **A) Drawer reaproveitando `#nav` (ESCOLHIDA)** | Mesma fonte de abas (`TABS`/`MOD_MAP`/permissões). Desktop: `#nav` horizontal. ≤1024px: o próprio `#nav` vira painel lateral fixo, com botão hambúrguer no cabeçalho, overlay, fechar por clique fora/X/Esc/seleção, ícones SVG e destaque da aba ativa. | **Escolhida pelo usuário.** Menor risco: não duplica navegação nem muda a lógica `data-tab`. |
| B) Drawer com markup separado | Segundo menu só para mobile, com links duplicados. | Rejeitada: duplica estado/permissões e pode dessincronizar do menu desktop. |
| C) Bottom navigation | Barra inferior fixa com até 5 itens + “mais”. | Rejeitada: fora do pedido (drawer) e espremere 9 módulos + tema/sair. |

## Desenho aprovado (abordagem A)

### Navegação adaptativa
- **Desktop (>1024px):** menu horizontal atual preservado (logo + `#nav` + tema/sair), com ajustes finos de espaçamento apenas se necessário.
- **Mobile/tablet (≤1024px):** cabeçalho compacto `[☰] [logo]`; o botão hambúrguer (`#menuBtn`, `aria-label`, `aria-expanded`, `aria-controls="nav"`) abre o `#nav` como drawer lateral esquerdo sobre overlay (`#navBackdrop`).
  - Cabeçalho interno do drawer: logo + botão fechar (`#navClose`, `aria-label="Fechar menu"`).
  - Lista vertical: ícone SVG (`aria-hidden="true"`) + rótulo de cada módulo; aba ativa (`.on`) destacada em laranja.
  - Ícones visíveis **somente no drawer** (desktop permanece sem ícones — decisão do plano para não alterar o desktop).
  - Rodapé do drawer: botão de tema e “Sair” acessíveis.
  - Fechamento: clique no backdrop, botão X, tecla `Esc` (devolve o foco ao hambúrguer) ou seleção de um item. Ao trocar de aba via `render()`, o drawer fecha.
  - Rolagem interna independente (`overflow-y:auto`), animação curta de entrada por `transform` (desativada com `prefers-reduced-motion`), `visibility`/`pointer-events` controlados, respeitando safe areas.
- O clique global existente (`data-tab`, `#temaBtn`, `[data-logout]`) continua funcionando sem alteração de contrato.

### Demais telas (incremental, somente apresentação)
Corrigir overflows por componente, sem tocar lógica:
- **KPIs/cards:** manter 1 coluna no mobile; validar `.kpis2`, `.kpi2`, `.card`, `.grid`.
- **Tabelas:** `.rt` em cards (já existe); `.pt` e tabelas genéricas com scroll restrito ao container (`.wrap`), nunca scroll-x da página; `.pn` com largura flexível (`max-width:100%`).
- **Filtros/buscas:** `.fbar`/`.sbar`/`.cons-fbar` empilhados no mobile; `.fbar #fq` sem `min-width` que estoure 320px.
- **Formulários:** `.pfg` em 1 coluna no mobile e 2 no tablet quando couber; inputs com `min-height:44px` e `font-size:16px` no mobile (já existe — validar); `.row input` sem largura fixa quebrando linha.
- **Modais:** altura com `dvh` + safe areas; `.pfbox`/`.mbox` sem ultrapassar viewport; teclado virtual não deve esconder campos importantes (modais com posição/rolagem adequadas).
- **Feedback:** loading e toast já acessíveis (itens 23–25) — apenas validar em telas pequenas.
- **Regra geral:** nenhum componente ultrapassa a viewport nem se sobrepõe; `body{overflow-x:hidden}` permanece apenas como rede de segurança — as causas serão corrigidas.

### Acessibilidade
- Foco visível já existente preservado; drawer com foco devolvido ao hambúrguer ao fechar; `aria-expanded` sincronizado; alvos ≥44px; `prefers-reduced-motion` desativa animações do drawer.

## Restrições (não-objetivos)

- **Não** alterar `api.php`, banco de dados, permissões/RBAC, autenticação, sessões/CSRF ou rotas.
- **Não** remover módulos nem funcionalidades (cadastro, edição, exclusão, consulta, consignados, PDF/QR).
- **Não** alterar contratos existentes: `S`, `tab`, `TABS`, `MOD_MAP`, `render()`, `api()`/`carregar()`, `esc()`, `data-tab`, `data-l`.
- **Não** commitar `config.php` nem backups `.sql`.
- Deploy somente via fluxo Git com “pode subir” explícito do usuário nesta sessão, após smoke 5/5 contra `localhost:8080`.

## Validação planejada

- Playwright com screenshots em 320, 360, 375, 390, 414, 430px, tablet (768/820px) e desktop (1280px): verificar ausência de scroll horizontal da página, drawer abre/fecha (hambúrguer, backdrop, X, Esc, seleção), modais dentro da viewport e telas principais sem sobreposição/corte.
- `node --check app.js`.
- Smoke 5/5 contra `localhost:8080` antes de recomendar publicação.
- Commit local na branch `feat/mobile-premium`; usuário testa localmente antes de qualquer push na `master`.

## Chamadas do implementador (minhas decisões)

- Breakpoint do drawer: **≤1024px** (cobre tablets em retrato, alinhado ao breakpoint tablet já existente).
- Ícones: SVG inline mínimos dentro do próprio botão da aba, exibidos apenas via CSS no modo drawer (`.nav-ico{display:none}` no desktop; `display:inline-flex` no drawer) — o markup desktop ganha um `<span>` oculto, sem mudança visual.
- Largura do drawer: `min(300px, 85vw)`.
- Sem submenu expansível: os 9 módulos atuais são itens folha (não há submenus hoje); nada a expandir/recolher sem inventar estrutura nova.
