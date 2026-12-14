// Separate from the normal WP-CLI installation: exercise the WordPress ZIP upload form on site B.
import {chromium} from 'playwright';
import {expect} from '@playwright/test';
import {localOnly, login, url, view} from './browser.mjs';

if (url!=='http://127.0.0.1:8506') throw Error('Only the empty mirror is eligible');
const browser = await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined});
try {
  const page=await browser.newPage({baseURL:url,locale:'ru-RU',viewport:{width:1440,height:1000}});
  await localOnly(page);
  await login(page);
  await page.goto('/wp-admin/plugin-install.php?tab=upload');
  const upload=page.locator('input#pluginzip');
  if (!(await upload.isVisible())) await page.locator('.upload-view-toggle').first().click();
  await upload.setInputFiles('dist/webcommerce-kit.zip');
  await page.locator('#install-plugin-submit').click();
  const activate=page.locator('a[href*="action=activate"][href*="webcommerce-kit"]').first();
  await expect(activate).toBeVisible({timeout:20000});
  if (process.env.WCK_CAPTURE==='1') await page.screenshot({path:'.demo/upload.png'});
  await activate.click();
  await view(page);
  await expect(page.locator('.wck header')).toContainText('WebCommerce Kit');
  console.log('PASS WordPress-admin ZIP upload, activation, initial dashboard');
} finally {
  await browser.close();
}
