# Платформы и лицензии

Проверка документации и локальных пакетов: 14.12.2026. Версии здесь — **воспроизведённая комбинация**, не обещание поддержки любой версии платформы.

| Компонент | Проверенная версия | Лицензия / применение |
|---|---|---|
| WordPress | 7.2 | [GPL-2.0-or-later](https://wordpress.org/about/license/), устанавливается отдельно |
| WooCommerce | 11.3.2 | GPL-3.0-or-later по `woocommerce/license.txt`, [исходники](https://github.com/woocommerce/woocommerce) |
| Storefront | 4.6.2 | GPL-3.0-or-later по `style.css`, [страница темы](https://wordpress.org/themes/storefront/) |
| PHP CLI | 8.4.27 | [PHP License](https://www.php.net/license/); расширения см. в [runbook](../RUNBOOK.md) |
| MariaDB | 11.8.9 | [GPL-2.0](https://mariadb.com/kb/en/licensing-faq/); разные процессы, отдельные БД |
| WP-CLI | 3.0.1 | [MIT](https://github.com/wp-cli/wp-cli/blob/main/LICENSE), отдельный PHAR |
| Action Scheduler | 4.1.0 (из WooCommerce) | GPL-3.0-or-later по `packages/action-scheduler/license.txt`, отдельная копия не поставляется |
| PHPUnit / WPCS | 11.5.58 / 3.4.1 | BSD-3-Clause / MIT, только разработка |
| Playwright | 1.56.1, Chromium 141.0.7390.37 (1.0), Chromium 131.0.6778.0 (повторная приёмка 1.1) | Apache-2.0 для Playwright, браузер скачивается отдельно |
| FFmpeg | 7.1.6 | [Лицензирование по конфигурации сборки](https://ffmpeg.org/legal.html), не включён в продукт |

Релизный ZIP содержит только собственный код плагина и [GPL-3.0-or-later](../LICENSE). Форматы демонстрационных данных, иллюстрации и исходники входят в этот репозиторий. Дистрибутивы WordPress/WooCommerce, переводов, темы, PHP, WP-CLI и MariaDB в архив и Git не включаются. Снимки экранов показывают интерфейс соответствующих платформ с тестовыми данными.

## Контракты и источники

- [WordPress Plugin Handbook](https://developer.wordpress.org/plugins/) — жизненный цикл, capabilities, хуки; [REST API](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/) — сессия и nonce.
- [WooCommerce REST](https://developer.woocommerce.com/docs/apis/rest-api/) и [Webhooks v3](https://developer.woocommerce.com/docs/apis/rest-api/v3/webhooks/) — заголовки, подпись и доставка. Локальная отправка также проверена по установленному `includes/class-wc-webhook.php`.
- [HPOS recipe book](https://developer.woocommerce.com/docs/features/high-performance-order-storage/recipe-book/) — хранение и получение заказов через CRUD.
- [Action Scheduler API](https://actionscheduler.org/api/) — планирование, группы и отмена собственных задач. [WP-CLI commands](https://developer.wordpress.org/cli/commands/) — перенос, [search-replace](https://developer.wordpress.org/cli/commands/search-replace/) — работа с сериализацией.
- Точные URL, хеши пакетов и проверка до распаковки в [fetch.sh](../scripts/fetch.sh); образы закреплены по digest в [Dockerfile](../Dockerfile) и [Compose](../compose.yaml). Зависимости разработки и лицензии зафиксированы в [composer.lock](../composer.lock) и [package-lock.json](../package-lock.json).

## Маркировка интеграций

**Local real:** WordPress Plugin API, WooCommerce CRUD + HPOS, WP-CLI, Action Scheduler, MariaDB, Store API и REST-получатель. **Simulator:** только HTTP-транспорт вебхука в демонстрации, включая контролируемые 429 и таймаут. Код подписи и REST-маршрут реальные. **Adapter unverified:** сетевое получение чужого фида и доставка на внешний HTTPS-адрес. Никаких заявлений Live verified или Sandbox verified для внешних провайдеров. Платного тарифа в проверенной цепочке нет; ограничения конкретного будущего партнёра неизвестны.
