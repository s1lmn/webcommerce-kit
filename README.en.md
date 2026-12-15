# WebCommerce Kit · B2B catalog and quotes on WooCommerce

**[Open the public demo](https://egor-ivanov-demo-lab.s1lm3n.chatgpt.site/webcommerce-kit/index.html)** · Synthetic data, browser-local reset, no connection to production systems.

**A store manager previews a supplier feed. A stock change lands before the import runs.** The plugin checks each row again at processing time, skips stale entries and exports their reasons. Unaffected SKUs continue. This is an optimistic guard, not a transaction across third-party writers.

**[Try the browser-only store](public-demo/)** · [Feed preview](docs/screenshots/interactive.png) · [Mobile quote](docs/screenshots/interactive-mobile.png) · [Website materials](docs/portfolio.md)

Open `public-demo/index.html` in the downloaded repo and switch to EN. Preview the feed, sell a monitor and apply the prices. The stale row is skipped: 20 remain in stock, not 21. Correct the source file, then compare retail and two contract tiers. No data leaves this tab. The model and the real WordPress plugin are separate.

[Download the plugin ZIP](https://github.com/s1lmn/webcommerce-kit/raw/refs/heads/main/dist/webcommerce-kit.zip) · [71-second demo](https://github.com/s1lmn/webcommerce-kit/raw/refs/heads/main/docs/demo.mp4) · [Stale price caught](docs/screenshots/06-stale-preview.png) · [Measured results](docs/TEST_REPORT.md) · [OpenAPI](openapi.yaml) · [Russian README](README.md)

Start at 00:25 in the demo: a buyer requests three monitors at a contract rate of ₽10,400 each. The server verifies the subtotal of ₽31,200 and deduplicates the request. This is a quote, not revenue. The new [two-feed browser test](tests/e2e/admin.spec.mjs) and [stock-change integration test](tests/integration/acceptance.php) cover the race separately. [Two local sites](docs/restore.json) also demonstrate a restore with matching counts and media hashes.

**Version 1.1.1:** 22 unit tests, 42 in-WordPress checks and 9 browser journeys. A [dedicated test](tests/integration/loopback.php) sent a real WooCommerce-signed payload to the local HTTP endpoint: 202 accepted, 200 on replay and 401 for a bad signature. One incoming record. [Page transfer](docs/benchmark-1.1.1.json) fell by 33.1%, but median load time increased from 850 to 894 ms on this run. No speed gain is claimed.

For a similar shop, the smallest useful pilot is a redacted feed sample and one contract-pricing rule on a staging copy. Verify a changed SKU, a stale row, a repeat quote and a restore before adapting the store's actual theme, ERP or shipping rules.

**Install:** activate WooCommerce on a test WordPress site, upload the ZIP under Plugins → Add New → Upload Plugin, and activate. The ZIP contains the plugin and license only. Admin copy follows the current WordPress locale (Russian or English).

**Run the lab:** `./scripts/demo.sh up` with Docker Compose v2, Bash and OpenSSL. Open [site A](http://127.0.0.1:8505/) or [its admin workspace](http://127.0.0.1:8505/wp-admin/admin.php?page=wck). Use `wck-admin` and generated `DEMO_PASS`, or try `buyer-01` and `buyer-11` with `DEMO_CUSTOMER_PASS` in `.demo/local.env`. The demo shop is in Russian. Use `./scripts/demo.sh stop` to shut down.

**Verify:** install Composer and npm dependencies, run `npx playwright install --with-deps chromium --only-shell` and `./scripts/demo.sh check`. The full native Linux alternative, `./scripts/native.sh check`, was exercised locally with PHP, WP-CLI and two MariaDB processes. The Compose definition was checked separately. See [the runbook](RUNBOOK.md) for prerequisites.

**Boundaries:** synthetic data only. Native WooCommerce HPOS, CRUD, Action Scheduler and a real signed webhook payload; demo transport loops back in process. No live payments, third-party transfers, email delivery or production claims. The local mirror at port 8506 is disposable. GPL-3.0-or-later.
