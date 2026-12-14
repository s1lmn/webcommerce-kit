import {test, expect} from '@playwright/test';
import {admin, command, localOnly, login, shot, view} from '../browser.mjs';

test.beforeEach(async ({page}) => { await localOnly(page); });

test('admin workspace, responsive UI, preview, asynchronous upload and export', async ({page})=>{
  await login(page,admin);
  await view(page);
  await expect(page.locator('.wck-metrics')).toContainText('200');
  await shot(page,'02-overview');
  await view(page,'-import');
  await command(page,'preview').locator('[type=file]').setInputFiles('demo/feeds/update-20.csv');
  await command(page,'preview').locator('button').click();
  await expect(page.locator('.wck-progress')).toHaveAttribute('data-status','preview');
  await expect(page.locator('.wck-progress')).toContainText('0 / 20');
  await shot(page,'03-preview');
  await command(page,'start').locator('button').click();
  await expect(page.locator('.wck-progress')).toHaveAttribute('data-status','done',{timeout:55_000});
  await expect(page.locator('.wck-progress')).toContainText('20 / 20');
  await command(page,'preview').locator('[type=file]').setInputFiles('demo/feeds/invalid.csv');
  await command(page,'preview').locator('button').click();
  await expect(page.locator('.wck table')).toContainText('variation_conflict');
  const [bad] = await Promise.all([page.waitForEvent('download'),command(page,'errors').locator('button').click()]);
  expect(bad.suggestedFilename()).toBe('errors.csv');
  await view(page,'-export');
  await page.locator('[name=skus]').fill('NORD-001,NORD-002');
  await page.locator('[name=format]').selectOption('yml');
  const [exported] = await Promise.all([page.waitForEvent('download'),command(page,'export').locator('button').click()]);
  expect(exported.suggestedFilename()).toBe('catalog.yml');
  await view(page,'-audit');
  await expect(page.locator('.wck')).toContainText('2048 px');
  await shot(page,'05-health');
  await page.setViewportSize({width:375,height:820});
  for (const slug of ['','-import','-export','-pricing','-connect','-audit','-logs']) {
    await view(page,slug);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),slug).toBeTruthy();
  }
});

test('viewer cannot stage imports or write settings', async ({page})=>{
  await login(page,'nord-viewer');
  await view(page);
  await expect(command(page,'settings')).toHaveCount(0);
  await view(page,'-import');
  await expect(command(page,'preview')).toHaveCount(0);
  const nonce = await page.evaluate(()=>window.wckSettings.nonce);
  const health = await page.request.get('/wp-json/webcommerce/v1/health',{headers:{'X-WP-Nonce':nonce}});
  expect(health.ok()).toBeTruthy();
  const response = await page.request.post('/wp-json/webcommerce/v1/imports/preview',{headers:{'X-WP-Nonce':nonce},data:{content:'invalid',format:'csv'}});
  expect(response.status()).toBe(403);
  const adminPost = await page.request.post('/wp-admin/admin-post.php',{form:{action:'wck_submit',command:'settings',_wpnonce:nonce}});
  expect(adminPost.status()).toBe(403);
});

test('two signed-off feeds: stale price is flagged, not written', async ({page}) => {
  test.setTimeout(155_000);
  await login(page);
  await view(page,'-import');
  const headers = {'X-WP-Nonce':await page.evaluate(()=>window.wckSettings.nonce)};
  const endpoint='/wp-json/webcommerce/v1/imports';
  const preview = async price => {
    const content = 'sku,name,price,stock,category\nNORD-004,Монитор Эфир 01,'+price+',21,Мониторы\n';
    const response = await page.request.post(endpoint+'/preview',{headers,data:{format:'csv',content}});
    expect(response.status()).toBe(201);
    const {job, sample} = await response.json();
    expect(job.failed).toBe(0);
    expect(sample[0].previous.stock).toBe(21);
    return {id:job.id, oldPrice:Number(sample[0].previous.price)};
  };
  const start = async (id, status) => {
    const response = await page.request.post(endpoint,{headers,data:{command:'start', id}});
    expect(response.status()).toBe(202);
    await expect.poll(async () => (await (await page.request.get(endpoint+'/'+id,{headers})).json()).status,
      {timeout:40_000,intervals:[1200,1800,2300]}).toBe(status);
  };
  const earlier = await preview(13777);
  const newer = await preview(13333);
  expect(newer.oldPrice).toBe(earlier.oldPrice);
  await start(newer.id,'done');
  await start(earlier.id,'partial');
  await page.goto('/wp-admin/admin.php?page=wck-import&run='+earlier.id);
  const row=page.locator('.wck tbody tr').filter({hasText:'NORD-004'});
  await expect(row).toContainText('stale_preview');
  await expect(row).toContainText(earlier.oldPrice+' → 13777');
  await shot(page,'06-stale-preview');
  const [file]=await Promise.all([page.waitForEvent('download'),command(page,'errors').locator('button').click()]);
  const {readFile} = await import('node:fs/promises');
  expect(await readFile(await file.path(),'utf8')).toMatch(/NORD-004.*stale_preview/);
  const reset = await preview(earlier.oldPrice);
  expect(reset.oldPrice).toBe(13333);
  await start(reset.id,'done');
});

test('operator: REST nonce, CSRF guard and malicious field rejected before storage', async ({page})=>{
  await login(page,'nord-operator');
  await view(page,'-import');
  const csrf = await page.request.post('/wp-admin/admin-post.php',{form:{action:'wck_submit',command:'preview',_wpnonce:'wrong'}});
  expect(csrf.status()).toBe(403);
  const content = 'sku,name,price,stock,category\nNORD-BAD,"<b>bad markup</b>",9,1,Свет\n';
  const api = '/wp-json/webcommerce/v1/imports/preview';
  const without = await page.request.post(api,{data:{content,format:'csv'}});
  expect([401,403]).toContain(without.status());
  const nonce = await page.evaluate(()=>window.wckSettings.nonce);
  const withNonce = await page.request.post(api,{headers:{'X-WP-Nonce':nonce},data:{content,format:'csv'}});
  expect(withNonce.status()).toBe(201);
  const {job,sample} = await withNonce.json();
  expect(job.failed).toBe(1);
  expect(sample[0].reason).toBe('invalid_text');
  await page.goto('/wp-admin/admin.php?page=wck-import&run='+job.id);
  await expect(page.locator('.wck')).not.toContainText('bad markup');
  const customerEdit = await page.request.post('/wp-admin/admin-post.php',{form:{action:'wck_submit',command:'assign',tier:'studio',customer:'1',_wpnonce:nonce}});
  expect(customerEdit.status()).toBe(403);
});

test('admin changes a B2B rule, deletes it and previews a second price list', async ({page})=>{
  await login(page);
  await view(page,'-pricing');
  const rule=command(page,'rule');
  await rule.locator('[name=sku]').fill('NORD-010');
  await rule.locator('[name=percent]').fill('7.5');
  await rule.locator('[name=minimum]').fill('4');
  await rule.locator('button').click();
  const row=page.locator('.wck tbody tr').filter({hasText:'NORD-010'});
  await expect(row).toContainText('7.50');
  const id=await row.locator('td').first().innerText();
  await command(page,'remove').locator('[name=rule_id]').fill(id);
  page.once('dialog', dialog => dialog.accept());
  await command(page,'remove').locator('button').click();
  await expect(row).toHaveCount(0);
  await view(page,'-import');
  await command(page,'preview').locator('[type=file]').setInputFiles('demo/feeds/sample.xml');
  await command(page,'preview').locator('button').click();
  await expect(page.locator('progress')).toHaveAttribute('max','3');
  await page.waitForFunction(()=>Boolean(window.wckSettings?.nonce));
  const id2=Number(new URL(page.url()).searchParams.get('run'));
  const headers = {'X-WP-Nonce':await page.evaluate(()=>window.wckSettings.nonce)};
  const endpoint='/wp-json/webcommerce/v1/imports';
  const start=await page.request.post(endpoint,{headers,data:{id:id2,command:'start'}});
  expect(start.status()).toBe(202);
  await expect.poll(async ()=> (await (await page.request.get(endpoint+'/'+id2,{headers})).json()).status,{timeout:35000,intervals:[1200,1800,2300]}).toBe('done');
  const erase=await page.request.post(endpoint,{headers,data:{id:id2,command:'erase'}});
  expect(erase.status()).toBe(202);
});
