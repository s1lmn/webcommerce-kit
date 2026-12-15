# WebCommerce Kit · материалы для eloshkarev.ru

**RU / Оптовая торговля на WooCommerce.** Когда прайс поставщика устаревает за время проверки, плагин пропускает изменившуюся позицию и сохраняет причину в отчёте. Остальные строки обрабатываются дальше. Покупатель выбирает количество и запрашивает коммерческое предложение по договорной цене. Сервер проверяет минимальную партию и не создаёт дубликат при повторе.

**EN / Wholesale on WooCommerce.** A supplier feed can go stale while a customer is purchasing. The plugin skips the changed item and explains why, while other rows continue. Contract pricing and minimum quantities are validated on the server. A repeated quote request returns the original reference.

**Подпись / Evidence.** Нативный WooCommerce: 200 товаров, 30 вариаций и 4 медиафайла перенесены на второй локальный сайт. Заказ и КП учебные. / A local WooCommerce restore preserved 200 products, 30 variations and 4 media files. The order and quote are fixtures, not sales.

- [Страница проекта](index.html). Обложки: [1280 px](screenshots/interactive.png), [375 px](screenshots/interactive-mobile.png). Alt: «Прайс обновил две строки, третья пропущена после продажи монитора».
- [Видео 71 с](demo.mp4) · [Проверки](TEST_REPORT.md) · [Исходники](https://github.com/s1lmn/webcommerce-kit) · [Установочный архив](../dist/webcommerce-kit.zip).
- Кнопка: «Проверить прайс» / “Check the price list”. Перенести отдельно только три файла из [public-demo](../public-demo/). Не указывать URL до публикации и проверки. Витрина в браузере и серверная лаборатория отличаются.
- PHP, WordPress, WooCommerce CRUD/HPOS, Action Scheduler, MariaDB. Без платежей и внешней отправки сообщений. Тестовый проект, не клиентское внедрение.
