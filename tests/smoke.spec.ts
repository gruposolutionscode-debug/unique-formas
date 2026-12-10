import { test, expect, irPara } from './helpers';

test.describe('Smoke — navegação e fluxos principais', () => {
  test('login carrega o painel com menu principal', async ({ app }) => {
    await expect(app.locator('#nav button', { hasText: 'Painel' })).toBeVisible();
    await expect(app.locator('#nav button', { hasText: 'Produtos' })).toBeVisible();
    await expect(app.locator('#nav button', { hasText: 'Consignados' })).toBeVisible();
  });

  test('aba Produtos lista a tabela de produtos', async ({ app }) => {
    await irPara(app, 'Produtos');
    await expect(app.locator('table.rt')).toBeVisible();
    // Pelo menos um produto real do banco local
    await expect(app.locator('table.rt tbody tr').first()).toBeVisible();
  });

  test('aba Estoque carrega sem erros de console', async ({ app }) => {
    const erros: string[] = [];
    app.on('pageerror', e => erros.push(e.message));
    await irPara(app, 'Estoque');
    await app.waitForTimeout(1500);
    expect(erros.filter(m => !/favicon|404/.test(m))).toEqual([]);
  });

  test('aba Consignados: busca por termo e limpeza de filtros', async ({ app }) => {
    await irPara(app, 'Consignados');
    const busca = app.locator('#cbusca');
    await expect(busca).toBeVisible();

    // Digitação contínua (não perde foco entre caracteres)
    await busca.click();
    await busca.pressSequentially('cons', { delay: 60 });
    await expect(busca).toBeFocused();
    await expect(busca).toHaveValue('cons');

    // Filtro de período: Ontem deve filtrar (0+ linhas, sem erro)
    await app.locator('#cperiodo').selectOption('ontem');
    await app.waitForTimeout(500);
    await expect(app.locator('#consTbody')).toBeVisible();

    // Limpar filtros: volta ao estado padrão
    await app.locator('#climpar').click();
    await app.waitForTimeout(500);
    await expect(busca).toHaveValue('');
    await expect(app.locator('#cstatus')).toHaveValue('');
    await expect(app.locator('#cperiodo')).toHaveValue('');
    await expect(app.locator('#cdataDe')).toHaveValue('');
    await expect(app.locator('#cdataAte')).toHaveValue('');
  });

  test('modal Novo produto abre e fecha sem erros', async ({ app }) => {
    await irPara(app, 'Produtos');
    await app.locator('#add').click();
    await expect(app.locator('#pmodal .pfbox')).toBeVisible();
    await expect(app.locator('#pfsave')).toBeVisible();
    // Seção de cores presente
    await expect(app.locator('#pfcoresec')).toBeVisible();
    await app.locator('#pfcancel').click();
    await expect(app.locator('#pmodal .pfbox')).toBeHidden();
  });
});
