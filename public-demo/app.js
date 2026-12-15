// All amounts in this scoped demo are whole rubles. The fixture subset mirrors
// demo/feeds/{catalog,update-20}.csv and the NORD-001 rules in demo/seed.php.
// No HTTP client, accounts, browser storage, pasted input or file handling.
(() => {
  "use strict";
  const el = (id) => document.getElementById(id);
  const set = (id, value) => { el(id).textContent = value; };
  let english = false;
  const t = (ru, en) => english ? en : ru;
  const price = (amount) => amount.toLocaleString(english ? "en-US" : "ru-RU") + " ₽";
  const node = (tag, text, cls = "") => {
    const n = document.createElement(tag);
    n.className = cls;
    n.textContent = text;
    return n;
  };
  function button(id, name, cls = "") {
    const b = node("button", name, cls);
    b.id = id;
    b.dataset.action = id;
    return b;
  }
  const fresh = () => ({
    page: "catalog",
    // The operator may simulate one sale and repair one stale row.
    stage: "file", sold: false,
    rows: [
      {id: "004", name: ["Монитор Эфир", "Ether monitor"], retail: 12910, incoming: 13210, stock: 21, feed: 21},
      {id: "005", name: ["Лампа Круг", "Circle lamp"], retail: 5210, incoming: 5510, stock: 22, feed: 22},
      {id: "006", name: ["Кресло Вектор", "Vector chair"], retail: 18310, incoming: 18610, stock: 23, feed: 23},
    ],
    group: "guest", quantity: 3, quotes: new Map(), issued: "", replay: false,
  });
  const groups = {
    guest:  {unit: 12800, min: 1, title: ["Гость", "Guest"]},
    studio: {unit: 11520, min: 2, title: ["Studio", "Studio"]},
    office: {unit: 10400, min: 3, title: ["Office", "Office"]},
  };
  let s = fresh();
  function preview(rows) {
    for (const r of rows) {
      r.snapshot = {stock: r.stock, retail: r.retail};
      r.result = "pending";
    }
  }
  function apply() {
    for (const r of s.rows) {
      if (r.result !== "pending") continue;
      if (r.stock !== r.snapshot.stock || r.retail !== r.snapshot.retail) {
        r.result = "stale";
      } else {
        r.retail = r.incoming;
        r.stock = r.feed;
        r.result = "done";
      }
    }
    s.stage = s.rows.some((r) => r.result === "stale") ? "partial" : "done";
  }
  function allowed() {
    return s.group !== "guest" && s.quantity >= groups[s.group].min && s.quantity <= 18;
  }
  function act(id) {
    if (id === "language") english = !english;
    else if (id === "reset" || id === "again") s = fresh();
    else if (id === "buyer" || id === "next") s.page = "buyer";
    else if (id === "catalog") s.page = "catalog";
    else if (s.page === "catalog") {
      if (id === "preview" && s.stage === "file") {
        preview(s.rows);
        s.stage = "checked";
      } else if (id === "sale" && s.stage === "checked" && !s.sold) {
        s.rows[0].stock--;
        s.sold = true;
      } else if (id === "apply" && ["checked", "repair"].includes(s.stage)) {
        apply();
      } else if (id === "refresh" && s.stage === "partial") {
        // A re-preview of the original file alone would restore a stale stock.
        const row = s.rows[0];
        row.feed = row.stock;
        preview([row]);
        s.stage = "repair";
      } else return;
    } else {
      if (Object.hasOwn(groups, id) || id === "less" || id === "more") {
        if (id === "less") s.quantity = Math.max(1, s.quantity - 1);
        else if (id === "more") s.quantity = Math.min(18, s.quantity + 1);
        else s.group = id;
        s.issued = "";
        s.replay = false;
      } else if (id === "quote" && allowed()) {
        // At most (18-2+1) + (18-3+1) = 33 distinct quote keys.
        const key = s.group + ":" + s.quantity;
        s.replay = s.quotes.has(key);
        if (!s.replay) s.quotes.set(key, "Q-" + String(s.quotes.size + 1).padStart(3, "0"));
        s.issued = s.quotes.get(key);
      } else return;
    }
    render();
    let target = el(id);
    if (!target || target.disabled) {
      const next = {preview: "sale", sale: "apply", apply: "refresh", refresh: "apply",
        less: "more", more: "less", next: "office", again: "preview"}[id];
      target = el(next) || el("next") || el("reset");
    }
    target.focus({preventScroll: true});
    if (id === "next" || id === "again") el("switcher").scrollIntoView({block: "start"});
    else if (target.getBoundingClientRect().top < 0 || target.getBoundingClientRect().bottom > innerHeight)
      target.scrollIntoView({block: "center"});
  }
  function showCatalog() {
    set("kicker", t("Демо  /  Каталог", "Demo  /  Catalog desk"));
    set("file", t("Прайс поставщика", "Supplier feed"));
    set("code", "CSV / 03 SKU");
    const list = el("sheet");
    const header = node("div", "", "product-row column");
    header.append(node("span", t("Товар", "Product"), "item"), node("span", t("Цена", "Price")), node("span", t("На складе", "In stock"), "right"));
    list.append(header);
    for (const r of s.rows) {
      const row = node("div", "", "product-row");
      row.id = "sku-" + r.id;
      const sku = node("div", "", "item");
      sku.append(node("strong", t(...r.name)), node("small", "NORD-" + r.id));
      const amount = node("div", "");
      amount.append(node("strong", price(r.retail), "price"));
      const stock = node("div", "", "right");
      stock.append(node("strong", r.stock + t(" шт.", " units"), "price"));
      if (r.result === "done") {
        amount.append(node("p", t("Обновлено", "Updated"), "label"));
        stock.append(node("small", t("Без изменений", "Unchanged")));
      } else {
        amount.append(node("small", "→ " + price(r.incoming)));
        if (r.result === "stale") {
          stock.append(node("p", t("Пропуск", "Skipped"), "label warn"));
        } else if (r.stock !== r.feed) {
          stock.append(node("p", t("В файле: ", "File: ") + r.feed, "label warn"));
        } else {
          stock.append(node("small", t("В файле: ", "File: ") + r.feed));
        }
      }
      row.append(sku, amount, stock);
      list.append(row);
    }
    const action = (id, ru, en, primary = false) => el("actions").append(button(id, t(ru, en), primary ? "primary" : ""));
    const info = (head, detail, name) => {
      set("heading", head);
      set("status", detail);
      set("sheetTitle", name);
    };
    set("footnote", t("Это три строки учебного прайса. Плагин сверяет товар перед записью, но не блокирует другие системы на время обновления.",
      "Three sample rows. The plugin checks each item before writing but cannot lock other systems during an update."));
    switch (s.stage) {
      case "file":
        info(t("А если товар купят во время импорта?", "What if a sale happens mid-import?"),
          t("Поставщик поднял цены. В файле есть и остатки, а магазин продолжает принимать заказы. Для начала сверьте прайс с витриной.",
            "A supplier raised prices. Their file also contains stock levels, and the store is still open. Compare it with the storefront first."),
          t("Витрина → новый прайс", "Storefront → new prices"));
        action("preview", "Сверить прайс", "Preview price list", true);
        break;
      case "checked":
        info(s.sold ? t("Продан один монитор", "One monitor sold") : t("Три строки готовы к записи", "Three rows ready to write"),
          s.sold
            ? t("На складе осталось 20 мониторов, а в файле всё ещё 21. Запустите импорт и проверьте, сможет ли прайс вернуть проданную штуку.",
              "The store now has 20 monitors, but the file still says 21. Apply the import and see whether the sold unit comes back.")
            : t("Текущие цены и остатки сохранены для сверки. Смоделируйте продажу до записи или сразу примените прайс.",
              "Prices and inventory were captured for comparison. Simulate a sale before writing, or apply the feed as it is."),
          s.sold ? t("Остаток разошёлся с файлом", "Stock no longer matches") : t("Предпросмотр без записи", "Preview only"));
        if (!s.sold) action("sale", "Продать 1 монитор", "Sell one monitor", true);
        action("apply", "Применить прайс", "Apply prices", s.sold);
        break;
      case "partial":
        info(t("На складе осталось 20", "The sale was preserved"),
          t("По NORD-004 пропущена вся строка: осталось 20 мониторов по 12 910 ₽. Исправьте остаток в исходном прайсе перед повторной сверкой.",
            "The entire NORD-004 row was skipped. There are still 20 monitors at ₽12,910 each. Correct the source stock before another preview."),
          t("Обновлено 2 из 3", "2 of 3 rows updated"));
        set("footnote", t("Журнал: NORD-004 · stale_preview. При повторной сверке старый файл снова предложит 21 штуку. Сначала исправьте данные.",
          "Log: NORD-004 · stale_preview. A fresh preview of the old feed alone would still propose 21 units."));
        action("refresh", "Исправить файл и сверить", "Fix the file and preview", true);
        action("next", "К оптовой цене", "See contract prices");
        break;
      case "repair":
        info(t("В файле теперь 20 штук", "The file now says 20"),
          t("Проверили только NORD-004. Уточнённая строка меняет цену с 12 910 на 13 210 ₽ и сохраняет фактический остаток.",
            "Only NORD-004 was rechecked. The corrected row changes the price from ₽12,910 to ₽13,210 and preserves current stock."),
          t("Повторная сверка", "Corrected preview"));
        action("apply", "Обновить одну строку", "Update one row", true);
        break;
      case "done":
        info(t("Прайс обновлён", "Prices updated"),
          s.sold ? t("На витрине 20 мониторов по 13 210 ₽. Проданная штука не вернулась на склад.",
            "The store shows 20 monitors at ₽13,210. The sold unit did not return to stock.")
            : t("Все цены обновлены. Остатки не менялись. Чтобы проверить конфликт, начните заново и продайте один монитор после сверки.",
              "All prices updated. Inventory stayed unchanged. To test a conflict, start again and sell a monitor after preview."),
          t("Обновлено 3 из 3", "3 of 3 rows updated"));
        action("next", "К оптовой цене", "See contract prices", true);
        action("again", "Начать заново", "Start over");
    }
  }
  function showBuyer() {
    const g = groups[s.group];
    const total = g.unit * s.quantity;
    set("kicker", t("Демо  /  Договорные цены", "Demo  /  Contract pricing"));
    set("heading", t("Один монитор, три цены", "One monitor, three prices"));
    set("file", "NORD-001");
    set("code", t("18 на складе", "18 in stock"));
    set("sheetTitle", t("Монитор Полюс 01", "Polus monitor 01"));
    set("status", t("Смените группу покупателя. Для Studio действует скидка 10%, а для Office установлена цена 10 400 ₽ при заказе от трёх штук. Сравните с розницей.",
      "Switch the buyer group. Studio receives 10% off, while Office pays ₽10,400 per unit for at least three. Compare both with retail."));
    const list = el("sheet");
    const selectors = node("div", "", "controls");
    selectors.setAttribute("role", "group");
    selectors.setAttribute("aria-label", t("Группа покупателя", "Buyer group"));
    for (const [id, group] of Object.entries(groups)) {
      const control = button(id, t(...group.title));
      control.setAttribute("aria-pressed", String(id === s.group));
      selectors.append(control);
    }
    list.append(selectors);
    const addLine = (label, value, cls = "cell") => {
      const row = node("div", "", cls);
      row.append(node("span", label), typeof value === "string" ? node("strong", value) : value);
      list.append(row);
    };
    addLine(t("Цена за штуку", "Unit price"), price(g.unit));
    addLine(t("Минимальная партия", "Minimum batch"), g.min + t(" шт.", " units"));
    const stepper = node("div", "", "qty");
    const less = button("less", "−"), more = button("more", "+");
    less.setAttribute("aria-label", t("Уменьшить количество", "Decrease quantity"));
    more.setAttribute("aria-label", t("Увеличить количество", "Increase quantity"));
    less.disabled = s.quantity <= 1;
    more.disabled = s.quantity >= 18;
    const quantity = node("output", s.quantity);
    quantity.id = "quantity";
    stepper.append(less, quantity, more);
    addLine(t("Количество", "Quantity"), stepper);
    const value = node("strong", price(total));
    value.id = "total";
    addLine(t("Сумма товаров", "Subtotal"), value, "total");
    const q = button("quote", s.issued ? t("Повторить запрос", "Repeat request") : t("Запросить КП", "Request quote"));
    q.disabled = !allowed();
    const reason = node("p", "");
    reason.id = "quoteState";
    if (s.group === "guest") reason.textContent = t("Для запроса КП выберите Studio или Office.", "Choose Studio or Office to request a quote.");
    else if (!allowed()) {
      reason.className = "warn";
      reason.textContent = t("Минимальная партия: " + g.min + " шт. Увеличьте количество.", "Minimum " + g.min + " units. Increase the quantity.");
    } else if (s.issued) {
      reason.className = "label";
      reason.textContent = (s.replay ? t("Дубль не создан. ", "No duplicate. ") : "") + t("Запрос ", "Request ") + s.issued + " · " + price(total);
    } else {
      reason.textContent = t("Условия выполнены. Можно запросить КП.", "Minimum met. A quote is available.");
    }
    q.setAttribute("aria-describedby", "quoteState");
    list.append(q, reason);
    set("status", s.issued ? reason.textContent + t(". Это учебный запрос без отправки и оплаты. Повторите его, чтобы проверить защиту от дублей.",
      ". This is a sample request, not a payment or a message. Try it again to test duplicate handling.")
      : s.group === "guest" ? el("status").textContent
      : t("Выбрана группа ", "Selected group: ") + t(...g.title) + ". " + s.quantity + " × " + price(g.unit) + " = " + price(total) + ". " + reason.textContent);
    set("footnote", t("Сумма товаров без доставки и купонов. В этой модели расчёт идёт в браузере. В плагине цену и минимальную партию проверяет WooCommerce на сервере.",
      "Goods only, excluding delivery and coupons. This model calculates in the browser. The plugin verifies price and minimum on the WooCommerce server."));
  }
  function render() {
    document.documentElement.lang = english ? "en" : "ru";
    document.title = t("Бюро Север", "Bureau Sever") + " · WebCommerce Kit";
    set("brand", t("Бюро Север", "Bureau Sever"));
    el("language").lang = english ? "ru" : "en";
    set("language", t("EN", "RU"));
    set("reset", t("Сбросить", "Reset"));
    set("catalog", t("01  Импорт прайса", "01  Price import"));
    set("buyer", t("02  Запрос КП", "02  Request quote"));
    el("switcher").setAttribute("aria-label", t("Сценарии", "Scenarios"));
    for (const id of ["catalog", "buyer"]) el(id).setAttribute("aria-pressed", String(id === s.page));
    set("sandbox", t("Учебный магазин. Данные только в этой вкладке. Сброс или перезагрузка очистят изменения.",
      "Sample store. Changes live only in this tab. Reset or reload to clear them."));
    el("actions").replaceChildren();
    el("sheet").replaceChildren();
    if (s.page === "buyer") showBuyer();
    else showCatalog();
  }
  document.addEventListener("click", (event) => {
    const b = event.target.closest("button");
    if (b && !b.disabled) act(b.id);
  });
  render();
})();
