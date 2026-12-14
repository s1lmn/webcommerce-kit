import {defineConfig} from '@playwright/test';

const baseURL = process.env.WCK_URL || 'http://127.0.0.1:8505';
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(baseURL)) throw Error('Local demo only');
export default defineConfig({
  testDir: 'tests/e2e',
  timeout: 100_000,
  expect: {timeout: 15000},
  workers: 1,
  retries: 0,
  reporter: 'line',
  use: {
    baseURL, viewport: {width: 1440, height: 1000}, locale: 'ru-RU',
    serviceWorkers: 'block',
    screenshot: 'only-on-failure',
    launchOptions: {executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined}
  }
});
