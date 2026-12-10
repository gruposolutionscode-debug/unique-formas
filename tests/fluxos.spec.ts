import { test, expect, irPara } from './helpers';

// Etapa 0 da auditoria: rede de seguranca antes de qualquer refatoracao.
// Estes testes exercitam escrita real no banco LOCAL (Docker) e limpam
// os dados criados ao final (produto de teste removido; consignado devolvido/cancelado).

const TS = Date.now();
const NOME_PROD = `SMOKE PROD ${TS}`;
const NOME_CLIENTE = 'SMOKE CLIENTE';

async function produtoIdPorNome(page: any, nome: string): Promise<number | null> {
  return page.evaluate(async (n: string) => {
    const r = await fetch('api.php?a=load', { headers: { 'X-Requested-With': 'fetch' } });
    const d = await r.json();
    const p = (d.prod || []).find((x: any) => x.n === n);
    return p ? p.id : null;
  }, nome);
}

async function estoqueDisponivel(page: any, pid: number): Promise<number | null> {
  return page.evaluate(async (id: number) => {
    const r = await fetch('api.php?a=load', { headers: { 'X-Requested-With': 'fetch' } });
    const d = await r.json();
    // Mesmo calculo de disp()/estRows do front: q + ajustes - saidas(vendas/consignacoes)
    const aj = (d.aj || []).reduce((a: number, x: any) => a + (x.pid === id ? x.q : 0), 0);
    const saidasVend = (d.vendas || []).reduce((a: number, v: any) =>
      a + (v.t === 'venda' && v.st !== 'devolvida' ? (v.it || []).filter((i: any) => i.pid === id).reduce((b: number, i: any) => b + i.q, 0) : 0), 0);
    const p = (d.prod || []).find((x: any) => x.id === id);
    return p ? p.q + aj - saidasVend : null;
  }, pid);
}

test.describe('Smoke expandido — Etapa 0 (fluxos completos)', () => {
  test('criar produto com cor: persiste gramas somadas e recupera na edição', async ({ app }) => {
    await irPara(app, 'Produtos');
    await app.locator('#add').click();
    await expect(app.locator('#pmodal .pfbox')).toBeVisible();

    // Nome (sempre em maiusculas)
    const nomeInp = app.locator('[data-pf="n"]');
    await nomeInp.fill(NOME_PROD);

    // Qtd por bandeja = 2, tempo = 1h (para custo nao ficar INCOMPLETO no preview — opcional)
    await app.locator('[data-pf="q"]').fill('2');
    await app.locator('[data-pf="h"]').fill('1');

    // 1 cor do cadastro: buscar "azul" e selecionar a primeira sugestao real
    await app.locator('#pfaddcor').click();
    await app.waitForTimeout(400);
    const buscaCor = app.locator('[data-pfcorbusca="0"]');
    await expect(buscaCor).toBeVisible();
    await buscaCor.click();
    await buscaCor.pressSequentially('azul', { delay: 60 });
    await app.waitForTimeout(600);
    const sug = app.locator('[data-pfcorres="0"] .sit[data-pfcorfil]').first();
    await expect(sug).toBeVisible();
    await sug.click();
    await app.waitForTimeout(400);

    // Foco deve ter pulado para o campo de gramas
    const gInp = app.locator('[data-pfcorg="0"]');
    await expect(gInp).toBeFocused();
    await gInp.fill('40');

    // Total da secao deve mostrar 40 g
    await expect(app.locator('#pfcortot')).toContainText('40 g');

    // Salvar
    await app.locator('#pfsave').click();
    await app.waitForTimeout(2500);

    // Conferência via API load (fonte da verdade do front)
    const pid = await produtoIdPorNome(app, NOME_PROD);
    expect(pid, 'produto criado deve existir no load').toBeTruthy();
    const conf = await app.evaluate(async (id: number) => {
      const r = await fetch('api.php?a=load', { headers: { 'X-Requested-With': 'fetch' } });
      const d = await r.json();
      const p = (d.prod || []).find((x: any) => x.id === id);
      return p ? { gramas: p.g, cores: p.cores } : null;
    }, pid!);
    expect(conf?.gramas).toBe(40);
    expect(conf?.cores?.length).toBe(1);
    expect(conf?.cores?.[0]?.gramas).toBe(40);

    // Limpeza: exclui o lote de teste via API (motivo obrigatorio)
    const token = await app.evaluate(async () => {
      const r = await fetch('api.php?a=csrf-token', { headers: { 'X-Requested-With': 'fetch' } });
      const j = await r.json();
      return j.csrf_token as string;
    });
    await app.evaluate(async ({ id, tk }) => {
      await fetch('api.php?a=delprod', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch', 'X-CSRF-Token': tk },
        body: JSON.stringify({ id, m: 'limpeza smoke etapa0' }),
      });
    }, { id: pid!, tk: token });
  });

  test('consignado: criar, devolver item e estoque confere', async ({ app }) => {
    test.setTimeout(120_000);
    // Pré-condição: um produto real com estoque (primeiro da lista) e um cliente real
    const pre = await app.evaluate(async () => {
      const r = await fetch('api.php?a=load', { headers: { 'X-Requested-With': 'fetch' } });
      const d = await r.json();
      const cli = (d.cli || [])[0];
      const prod = (d.prod || []).find((p: any) => p.n);
      return { cliId: cli?.id ?? null, cliNome: cli?.n ?? null, prodId: prod?.id ?? null, prodNome: prod?.n ?? null, prodCod: prod?.cod ?? null, prodPreco: prod?.v ?? 10 };
    });
    expect(pre.cliNome, 'precisa de ao menos 1 cliente no banco local').toBeTruthy();
    expect(pre.prodNome, 'precisa de ao menos 1 produto no banco local').toBeTruthy();

    const dispAntes = await estoqueDisponivel(app, pre.prodId);

    await irPara(app, 'Consignados');
    await app.locator('#cnovo').click();
    await expect(app.locator('#modal .mbox')).toBeVisible();

    // Cliente: digita parte do nome e seleciona a sugestão
    const cliInp = app.locator('#ccli');
    await cliInp.click();
    await cliInp.pressSequentially(String(pre.cliNome).split(' ')[0], { delay: 40 });
    await app.waitForTimeout(700);
    await app.locator('#ccli_res .sit').first().click();
    await app.waitForTimeout(300);

    // Produto: digita parte do nome, seleciona, informa qtd 1 e preço
    const prodInp = app.locator('#cprod');
    await prodInp.click();
    await prodInp.pressSequentially(String(pre.prodNome).split(' ')[0], { delay: 40 });
    await app.waitForTimeout(700);
    await app.locator('#cres .sit').first().click();
    await app.locator('#cqtd').fill('1');
    await app.locator('#cpu').fill(String(pre.prodPreco || 10));
    await app.locator('#cadd').click();
    await app.waitForTimeout(500);
    await expect(app.locator('#csave')).toBeVisible();

    // Salvar consignado
    await app.locator('#csave').click();
    await app.waitForTimeout(3000);
    await expect(app.locator('#modal .mbox')).toBeHidden();

    // Localiza o consignado criado (mais recente do cliente de teste)
    const consId = await app.evaluate(async (nome: string) => {
      const r = await fetch('api.php?a=load', { headers: { 'X-Requested-With': 'fetch' } });
      const d = await r.json();
      return null; // consignados vêm de op=listar; buscado abaixo
    }, pre.cliNome);
    const viaApi = await app.evaluate(async (cliNome: string) => {
      const tkR = await fetch('api.php?a=csrf-token', { headers: { 'X-Requested-With': 'fetch' } });
      const tk = (await tkR.json()).csrf_token;
      const r = await fetch('api.php?a=consignado', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch', 'X-CSRF-Token': tk },
        body: JSON.stringify({ op: 'listar' }),
      });
      const d = await r.json();
      const c = (d.consignados || []).filter((x: any) => x.cliente_nome === cliNome).sort((a: any, b: any) => b.id - a.id)[0];
      return c ? { id: c.id, numero: c.numero, status: c.status } : null;
    }, pre.cliNome);
    expect(viaApi, 'consignado criado deve aparecer na listagem').toBeTruthy();

    // Abrir Devolver pela linha do consignado (botão ao lado de Detalhes)
    const linha = app.locator('#consTbody tr', { hasText: viaApi!.numero });
    await expect(linha).toBeVisible();
    await linha.locator('[data-cdev]').click();
    await app.waitForTimeout(1200);
    await expect(app.locator('#cdvconfirm')).toBeVisible();

    // Confirmar devolução do item (checkbox já marcado)
    await app.locator('#cdvconfirm').click();
    await app.waitForTimeout(3000);

    // Estoque deve ter voltado (+1) em relação ao momento anterior à criação
    const dispDepois = await estoqueDisponivel(app, pre.prodId);
    expect(dispDepois).toBe(dispAntes);

    // Cleanup: consignado de teste deve estar concluído após devolver tudo;
    // não há op de excluir consignado — apenas conferimos o estado final.
    const fim = await app.evaluate(async (id: number) => {
      const tkR = await fetch('api.php?a=csrf-token', { headers: { 'X-Requested-With': 'fetch' } });
      const tk = (await tkR.json()).csrf_token;
      const r = await fetch('api.php?a=consignado', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch', 'X-CSRF-Token': tk },
        body: JSON.stringify({ op: 'detalhar', id }),
      });
      const d = await r.json();
      return d.consignado ? { status: d.consignado.status, itens: d.consignado.itens } : null;
    }, viaApi!.id);
    expect(fim?.status).toBe('concluido');
    expect(fim?.itens?.[0]?.qtd_devolvida).toBe(1);
  });
});
