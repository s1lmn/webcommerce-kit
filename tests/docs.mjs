// Check the standalone portfolio page, not a production deployment.
import {chromium} from 'playwright';
import {expect} from '@playwright/test';
import {existsSync, readFileSync} from 'node:fs';
import {fileURLToPath, pathToFileURL} from 'node:url';
const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH||undefined});
const summary=JSON.parse(readFileSync('docs/restore.json','utf8'));
try {
  for (const width of [375,1440]) {
    const page=await browser.newPage({viewport:{width,height:960}});
    await page.route('**/*',route=>route.request().url().startsWith('file:')?route.continue():route.abort());
    await page.goto(pathToFileURL('docs/index.html').href);
    const localLinks=await page.evaluate(()=>Array.from(document.links).map(a=>a.href).filter(h=>h.startsWith('file:')));
    for (const link of localLinks) expect(existsSync(fileURLToPath(link)),link).toBeTruthy();
    expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    await page.locator('video').evaluate(video=>video.play());
    await page.waitForFunction(()=>document.querySelector('video').currentTime>0.1);
    const duration=await page.locator('video').evaluate(video=>{video.pause();return video.duration;});
    expect(Math.round(duration)).toBe(71);
    const data=await page.locator('tbody tr').evaluateAll(rows=>rows.map(row=>[...row.querySelectorAll('td')].map(cell=>Number(cell.innerText))));
    expect(data).toEqual(Object.keys(summary.before).map(k=>[summary.before[k],summary.after[k]]));
    for (const image of await page.locator('img').all()) {
      await image.scrollIntoViewIfNeeded();
      await image.evaluate(img=>img.decode());
    }
    await page.locator('summary').press('Enter');
    await expect(page.locator('details p')).toBeVisible();
    await page.close();
    console.log('PASS portfolio links, image decoding, 71s playback, measured table and keyboard: '+width+'px');
  }
} finally {await browser.close();}
