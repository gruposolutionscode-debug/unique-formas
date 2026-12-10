import { test as base, expect } from '@playwright/test';

// Credenciais do ambiente LOCAL (Docker). Use os placeholders do config.docker.php.
export const LOCAL_USER = process.env.SMOKE_USER || 'teste';
export const LOCAL_PASS = process.env.SMOKE_PASS || 'teste123';

// Fixture: aba autenticada, pronta para os testes
export const test = base.extend<{ app: Page }>({
  app: async ({ page }, use) => {
    await login(page);
    await use(page);
  },
});

export async function login(page: Page) {
  await page.goto('/');
  // Já logado? (sessão do navegador persiste por contexto; contexto novo = precisa logar)
  const nav = page.locator('#nav button');
  if (await nav.count() === 0) {
    await page.locator('#lusu').fill(LOCAL_USER);
    await page.locator('#lsenha').fill(LOCAL_PASS);
    await page.locator('.login-botao').click();
    await expect(page.locator('#nav button').first()).toBeVisible({ timeout: 15_000 });
  }
}

export async function irPara(page: Page, nomeAba: string) {
  await page.locator('#nav button', { hasText: nomeAba }).first().click();
  await page.waitForTimeout(600);
}

export { expect };
