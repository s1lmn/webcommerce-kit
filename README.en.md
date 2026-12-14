# WebCommerce Kit · WordPress engineering sample

A self-contained WordPress plugin for an office supplier. Preview and resume catalog updates, export selected SKUs, apply contract pricing on the server, request a quote, and inspect problematic images before changing how thumbnails are rendered.

[Plugin ZIP](dist/webcommerce-kit.zip) · [71-second demo](docs/demo.mp4) · [Measured results](docs/TEST_REPORT.md) · [OpenAPI](openapi.yaml) · [Russian README](README.md)

**Install:** activate WooCommerce on a test WordPress site, upload the ZIP under Plugins → Add New → Upload Plugin, and activate. The ZIP contains the plugin and license only. Admin copy follows the current WordPress locale (Russian or English).

**Run the lab:** `./scripts/demo.sh up` with Docker Compose v2, Bash and OpenSSL. Open [site A](http://127.0.0.1:8505/) or [its admin workspace](http://127.0.0.1:8505/wp-admin/admin.php?page=wck). Use `wck-admin` and generated `DEMO_PASS`, or try `buyer-01` and `buyer-11` with `DEMO_CUSTOMER_PASS` in `.demo/local.env`. The demo shop is in Russian. Use `./scripts/demo.sh stop` to shut down.

**Verify:** install Composer and npm dependencies, run `npx playwright install --with-deps chromium --only-shell` and `./scripts/demo.sh check`. The full native Linux alternative, `./scripts/native.sh check`, was exercised locally with PHP, WP-CLI and two MariaDB processes. The Compose definition was checked separately. See [the runbook](RUNBOOK.md) for prerequisites.

**Boundaries:** synthetic data only. Native WooCommerce HPOS, CRUD, Action Scheduler and a real signed webhook payload; demo transport loops back in process. No live payments, third-party transfers, email delivery or production claims. The local mirror at port 8506 is disposable. GPL-3.0-or-later.
