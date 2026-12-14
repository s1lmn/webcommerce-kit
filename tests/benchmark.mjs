import {chromium} from 'playwright';
import {writeFileSync} from 'node:fs';
import {cpus, totalmem} from 'node:os';
import {localOnly, login, url, view, command} from './browser.mjs';

const browser = await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined});
const makePage = async () => {
  const page = await browser.newPage({baseURL:url,viewport:{width:1440,height:1080},deviceScaleFactor:1,serviceWorkers:'block'});
  await localOnly(page);
  return page;
};
const dashboard = await makePage();
dashboard.on('dialog',async d=>d.accept());
const measure = async () => {
  const page = await makePage();
  try {
    await page.goto('/',{waitUntil:'load'});
    await page.locator('li.product img').first().waitFor();
    await page.evaluate(()=>Promise.all([...document.querySelectorAll('li.product img')].map(image=>image.decode())));
    return await page.evaluate(()=>{
      const nav = performance.getEntriesByType('navigation')[0];
      const entries = [nav,...performance.getEntriesByType('resource')].filter(x=>x.name.startsWith(location.origin+'/'));
      const photo = document.querySelector('li.product img');
      const resource = entries.find(entry=>entry.name===photo.currentSrc);
      if (!resource) throw Error('No monitored image transfer');
      return {
        load_ms:Math.round(nav.loadEventEnd),
        page_bytes:entries.reduce((sum,entry)=>sum+entry.transferSize,0),
        html_bytes:nav.encodedBodySize,
        image_bytes:resource.encodedBodySize,
        file:photo.currentSrc.split('/').pop(),
        responsive:photo.hasAttribute('srcset')
      };
    });
  } finally {await page.close();}
};
const runs = async () => {
  await measure(); // Same warm-up for both modes. New browser context for every sample.
  const data = [];
  for(let i=0; i<5; i++) data.push(await measure());
  const medians = Object.fromEntries(['load_ms','page_bytes','html_bytes','image_bytes'].map(k=>[k,data.map(x=>x[k]).sort((a,b)=>a-b)[2]]));
  return {data,medians};
};
try {
  await login(dashboard);
  await view(dashboard,'-audit');
  if (await command(dashboard,'reset').count()) await command(dashboard,'reset').locator('button').click();
  const before = await runs();
  await command(dashboard,'dry').locator('select').selectOption('medium');
  await command(dashboard,'dry').locator('button').click();
  await command(dashboard,'apply').locator('button').waitFor({timeout:15000});
  await command(dashboard,'apply').locator('button').click();
  await command(dashboard,'reset').locator('button').waitFor({timeout:15000});
  const after = await runs();
  if (before.data.some(row=>row.responsive) || after.data.some(row=>!row.responsive) || after.medians.image_bytes>=before.medians.image_bytes) {
    throw Error('Unexpected sizing result: '+JSON.stringify({before,after}));
  }
  const output={date:new Date().toISOString(),browser:browser.version(),cpu:cpus()[0]?.model,cpu_count:cpus().length,ram_mib:Math.round(totalmem()/1024/1024),before,after};
  console.log(JSON.stringify(output,null,2));
  writeFileSync(process.env.WCK_BENCHMARK_FILE || 'test-results/benchmark.json',JSON.stringify(output,null,2)+'\n');
} finally {
  if (await command(dashboard,'reset').count()) await command(dashboard,'reset').locator('button').click();
  await browser.close();
}
