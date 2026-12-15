// Test only the three static files. No running WordPress instance is necessary.
import {chromium, expect} from '@playwright/test';
const index = new URL('../public-demo/index.html', import.meta.url);
const assets = new Set(['index.html', 'app.js', 'style.css'].map(name => new URL(name, index).href));
const browser = await chromium.launch({executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined});
try {
  for (const width of [320, 375, 768, 1440]) {
    const page = await browser.newPage({viewport: {width, height: 900}, serviceWorkers: 'block'});
    page.setDefaultTimeout(4000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
    await page.route('**/*', route => {
      if (assets.has(route.request().url())) return route.continue();
      errors.push('Unexpected request: ' + route.request().url());
      return route.abort();
    });
    await page.goto(index.href);
    expect(await page.evaluate(() => document.styleSheets.length)).toBe(1);
    await expect(page.locator('input,form,textarea,iframe')).toHaveCount(0);
    const press = async id => {
      await expect(page.locator('#' + id)).toBeEnabled();
      await page.locator('#' + id).press('Enter');
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    };
    const has = (id, text) => expect(page.locator('#' + id)).toContainText(text);
    await press('preview');
    await press('sale');
    await expect(page.locator('#sale')).toHaveCount(0);
    await press('apply');
    await has('footnote', 'stale_preview');
    await has('sku-004', '20 шт.');
    await has('sku-004', '12 910');
    await has('sku-005', '5 510');
    await has('sku-006', '18 610');
    await press('refresh');
    await press('apply');
    await has('sku-004', '20 шт.');
    await has('sku-004', '13 210');
    await press('next');
    await has('total', '38 400');
    await expect(page.locator('#quote')).toBeDisabled();
    await press('office');
    await has('total', '31 200');
    await press('less');
    await expect(page.locator('#quote')).toBeDisabled();
    await press('studio');
    await has('total', '23 040');
    await press('quote');
    await has('status', 'Q-001');
    await press('more');
    await press('office');
    await press('quote');
    await has('status', 'Q-002');
    await press('quote');
    await has('status', 'Дубль не создан');
    await press('language');
    await has('status', 'No duplicate. Request Q-002');
    await has('total', '31,200');
    await press('guest');
    await expect(page.locator('#quote')).toBeDisabled();
    for (let i=3;i<18;i++) await press('more');
    await expect(page.locator('#more')).toBeDisabled();
    for (let i=18;i>1;i--) await press('less');
    await expect(page.locator('#less')).toBeDisabled();
    await press('catalog');
    await has('sheetTitle', '3 of 3');
    await press('again');
    await press('preview');
    await press('apply');
    await has('sku-004', '21 units');
    await has('sku-004', '13,210');
    await press('reset');
    await press('buyer');
    await press('office');
    await press('quote');
    await has('status', 'Q-001');
    await page.reload();
    await expect(page.locator('#preview')).toBeVisible();
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
    console.log('PASS ' + width + 'px: price feed, stale row, repair, 3 tiers, min/max, replay, reset, RU/EN, offline');
    await page.close();
  }
} finally {
  await browser.close();
}
