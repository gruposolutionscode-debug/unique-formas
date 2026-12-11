# Mobile Premium Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Reformular a experiência mobile do Unique Formas com navegação adaptativa (drawer reaproveitando `#nav`, abordagem A) e correções de overflow em todas as telas, preservando o desktop e todas as funcionalidades.

**Architecture:** O `#nav` gerado por `render()` (`app.js:1904`) continua sendo a única fonte de navegação. No desktop permanece horizontal; em ≤1024px vira drawer lateral fixo controlado por uma classe `nav-open` no `<body>`, com backdrop e botão hambúrguer. O JS novo é mínimo (abrir/fechar/foco) e reaproveita o handler global existente (`data-tab`, `#temaBtn`, `[data-logout]`). O restante é CSS responsivo incremental por componente.

**Tech Stack:** HTML/CSS/JS vanilla (sem framework/bundler), SVG inline, Playwright (screenshots + smoke) contra `localhost:8080` (Docker).

**Spec:** `docs/superpowers/specs/2026-12-11-mobile-premium-design.md`

## Global Constraints

- Não alterar `api.php`, banco de dados, permissões/RBAC, autenticação, sessões/CSRF ou rotas.
- Não remover módulos nem funcionalidades (cadastro, edição, exclusão, consulta, consignados, PDF/QR).
- Não alterar contratos: `S`, `tab`, `TABS`, `MOD_MAP`, `render()`, `api()`/`carregar()`, `esc()`, `data-tab`, `data-l` (`labelRT()`).
- Preservar identidade visual: laranja `#f57c00`, logo `assets/logo-unique.png`, dark mode `[data-theme="dark"]`.
- Branch `feat/mobile-premium` a partir da `master`; commits **locais**; push na branch é permitido, mas `push origin master` (deploy Hostinger) **somente** com “pode subir” explícito do usuário nesta sessão.
- Antes de recomendar publicar: `node --check app.js` + smoke 5/5 (`SMOKE_USER=admin SMOKE_PASS=password npx playwright test tests/smoke.spec.ts`) contra `localhost:8080` — nunca contra produção.
- Nunca commitar `config.php` nem backups `.sql`; nunca usar `hosting_websites_deploy-static-site-archive`.

## Review Focus

- **Viewport 320px:** qualquer `min-width` fixo (`.pn` 180px, `.fbar #fq` 230px, `.row input` 130px) pode estourar a página — esperar: página sem scroll-x, conteúdo legível.
- **Drawer aberto com teclado:** `Esc` deve fechar e devolver o foco ao `#menuBtn`; foco não pode ficar preso atrás do overlay.
- **Troca de aba com drawer aberto (mobile):** selecionar um item deve fechar o drawer e mostrar a tela certa (o handler `data-tab` não pode quebrar).
- **Tema/Sair dentro do drawer:** `#temaBtn` e `[data-logout]` continuam clicáveis no modo drawer e no desktop.
- **Modal de produto (`.pfbox`) em 320px com teclado virtual:** o modal não pode ultrapassar a altura da viewport nem esconder os botões Salvar/Cancelar.

---

### Task 1: Branch + baseline de screenshots

**Files:**
- Create: branch `feat/mobile-premium`
- Create: `local-tests/tests/mobile-audit.spec.ts` (teste temporário de auditoria; não versionado — `local-tests/` está no `.gitignore`)

**Interfaces:**
- Consumes: `master` atual (`635e63d` + `755503a`).
- Produces: screenshots baseline em `local-tests/screenshots-baseline/` para comparar antes/depois.

- [ ] **Step 1: Criar a branch**

```bash
git checkout master && git pull --ff-only
git checkout -b feat/mobile-premium
```

- [ ] **Step 2: Escrever o teste de auditoria (screenshots + scroll-x)**

```ts
// local-tests/tests/mobile-audit.spec.ts
import { test, expect } from './helpers';

const VIEWPORTS = [
  { name: '320', width: 320, height: 700 },
  { name: '360', width: 360, height: 780 },
  { name: '375', width: 375, height: 812 },
  { name: '390', width: 390, height: 844 },
  { name: '414', width: 414, height: 896 },
  { name: '430', width: 430, height: 932 },
  { name: 'tablet', width: 820, height: 1180 },
  { name: 'desktop', width: 1280, height: 800 },
];

for (const vp of VIEWPORTS) {
  test(`mobile audit ${vp.name}`, async ({ page }) => {
    await page.setViewportSize({ width: vp.width, height: vp.height });
    await page.goto('/');
    // login via helper fixture não serve aqui (viewport); usar login inline das helpers
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth
    );
    await page.screenshot({ path: `screenshots-baseline/${vp.name}-painel.png`, fullPage: true });
    expect(overflow, `scroll-x da pagina em ${vp.name}px`).toBeLessThanOrEqual(1);
  });
}
```

Nota: reutilizar `login(page)` de `helpers.ts` (exportado) em vez da fixture `app` quando precisar trocar viewport após login.

- [ ] **Step 3: Rodar a auditoria baseline**

Run: `cd local-tests && SMOKE_USER=admin SMOKE_PASS=password npx playwright test tests/mobile-audit.spec.ts --reporter=list`
Expected: screenshots gerados; falhas de overflow registradas como baseline (não corrigir ainda).

- [ ] **Step 4: Commit (só docs de spec/plano)**

```bash
git add docs/superpowers/specs/2026-12-11-mobile-premium-design.md docs/superpowers/plans/2026-12-11-mobile-premium.md
git commit -m "docs: design e plano da reformulação mobile premium (abordagem A)"
```

### Task 2: Markup do drawer em `index.html`

**Files:**
- Modify: `index.html:7,11-14`

**Interfaces:**
- Produces: `#menuBtn` (hambúrguer), `#navBackdrop`, `#navClose` (botão fechar dentro do drawer), `#nav` com `aria-label="Navegação principal"`.

- [ ] **Step 1: Editar o header**

Substituir a linha 7 por:

```html
<header><button type="button" id="menuBtn" class="menu-btn" aria-label="Abrir menu" aria-expanded="false" aria-controls="nav"><span aria-hidden="true">☰</span></button><img src="assets/logo-unique.png" alt="Unique Formas | Impressão 3D · Brindes · Personalizados" class="logo-header"><nav id="nav" aria-label="Navegação principal"></nav></header><div id="navBackdrop" class="nav-backdrop" aria-hidden="true"></div>
```

- [ ] **Step 2: Validar**

Abrir `localhost:8080` em 375px: hambúrguer visível à esquerda, logo ao lado; no desktop o botão fica oculto (CSS da Task 4).

### Task 3: JS mínimo do drawer + ícones em `app.js`

**Files:**
- Modify: `app.js:1904` (montagem do `#nav` em `render()`), `app.js:1972` (handler global de clique), adicionar helpers perto de `render()`.

**Interfaces:**
- Produces: `NAV_ICONS` (mapa chave→SVG inline), `abrirDrawer()`, `fecharDrawer()`, `drawerAberto()`; classe `nav-open` no `<body>`; `#navClose` com `aria-label="Fechar menu"`.
- Consumes (existente, não alterar): `TABS`, `MOD_MAP`, `tab`, `data-tab`, `#temaBtn`, `[data-logout]`.

- [ ] **Step 1: Adicionar o mapa de ícones e os helpers antes de `render()`**

```js
const NAV_ICONS={
  painel:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>',
  clientes:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M3 20c1.5-3.5 4-5 6-5s4.5 1.5 6 5"/><path d="M16 5.5a3.5 3.5 0 0 1 0 5.6M17.5 15.2c2 .6 3 2 3.5 4.8"/></svg>',
  produtos:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z"/><path d="M12 12l8-4.5M12 12L4 7.5M12 12v9"/></svg>',
  vendas:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 7h13v9H3zM16 10h4l1 3v3h-5"/><circle cx="7" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/></svg>',
  consignados:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 8l8-4 8 4v8l-8 4-8-4V8z"/><path d="M4 8l8 4 8-4M12 12v8"/></svg>',
  estoque:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 8l9-5 9 5v8l-9 5-9-5V8z"/><path d="M3 8l9 5 9-5M12 13v8"/></svg>',
  simulador:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M8 7h8M8 12h.01M12 12h.01M16 12h.01M8 16h.01M12 16h.01M16 16h.01"/></svg>',
  usuarios:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>',
  config:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19 12a7 7 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 0 0-2-1.2L14 3h-4l-.5 2.6a7 7 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6A7 7 0 0 0 5 12c0 .4 0 .8.1 1.2l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 2 1.2L10 21h4l.5-2.6a7 7 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.07-.4.1-.8.1-1.2z"/></svg>'
};
function drawerAberto(){return document.body.classList.contains('nav-open')}
function abrirDrawer(){document.body.classList.add('nav-open');const b=document.getElementById('menuBtn');if(b)b.setAttribute('aria-expanded','true');const c=document.getElementById('navClose');if(c)c.focus();}
function fecharDrawer(voltarFoco){document.body.classList.remove('nav-open');const b=document.getElementById('menuBtn');if(b)b.setAttribute('aria-expanded','false');if(voltarFoco&&b)b.focus();}
```

- [ ] **Step 2: Montar o `#nav` com ícone (oculto no desktop via CSS) + cabeçalho/rodapé do drawer**

Em `render()` (`app.js:1904`), trocar a montagem por:

```js
document.getElementById('nav').innerHTML=
 '<div class="nav-drawer-head"><img src="assets/logo-unique.png" alt="" class="logo-drawer"><button type="button" id="navClose" class="nav-close" aria-label="Fechar menu">✕</button></div>'
 +'<div class="nav-items">'
 +tabsFiltrados.map(([k,[n]])=>`<button class="${k==tab?'on':''}" data-tab="${k}"><span class="nav-ico" aria-hidden="true">${NAV_ICONS[k]||''}</span><span>${n}</span></button>`).join('')
 +'</div>'
 +'<div class="nav-drawer-foot"><button id="temaBtn" title="Alternar tema" aria-label="Alternar tema">'+(tema==='dark'?'☀️ Alternar para claro':'🌙 Alternar para escuro')+'</button><button data-logout="1">Sair</button></div>';
fecharDrawer(false);
```

Nota: no desktop o CSS esconde `.nav-drawer-head`, `.nav-drawer-foot` (tema/sair ficam no fluxo atual?) — **decisão obrigatória ao implementar:** para não duplicar tema/sair no desktop, o rodapé do drawer deve ficar **visível somente no drawer** e o desktop mantém `#temaBtn`/`Sair`; como o markup é único, esconder `.nav-drawer-foot` no desktop e manter um par desktop separado **somente se** necessário. Se duplicar IDs (`#temaBtn`) for problema, usar classes: botões de tema/sair com classe `nav-tema`/`nav-sair` e o handler por classe em vez de ID. **Preferir classes** para evitar IDs duplicados: trocar `t.id=='temaBtn'` por `t.closest('.nav-tema')` no handler da Task 3 Step 3.

- [ ] **Step 3: Plugar abrir/fechar no handler global e no teclado**

No listener de clique existente (`app.js:1972`), antes/depois das verificações atuais:

```js
if(t.id=='menuBtn'){drawerAberto()?fecharDrawer(true):abrirDrawer();return}
if(t.id=='navClose'||t.id=='navBackdrop'){fecharDrawer(true);return}
if(t.closest&&t.closest('.nav-tema')){toggleTema();return}
if(t.closest&&t.closest('[data-tab]')){fecharDrawer(false); /* segue o fluxo existente de troca de aba */ }
```

Manter as verificações atuais de `temaBtn`/`data-logout` apenas se os IDs forem mantidos (ver nota do Step 2 — preferir classes e remover a checagem por ID).

Adicionar listener de teclado (perto do listener de clique):

```js
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&drawerAberto())fecharDrawer(true);});
```

Garantir que `render()` chame `fecharDrawer(false)` ao final da troca de aba (Step 2 já chama após montar o nav).

- [ ] **Step 4: Validar sintaxe**

Run: `node --check app.js`
Expected: sem saída (sucesso).

### Task 4: CSS do drawer e do cabeçalho adaptativo

**Files:**
- Modify: `style.css` — header/`nav` base (`style.css:128-181`), novo bloco do drawer, ajustes no `@media (max-width:760px)` (`style.css:1248+`) e no tablet (`style.css:1692+`).

**Interfaces:**
- Consumes: markup da Task 2/3 (`.menu-btn`, `.nav-backdrop`, `.nav-drawer-head`, `.nav-items`, `.nav-drawer-foot`, `.nav-ico`, `body.nav-open`).
- Produces: drawer funcional ≤1024px; desktop inalterado.

- [ ] **Step 1: Base (desktop) — esconder só-mobile, ícones ocultos**

```css
.menu-btn,.nav-backdrop,.nav-drawer-head{display:none}
.nav-ico{display:none}
#nav{display:flex;align-items:center;gap:var(--space-xs)}
.nav-items{display:contents}
.nav-drawer-foot{display:contents}
```

Atenção: `#temaBtn`/`Sair` do rodapé aparecem no desktop via `display:contents` (os botões participam do fluxo horizontal). Se o item 23 da Task 3 usou classes, estilizar `.nav-tema`/`.nav-sair` como botões de nav.

- [ ] **Step 2: Drawer ≤1024px**

Adicionar após o bloco tablet existente (não duplicar `@media`, reutilizar/estender):

```css
@media (max-width:1024px){
  .menu-btn{display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;min-width:44px;background:none;border:0;color:var(--header-text);font-size:22px;cursor:pointer;border-radius:var(--radius);-webkit-tap-highlight-color:transparent}
  .menu-btn:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
  header{justify-content:flex-start;padding:10px calc(12px + env(safe-area-inset-right,0px)) 10px calc(12px + env(safe-area-inset-left,0px));gap:10px}
  .logo-header{height:28px;max-width:44vw;object-fit:contain}
  #nav{position:fixed;top:0;left:0;height:100dvh;width:min(300px,85vw);background:var(--surface);color:var(--text);flex-direction:column;align-items:stretch;gap:0;padding:calc(12px + env(safe-area-inset-top,0px)) 12px calc(12px + env(safe-area-inset-bottom,0px));transform:translateX(-105%);transition:transform .22s ease;visibility:hidden;z-index:80;box-shadow:8px 0 24px rgba(0,0,0,.25);overflow-y:auto;-webkit-overflow-scrolling:touch}
  body.nav-open #nav{transform:translateX(0);visibility:visible}
  .nav-drawer-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding-bottom:12px;border-bottom:1px solid var(--border);margin-bottom:8px}
  .logo-drawer{height:30px;width:auto;max-width:60vw;object-fit:contain}
  .nav-close{width:44px;height:44px;min-width:44px;background:none;border:0;color:var(--text);font-size:18px;cursor:pointer;border-radius:var(--radius)}
  .nav-close:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
  .nav-items{display:flex;flex-direction:column;gap:2px}
  #nav .nav-items button{display:flex;align-items:center;gap:12px;width:100%;min-height:48px;padding:10px 12px;text-align:left;color:var(--text);border:0;border-bottom:0;border-left:4px solid transparent;border-radius:var(--radius);font-size:var(--fs-base)}
  #nav .nav-items button.on{background:var(--bg-aviso);border-left-color:var(--accent);color:var(--text);font-weight:700}
  .nav-ico{display:inline-flex;flex:none;width:22px;height:22px;color:var(--muted)}
  .nav-ico svg{width:22px;height:22px}
  #nav .nav-items button.on .nav-ico{color:var(--accent)}
  .nav-drawer-foot{display:flex;gap:8px;margin-top:auto;padding-top:16px;border-top:1px solid var(--border)}
  .nav-drawer-foot button{flex:1;min-height:44px;background:var(--card-bg);border:1px solid var(--border);border-radius:var(--radius);color:var(--text);font:inherit;font-weight:600;cursor:pointer}
  .nav-backdrop{display:block;position:fixed;inset:0;background:var(--overlay);opacity:0;pointer-events:none;transition:opacity .22s ease;z-index:70}
  body.nav-open .nav-backdrop{opacity:1;pointer-events:auto}
  body.nav-open{overflow:hidden}
}
@media (prefers-reduced-motion:reduce){#nav,.nav-backdrop{transition:none}}
```

- [ ] **Step 3: Simplificar o nav mobile antigo**

No `@media (max-width:760px)` atual, remover/neutralizar as regras de `#nav{overflow-x:auto}` e `nav button{...}` que conflitam com o drawer (manter apenas o que não conflita). O drawer prevalece em ≤1024px.

- [ ] **Step 4: Validar no navegador**

Em 375px: hambúrguer abre o drawer; backdrop/X/Esc/seleção fecham; aba ativa destacada; em 1280px o menu horizontal volta e o hambúrguer some.

### Task 5: Correções de overflow por componente

**Files:**
- Modify: `style.css` (blocos mobile/tablet existentes; não criar um segundo `@media (max-width:760px)` desnecessário — consolidar no existente).

**Interfaces:**
- Consumes: classes existentes (`.pn`, `.fbar #fq`, `.row input`, `.sres`, `.wrap.pt`, `.pfg`, `.mbox`/`.pfbox`, `.kpis2`, `.grid`).

- [ ] **Step 1: Larguras fixas → flexíveis no mobile**

```css
@media (max-width:760px){
  .pn{width:auto;max-width:100%}
  .fbar #fq{min-width:0}
  .row input{width:100%;min-width:0}
  .sres{max-width:calc(100vw - 24px)}
  .wrap.pt{overflow-x:auto}
  table.pt{min-width:0}
}
```

- [ ] **Step 2: Modais com dvh + safe areas**

```css
@media (max-width:760px){
  .modal{padding:calc(8px + env(safe-area-inset-top,0px)) calc(8px + env(safe-area-inset-right,0px)) calc(8px + env(safe-area-inset-bottom,0px)) calc(8px + env(safe-area-inset-left,0px))}
  .mbox{max-height:100dvh}
  .pfbox{max-height:100dvh}
}
```

- [ ] **Step 3: Validar ausência de scroll-x da página**

Rodar a auditoria da Task 1 nos viewports; `scrollWidth - clientWidth <= 1` em todos.

### Task 6: Validação completa (screenshots + smoke) e commit local

**Files:**
- Test: `local-tests/tests/mobile-audit.spec.ts`, `local-tests/tests/smoke.spec.ts`

- [ ] **Step 1: Screenshots finais em todos os viewports**

Run: `cd local-tests && SMOKE_USER=admin SMOKE_PASS=password npx playwright test tests/mobile-audit.spec.ts --reporter=list`
Expected: 320/360/375/390/414/430/tablet/desktop sem scroll-x da página; drawer abre/fecha em mobile/tablet (adicionar asserts no spec: `#menuBtn` visível ≤1024px, clique abre `body.nav-open`, Esc fecha).

- [ ] **Step 2: Smoke obrigatório**

Run: `cd local-tests && SMOKE_USER=admin SMOKE_PASS=password npx playwright test tests/smoke.spec.ts --reporter=list`
Expected: **5 passed**. Se falhar: diagnosticar/corrigir/repetir — não recomendar publicação.

- [ ] **Step 3: Commit local (sem push na master)**

```bash
git add index.html app.js style.css
git commit -m "feat(mobile): drawer de navegacao e correcoes responsivas premium"
git push origin feat/mobile-premium
```

- [ ] **Step 4: Handoff**

Apresentar resumo (componentes alterados, screenshots, smoke) e pedir teste do usuário em `localhost:8080`. Deploy somente após “pode subir” explícito. Atualizar `CONTINUITY.md` ao concluir.

## Self-Review

- **Cobertura da spec:** navegação adaptativa (Tasks 2–4), ícones/destaque/fechamentos/foco/safe areas/reduced-motion (Tasks 3–4), correções por componente (Task 5), validação em 320–430/tablet/desktop com Playwright (Tasks 1 e 6). Sem submenu (módulos atuais são folhas — registrado na spec).
- **Restrições respeitadas:** nenhum toque em `api.php`/banco/permissões/auth/rotas; contratos `data-tab`/`data-l` preservados.
- **Riscos:** IDs duplicados de tema/sair (mitigado preferindo classes — Task 3 Step 2); conflito do CSS mobile antigo do `#nav` (Task 4 Step 3); foco preso no drawer (Esc devolve foco — Task 3).
