# Карта требований WebCommerce Kit

Идентификаторы относятся к локальному стенду одного поставщика. В карточке каждой возможности указан исполняемый код и путь, который проверяет результат. Версии, замеры и ограничения запуска вынесены в [протокол](docs/TEST_REPORT.md).

## Функциональность P0

| ID | Реализация | Чем проверяется |
|---|---|---|
| WK-01 | [Точка входа](webcommerce-kit/webcommerce-kit.php), [Store](webcommerce-kit/includes/class-store.php): активация, версия схемы 2, роли, параметры, остановка задач при деактивации. | [Загрузка ZIP через wp-admin](tests/upload.mjs), [проверка снятия плагина](scripts/check-plugin.sh), [интеграции](tests/integration/acceptance.php). |
| WK-02 | [Feed](webcommerce-kit/includes/class-feed.php) и [Catalog](webcommerce-kit/includes/class-catalog.php): CSV/XML/YML, профиль колонок, предпросмотр, ошибки строк, пакетный upsert, пауза и продолжение. | [Тесты формата](tests/unit/FeedTest.php), [начальный импорт](demo/catalog.php), [сценарий оператора](tests/e2e/admin.spec.mjs), проверка разницы цен в [интеграциях](tests/integration/acceptance.php). |
| WK-03 | [Feed](webcommerce-kit/includes/class-feed.php) и [Admin](webcommerce-kit/includes/class-admin.php): выбор SKU, CSV/YML, экранирование, сведения о выгрузке и CSV ошибок. | Повторный разбор обеих выгрузок в [интеграциях](tests/integration/acceptance.php), проверка скачивания в [браузере](tests/e2e/admin.spec.mjs). |
| WK-04 | [API](webcommerce-kit/includes/class-api.php), [Webhook](webcommerce-kit/includes/class-webhook.php), [OpenAPI](openapi.yaml): пять маршрутов, проверка подписей, прав, повтора, отложенная обработка 429/5xx и сверка неизвестного результата. | [REST в браузере](tests/e2e/admin.spec.mjs), [подпись, доставка, retry и таймаут](tests/integration/acceptance.php). Транспорт до внешней системы заменён локальным, удалённая доставка не проверялась. |
| WK-05 | [Pricing](webcommerce-kit/includes/class-pricing.php) и [витрина](demo/lab.php): Studio/Office, базовая и договорная цена, правило варианта и родителя, минимум, запрос КП через WC Order CRUD. | [Покупатель и корзина](tests/e2e/shop.spec.mjs), [изменение правила администратором](tests/e2e/admin.spec.mjs), [правила на сервере](tests/integration/acceptance.php). |
| WK-06 | [Diagnostics](webcommerce-kit/includes/class-diagnostics.php): версии, БД, WP-Cron, флаги кеша, время тестовых операций, ошибки и крупные изображения. | [Намеренно увеличенная карточка](demo/lab.php), [проверка диагностики](tests/integration/acceptance.php), [проверка отображения](tests/e2e/admin.spec.mjs). |
| WK-07 | [Diagnostics](webcommerce-kit/includes/class-diagnostics.php): одноразовый план на 10 минут, выбор существующей миниатюры, responsive-вывод и сброс. | [Запрет применения без плана и SHA-256 оригинала](tests/integration/acceptance.php), [парный замер](tests/benchmark.mjs). |
| WK-08 | [Снимок](scripts/snapshot.sh), [перенос](scripts/restore.sh), [инструкция](RUNBOOK.md): WP-CLI, wp-content, сверка хешей, выборочное обновление ссылок. | [Счётчики](scripts/inventory.php), [проверка сериализации](scripts/verify-restore.php), [результат восстановления](docs/restore.json), HTTP-проверка копии. |
| WK-09 | [Admin](webcommerce-kit/includes/class-admin.php), [скрипт прогресса](webcommerce-kit/assets/admin.js): семь разделов, журнал, права, статус, формы и сообщения RU/EN. | [Playwright для admin, operator, viewer](tests/e2e/admin.spec.mjs), запрет изменения параметров без прав, индикатор 0 → 20. |

## Сквозные критерии приёмки

| ID | Проверяемый исход |
|---|---|
| WK-A1 | На A ZIP устанавливается WP-CLI. На новом B загрузка через стандартную форму WordPress, активация и переход в панель. После деактивации A возвращает обычный каталог, снимок инвентаря не меняется. |
| WK-A2 | 200 товаров и 30 вариантов. Предпросмотр не затрагивает цены, импорт меняет ровно 20, повтор оставляет те же значения. Пропуск SKU и конфликт варианта имеют отдельные коды. |
| WK-A3 | После первого пакета импорт приостанавливается и продолжает обработку с отметки. Проверяются отмена и поздний вызов очереди. Повреждённый XML, внешние объявления, большие CSV/XLSX отклоняются. Поддержки XLSX нет. |
| WK-A4 | Гость видит 12 800 ₽, Studio — 11 520 ₽, Office — 10 400 ₽. Количество ниже минимума блокирует checkout. Подставленные в форму суммы не влияют на 31 200 ₽ за три штуки. Повтор КП возвращает его номер. |
| WK-A5 | Находится монитор 2048 px. Оригинал сохраняет SHA-256. По одному прогреву и пять измерений в каждом режиме на одной странице. [Все наблюдения](docs/benchmark.json). |
| WK-A6 | Два экземпляра MariaDB. Совпадение количества товаров, вариаций, заказов и вложений, хешей медиа и вложенных ссылок. Старый URL отсутствует в проверяемом образце, не во всём дампе. |
| WK-A7 | PHP lint, [выбранные проверки WPCS](phpcs.xml.dist), PHPUnit, браузерные отказы по роли и nonce, отклонение небезопасной разметки, проверка состава и [совпадения ZIP с исходниками](scripts/verify-zip.py). |

## Стандарт поставки

- [Архитектура и ADR](ARCHITECTURE.md), [модель угроз и права](SECURITY.md), [схема данных и ограничения ввода](docs/FEEDS.md), [условия подключения и лицензии](docs/DEPENDENCIES.md).
- [Подготовка стенда](RUNBOOK.md), [конфигурация Compose](compose.yaml), [нативная проверка Linux](scripts/native.sh), [CI](.github/workflows/check.yml). В CI шаги запускают локальный магазин, а не платный API.
- [Сценарий и материалы](DEMO.md), [страница проекта](docs/index.html), [английское описание](README.en.md). [P1 и известные границы](LIMITATIONS.md) не включены в оценку выполненного P0.

## Дополнение 1.1.1

WK-04: повтор одного ключа для другой позиции отклоняется. [WordPress-проверки](tests/integration/acceptance.php) и [подписанное сообщение через локальный HTTP](tests/integration/loopback.php). Публичная демонстрация — [модель](public-demo/) и [Playwright](tests/public-demo.mjs). Это не открытый доступ к админке.
