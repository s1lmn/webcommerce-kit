import {expect} from '@playwright/test';
export const url = process.env.WCK_URL || 'http://127.0.0.1:8505';
export const admin = process.env.DEMO_USER || 'wck-admin';
export const shot = async (page, name) => {
  if (process.env.WCK_CAPTURE === '1') {
    await page.screenshot({path: 'docs/screenshots/' + name + '.png', animations:'disabled'});
  }
};
export async function localOnly(page) {
  if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(url)) throw Error('Local demo only');
  await page.route('**/*', route => {
    const target = new URL(route.request().url());
    return target.origin === url ? route.continue() : route.abort();
  });
}
export async function login(page, user = admin) {
  const secret = user === admin ? process.env.DEMO_PASS : process.env.DEMO_CUSTOMER_PASS;
  if (!secret) throw Error('Run via scripts/check.sh with demo credentials');
  await page.goto('/wp-login.php?redirect_to=' + encodeURIComponent(url + '/'));
  await page.locator('#user_login').fill(user);
  await page.locator('#user_pass').fill(secret);
  await page.locator('#wp-submit').click();
  await expect(page).not.toHaveURL(/wp-login\.php/);
}
export async function view(page, section = '') {
  await page.goto('/wp-admin/admin.php?page=wck' + section);
  await expect(page.locator('.wck h1')).toBeVisible();
}
export const command = (page, name) => page.locator('form.wck-form').filter({has:page.locator('input[name=command][value="'+name+'"]')});

export async function captureContract(page) {
  await page.setViewportSize({width:375,height:1030});
  const gallery=page.locator('.woocommerce-product-gallery').first();
  const photo=gallery.locator('img.wp-post-image').first();
  await expect(photo).toBeVisible();
  await photo.evaluate(image=>image.decode());
  await expect(gallery).toHaveCSS('opacity','1');
  await expect.poll(()=>photo.evaluate(image=>image.naturalWidth)).toBeGreaterThan(200);
  await page.locator('.summary input.qty').blur();
  await page.evaluate(()=>window.scrollTo(0,0));
  await shot(page,'04-contract');
  await page.setViewportSize({width:1440,height:1000});
}
