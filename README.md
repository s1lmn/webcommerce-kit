# WebCommerce Kit

**Устанавливаемый плагин для WordPress + WooCommerce.** Менеджер загружает прайс поставщика, находит ошибки до публикации и меняет цены пакетами. Покупатель видит остатки и цены по договору, находит товары по артикулам и запрашивает коммерческое предложение из корзины. Владелец может проверить размер изображений, применить обратимое правило и перенести магазин в другую локальную копию.

[Скачать ZIP](dist/webcommerce-kit.zip) · [Демо, 71 с](docs/demo.mp4) · [Сценарий](DEMO.md) · [Проверки](docs/TEST_REPORT.md) · [English](README.en.md)

![Админка WordPress: товары, варианты, правила и история импорта](docs/screenshots/02-overview.png)

## Попробовать

**Свой тестовый WordPress.** Установите WooCommerce, затем загрузите [ZIP](dist/webcommerce-kit.zip) через «Плагины → Добавить плагин → Загрузить плагин» и активируйте. Вариант WP-CLI: `wp plugin install /path/to/webcommerce-kit.zip --activate`. Данные стенда, платежи, тестовые пароли и изменения темы в архив **не входят**. Не ставьте демонстрационную сборку сразу в production.

**Готовая лаборатория.** Из корня репозитория с Bash, OpenSSL, Docker Engine и Compose v2:

```bash
./scripts/demo.sh up
```

Запускаются отдельные пары WordPress/MariaDB на [8505](http://127.0.0.1:8505/) и [8506](http://127.0.0.1:8506/). B сначала пуст, затем принимает восстановленную копию. Пароли генерируются локально в `.demo/local.env`. Вариант для Linux без Docker, использованный для приёмки: `./scripts/native.sh serve`, пароли в `.demo/native/secrets`. [Зависимости и точные команды](RUNBOOK.md).

| Куда войти | Логин | Локальная переменная |
|---|---|---|
| [WebCommerce в wp-admin](http://127.0.0.1:8505/wp-admin/admin.php?page=wck) | `wck-admin` | `DEMO_PASS` |
| [Кабинет Studio](http://127.0.0.1:8505/myaccount/) | `buyer-01` | `DEMO_CUSTOMER_PASS` |
| Кабинет Office | `buyer-11` | `DEMO_CUSTOMER_PASS` |
| Просмотр / оператор | `nord-viewer` / `nord-operator` | `DEMO_CUSTOMER_PASS` |

Все аккаунты и товары вымышлены. Данные, cookie и резервные копии остаются локальными. Не открывайте порты наружу.

### Три сценария

1. **Прайс:** загрузите [20 изменённых строк](demo/feeds/update-20.csv), посмотрите образец и запустите импорт. Повтор не создаёт новых SKU. Затем загрузите [ошибочный CSV](demo/feeds/invalid.csv) и скачайте журнал ошибок. [Форматы](docs/FEEDS.md).
2. **Договор:** [NORD-001](http://127.0.0.1:8505/product/nord-001/) стоит 12 800 ₽ для гостя, 11 520 ₽ для Studio, 10 400 ₽ для Office. Войдите под `buyer-11`, добавьте три штуки и запросите КП на 31 200 ₽. Деньги не списываются.
3. **Восстановление:** `./scripts/demo.sh backup`, затем `./scripts/demo.sh restore --replace-demo-b`. Сценарий сверяет файлы, товары, заказы, вариации и сериализованные ссылки. Команда намеренно заменяет только локальный стенд B.

![Демовитрина с собственными иллюстрациями](docs/screenshots/01-store.png)

## Как это устроено

- PHP, WordPress Plugin API, WooCommerce CRUD и HPOS. Шесть таблиц через `dbDelta`. Action Scheduler хранит очередь, метки обработанных строк позволяют возобновить прерванную работу.
- CSV/XML/YML → проверка → фоновый upsert по SKU. Выгрузка выбранных товаров в CSV/YML. Подписанные WooCommerce webhooks, ограниченные REST-методы и проверка полномочий на сервере.
- Диагностика не перезаписывает файлы: после предпросмотра меняется только вывод существующей миниатюры. Статистика отражает реальную локальную базу.
- Настоящие WordPress и WooCommerce, не макет на стороннем API. Внешний приемник webhook не подключён: в лаборатории используется явно изолированный транспорт. Это демонстрация, а не коммерческое внедрение.

## Проверить сборку

```bash
composer install --no-interaction
composer lint && composer standards && composer test
python3 scripts/build.py && python3 scripts/verify-zip.py
npm ci && npx playwright install --with-deps chromium --only-shell
./scripts/demo.sh check
```

Полная проверка без Docker: `./scripts/native.sh check` после установки зависимостей. Она затрагивает только собственный стенд в `.demo/native`, в том числе восстанавливает B. [Измерения, матрица версий и ограничения](docs/TEST_REPORT.md).

[План](PLAN.md) · [Требования](REQUIREMENTS.md) · [Архитектура и ADR](ARCHITECTURE.md) · [OpenAPI](openapi.yaml) · [Запуск и перенос](RUNBOOK.md) · [Защита](SECURITY.md) · [Границы](LIMITATIONS.md) · [Версии и лицензии](docs/DEPENDENCIES.md) · [Страница портфолио](docs/index.html)

GPL-3.0-or-later. Названия WordPress и WooCommerce обозначают совместимые платформы; проект не является их официальным расширением.
