/** Capture only pre-authenticated demo windows; login screens and passwords never enter a frame. */
import {chromium} from 'playwright';
import {expect} from '@playwright/test';
import fs from 'node:fs';
import {admin, captureContract, command, localOnly, login, url, view} from './browser.mjs';

if (url!=='http://127.0.0.1:8505') throw Error('Local source only');
const out='.demo/film';
const viewport={width:1440,height:1000};
const options={baseURL:url,viewport,locale:'ru-RU',serviceWorkers:'block'};
const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH||undefined});
const hold=(page, ms)=>page.waitForTimeout(ms); // intentional reading time in the video
const scroll=async (page,y)=>{
  await page.evaluate(top=>scrollTo({top,behavior:'smooth'}),y);
  await hold(page,1250);
};
const record=async (name,user,steps)=>{
  const auth=await browser.newContext(options);
  const unrecorded=await auth.newPage();
  await localOnly(unrecorded);
  await login(unrecorded,user);
  if (user!==admin) {
    await unrecorded.goto('/cart/');
    if (await unrecorded.locator('a.remove').count()) {
      await unrecorded.locator('a.remove').first().click();
      await expect(unrecorded.locator('a.remove')).toHaveCount(0);
    }
  }
  if (user==='buyer-11') {
    await unrecorded.goto('/product/nord-001/');
    await unrecorded.locator('.summary input.qty').fill('3');
    await captureContract(unrecorded);
  }
  const storageState=await auth.storageState();
  await auth.close();
  const context=await browser.newContext({...options,storageState,recordVideo:{dir:out,size:viewport}});
  const p=await context.newPage();
  await localOnly(p);
  const video=p.video();
  try {
    await steps(p);
    await hold(p,1400);
  } finally {
    await context.close();
    await video.saveAs(out+'/'+name+'.webm');
    await video.delete();
  }
};
try {
  await record('import',admin,async p=>{
    await view(p);
    await hold(p,2200);
    await p.locator('.wck nav a[href*="wck-import"]').click();
    await hold(p,1200);
    await command(p,'preview').locator('input[type=file]').setInputFiles('demo/feeds/update-20.csv');
    await hold(p,1500);
    await command(p,'preview').locator('button').click();
    await expect(p.locator('.wck-progress')).toHaveAttribute('data-status','preview');
    await hold(p,1700);
    await scroll(p,310);
    await command(p,'start').locator('button').click();
    await expect(p.locator('.wck-progress')).toHaveAttribute('data-status','done',{timeout:45000});
    await expect(p.locator('.wck-progress')).toContainText('20 / 20');
  });
  await record('store','buyer-11',async p=>{
    await p.goto('/');
    await hold(p,1600);
    await scroll(p,290);
    await p.locator('a[href*="/product/nord-001/"]').first().click();
    await expect(p.locator('.summary .price')).toContainText(/10\s*400/);
    await hold(p,2000);
    await p.locator('.summary input.qty').fill('3');
    await hold(p,1100);
    await p.locator('.single_add_to_cart_button').click();
    await hold(p,1500);
    await p.locator('.nord-cart').click();
    await expect(p.locator('.order-total')).toContainText(/31\s*200/);
    await hold(p,1800);
    await scroll(p,600);
    await hold(p,1000);
    await p.locator('.wck-quote button').click();
    await expect(p.locator('body')).toContainText('Запрос КП №');
  });
  await record('audit',admin,async p=>{
    p.on('dialog',d=>d.accept());
    await view(p,'-audit');
    await hold(p,1700);
    await scroll(p,420);
    await command(p,'dry').locator('select').selectOption('medium');
    await hold(p,900);
    await command(p,'dry').locator('button').click();
    await command(p,'apply').waitFor();
    await scroll(p,420);
    await hold(p,1000);
    await command(p,'apply').locator('button').click();
    await command(p,'reset').waitFor();
    await scroll(p,420);
    await hold(p,1000);
    await command(p,'reset').locator('button').click();
    await expect(command(p,'reset')).toHaveCount(0);
  });
  const summary=JSON.parse(fs.readFileSync('docs/restore.json'));
  const bench=JSON.parse(fs.readFileSync('docs/benchmark.json'));
  if (!summary.counts_match || !summary.media_digests_match || summary.old_url_in_sample || !summary.serialized_urls_replaced) throw Error('Unverified restoration');
  const page=await browser.newPage({viewport});
  const before=bench.before.medians;
  const after=bench.after.medians;
  const n=new Intl.NumberFormat('ru-RU');
  const data=[
    ['Товары','products'],['Вариации','variations'],['Заказы','orders'],['Медиа','media']
  ].map(([title,key])=>'<div><span>'+title+'</span><b>'+summary.before[key]+' → '+summary.after[key]+'</b></div>').join('');
  await page.setContent('<!DOCTYPE html><html lang="ru"><meta charset="UTF-8"><style>body{font:25px system-ui;background:#fcfaf4;margin:0;color:#192f54;padding:75px 86px}header{font-size:24px;letter-spacing:2px;font-weight:600;color:#16488d}h1{font-size:61px;margin:28px 0;letter-spacing:-2px}section{display:grid;gap:18px;grid-template-columns:repeat(4,1fr)}section div{background:white;border:1px solid #cadfd8;padding:30px;border-radius:2px}span{display:block;color:#46625e;font-size:23px}b{font-size:36px;line-height:2}h2{font-size:35px;margin:42px 0 13px}p{margin:12px 0 22px}footer{margin-top:42px;background:#183664;color:white;padding:30px 35px;border-radius:2px;line-height:1.6;font-size:24px}strong{color:#ffca88}</style><header>WEBCOMMERCE KIT / ОТЧЁТ ПРИЁМКИ</header><h1>Восстановление на втором стенде</h1><section>'+data+'</section><h2>Перенос с 127.0.0.1:8505 на :8506</h2><p>✓ Хеши файлов совпадают. Сериализованные ссылки обновлены.</p><p>✓ В выборке не найдено ссылок на старый адрес.</p><footer><strong>До и после настройки миниатюр</strong> · медиана пяти загрузок<br>Главная: '+n.format(before.page_bytes)+' → '+n.format(after.page_bytes)+' байт. Изображение: '+n.format(before.image_bytes)+' → '+n.format(after.image_bytes)+' байт.</footer></html>');
  await page.screenshot({path:out+'/proof.png'});
} finally {await browser.close();}
