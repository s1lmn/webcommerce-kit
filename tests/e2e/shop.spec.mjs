import {test, expect} from '@playwright/test';
import {captureContract, localOnly, login, shot, url} from '../browser.mjs';

test.beforeEach(async ({page}) => { await localOnly(page); });

async function clearCart(page) {
  await page.goto('/cart/');
  const removal = page.locator('a.remove').first();
  if (await removal.count()) {
    await removal.click();
    await expect(page.locator('a.remove')).toHaveCount(0);
  }
}

test('guest: native catalog, store API and narrow view', async ({page}) => {
  await page.goto('/');
  await expect(page.locator('.nord-hero')).toContainText('Оборудование для офиса');
  await expect(page.locator('li.product')).toHaveCount(3);
  await expect(page.locator('li.product').first().locator('.price')).toContainText(/12\s*800/);
  await page.setViewportSize({width:1440,height:1130});
  await shot(page,'01-store');
  await page.getByRole('link',{name:'Каталог',exact:true}).click();
  await expect(page.locator('li.product').first()).toBeVisible();
  await page.setViewportSize({width:375,height:825});
  for (const path of ['/','/shop/','/product/nord-001/','/product/nord-191/','/cart/']) {
    await page.goto(path);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1),path).toBeTruthy();
  }
  await page.goto('/product/nord-001/');
  await expect(page.locator('.summary .price')).toContainText(/12\s*800/);
  await expect(page.locator('.wck-contract')).toHaveCount(0);
  const response = await page.request.get('/wp-json/wc/store/v1/products?sku=NORD-001');
  expect(response.ok()).toBeTruthy();
  expect((await response.json())[0].prices.price).toBe('12800');
});

test('SKU search by keyboard, category navigation and quick order on mobile',async ({page})=>{
  await page.setViewportSize({width:375,height:825});
  await page.goto('/');
  await expect(page.locator('.nord-quick tbody tr')).toHaveCount(6);
  await page.getByRole('link',{name:'Мониторы',exact:true}).click();
  await expect(page.locator('li.product').first()).toContainText('Монитор');
  const input=page.getByRole('searchbox',{name:'Название или артикул товара'});
  await input.fill('nord-001');
  await input.press('Enter');
  await expect(page).toHaveURL(/\/product\/nord-001\//);
  await page.locator('.nord-mark').click();
  const row=page.locator('.nord-quick tbody tr').first();
  await row.getByLabel('Количество NORD-004').fill('2');
  await row.getByRole('button',{name:'В корзину'}).click();
  await expect(page.locator('.cart_item')).toContainText('Монитор Эфир');
  await expect(page.locator('.cart_item input.qty')).toHaveValue('2');
});

test('studio buyer: price, real variation choice, minimum at checkout', async ({page}) => {
  await login(page,'buyer-01');
  await clearCart(page);
  await page.goto('/');
  await expect(page.locator('li.product').first().locator('.nord-min')).toContainText('От 2 шт.');
  await expect(page.locator('li.product').first().locator('a.add_to_cart_button')).toHaveAttribute('data-quantity','2');
  await page.goto('/product/nord-001/');
  await expect(page.locator('.summary .price')).toContainText(/11\s*520/);
  await expect(page.locator('.wck-contract')).toContainText(/от 2 шт/);
  await page.locator('.single_add_to_cart_button').click();
  await page.goto('/checkout/');
  await expect(page.locator('body')).toContainText('минимальная партия 2 шт.');
  await expect(page.locator('form.checkout')).toHaveCount(0);
  await clearCart(page);
  await page.goto('/product/nord-191/');
  const dropdown = page.locator('select[name=attribute_finish]');
  await expect(dropdown).toBeVisible();
  await dropdown.selectOption({label:'Графит'});
  await expect(page.locator('input.variation_id')).not.toHaveValue('0');
  await expect(page.locator('.single_add_to_cart_button')).toBeEnabled();
});

test('office: forged browser amounts ignored, quote committed only once', async ({page}) => {
  await login(page,'buyer-11');
  await clearCart(page);
  await page.goto('/product/nord-001/');
  await expect(page.locator('.summary .price')).toContainText(/10\s*400/);
  await expect(page.locator('.wck-contract')).toContainText('от 3 шт.');
  await page.locator('.summary input.qty').fill('3');
  await captureContract(page);
  await page.locator('.summary form.cart').evaluate(form => {
    for (const key of ['price','total','line_total']) {
      const field = document.createElement('input');
      field.type = 'hidden'; field.name = key; field.value = '1'; form.append(field);
    }
  });
  await page.locator('.single_add_to_cart_button').click();
  await page.goto('/cart/');
  await expect(page.locator('.order-total')).toContainText(/31\s*200/);
  const form = page.locator('.wck-quote');
  const fields = await form.evaluate(node=>Object.fromEntries(new FormData(node)));
  const bad = await page.request.post(url + '/cart/', {form:{...fields,wck_quote_nonce:'invalid'},maxRedirects:0});
  expect(bad.status()).toBe(403);
  await form.getByRole('button',{name:'Запросить КП'}).click();
  await expect(page.locator('body')).toContainText('Запрос КП №');
  const first = (await page.locator('body').innerText()).match(/Запрос КП №(\d+)/)[1];
  const replay = await page.request.post('/cart/', {form:{...fields,total:'1',price:'0.01'}});
  expect(await replay.text()).toContain('Запрос КП №'+first);
  await page.goto('/myaccount/view-order/'+first+'/');
  await expect(page.locator('.woocommerce-order-details')).toContainText(/31\s*200/);
  await page.goto('/cart/');
  await page.locator('a.remove').first().click();
  await expect(page.locator('.wck-quote')).toHaveCount(0);
});
