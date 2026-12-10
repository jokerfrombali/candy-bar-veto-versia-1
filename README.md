# Candy Bar Veto Versia 1 — CandyBar на WordPress + WooCommerce

**Сайт (статическая версия):** https://jokerfrombali.github.io/candy-bar-veto-versia-1/
— каталог, товары, проекты, отзывы, FAQ. Корзина и оформление заказа работают только в полной
версии на WordPress (PHP), её можно запустить локально командами ниже.

## Восстановление полной версии из репозитория

```bash
git clone git@github.com:jokerfrombali/candy-bar-veto-versia-1.git && cd candy-bar-veto-versia-1
./restore.sh
```

Нужен Docker. Скрипт поднимает WordPress + MariaDB, импортирует `db/candybar.sql.gz`, ставит WooCommerce;
медиатека подключается из `wp-content/uploads`.

## Что сохранено в репозитории

- `db/candybar.sql.gz` — полный дамп базы (товары, категории, проекты, отзывы, страницы, настройки).
- `wp-content/uploads/` — все фото из базы (оригиналы и нарезки WordPress).
- `import/src/` — исходные файлы с Google Drive (catalog.json/csv/xlsx, candybar_project_data.zip);
  архив `photos_part_01.zip` (1,2 ГБ) не загружен из-за лимита GitHub 100 МБ на файл — его фото уже в `wp-content/uploads`.
- `import/data.json` — подготовленные данные с AI-текстами; `import/proj/` — дамп сайта и SQLite-база.
- ветка `gh-pages` — статическая копия сайта для GitHub Pages (`tools/export_static.py`).

Логин в админку локальной копии `admin` / `admin` — смените пароль, если разворачиваете сайт где-то кроме своего компьютера.


Копия candybar.ru на WordPress: тот же дизайн (оригинальные CSS/иконки/разметка), те же URL,
данные и фото — из базы на Google Drive (папка `candybar.ru`).

## Запуск

```bash
cd ~/candybar && docker compose up -d
```

- Сайт: http://localhost:8090
- Админка: http://localhost:8090/wp-admin — логин `admin`, пароль `admin` (только для локальной разработки)
- WP-CLI: `./wp.sh <команда>`, например `./wp.sh plugin list`

## Что внутри

| Путь | Что это |
|---|---|
| `theme/` | тема `candybar` (подключена в контейнер) |
| `theme/assets/css/entry.css` и др. | оригинальные стили candybar.ru |
| `theme/inc/seo.php` | мета-теги, Schema.org JSON-LD, `robots.txt`, `llms.txt` |
| `tools/build_data.py` | сборка `import/data.json` из базы + AI-тексты |
| `tools/import.php` | импорт в WordPress (копия лежит в `import/`) |
| `import/src/` | файлы с Google Drive (catalog.json, фото-архив и т.д.) |
| `ref/` | эталонные HTML/скриншоты candybar.ru |

## URL как на candybar.ru

`/catalog/<раздел>/<подраздел>/`, `/product/<код>/`, `/projects/<раздел>/`, `/project/<код>/`,
`/brands/`, `/reviews/`, `/contacts/`, `/help/delivery/`, `/help/payment/`, `/help/company/`,
`/info/faq/`, `/info/vacancy/`, `/cart/`, `/checkout/`, `/personal/`.

## AI/GEO-оптимизация

- Каждый товар: первое предложение отвечает на вопрос «что это, сколько, почём, за сколько дней»;
  блок «Коротко о товаре» (цена, мин. заказ, сроки, хранение, доставка) и FAQ (хранение, сроки,
  мин. заказ, логотип/фото, доставка).
- Разделы каталога: H1/мета/SEO-тексты с сайта + «Коротко о разделе» (кол-во, диапазон цен) + FAQ.
- Schema.org: `Bakery/Organization` (адрес, гео, часы, телефон), `WebSite` + `SearchAction`,
  `Product` + `Offer` (цена, мин. партия, доставка), `BreadcrumbList`, `CollectionPage/ItemList`,
  `FAQPage`, `AggregateRating` + `Review` на странице отзывов (реальные отзывы из базы).
- `/llms.txt` и `/llms-full.txt` — сводка о компании и полный список товаров с ценами для ИИ-ассистентов.
- `/robots.txt` явно разрешает GPTBot, ClaudeBot, PerplexityBot, YandexAdditional и др.; карта сайта — `/wp-sitemap.xml`.

## Переимпорт

```bash
python3 -I tools/build_data.py && cp tools/import.php import/import.php
./wp.sh eval-file /import/import.php all      # setup | cats | products | texts | projects | misc
```

Импорт идемпотентный: товары/проекты с меткой `_cb_done` пропускаются; `texts` обновляет только тексты товаров.
