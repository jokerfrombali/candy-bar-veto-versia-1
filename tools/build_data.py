"""Собирает import/data.json для импорта в WordPress/WooCommerce.

Источник: база с Google Drive (catalog.json, menu.json, project_categories.json, фото),
SEO-поля категорий из страниц candybar.ru, HTML-фрагменты служебных страниц.
Тексты дополняются AI/GEO-блоками: ответ в первом предложении, факты списком, FAQ.
"""
import glob
import html
import json
import os
import re

ROOT = "/Users/macbookm4/candybar"
IMP = f"{ROOT}/import"
FRAG = f"{ROOT}/ref/frag"

d = json.load(open(f"{IMP}/src/catalog.json"))
menu = json.load(open(f"{IMP}/proj/catalog_data/site_dump/menu.json"))["data"]["catalog"]
pcats = json.load(open(f"{IMP}/proj/catalog_data/site_dump/project_categories.json"))
S = d["settings"]

# ---------- фото: basename -> локальный файл из базы ----------
PHOTOS = {}
for p in glob.glob(f"{IMP}/photos_raw/photos/*/*"):
    PHOTOS[os.path.basename(p).split("_", 1)[1]] = p


def photo(url):
    """URL вида /upload/iblock/xxx/name.jpg -> относительный путь фото в базе (или None)."""
    if not url:
        return None
    b = os.path.basename(url.split("?")[0])
    p = PHOTOS.get(b)
    return os.path.relpath(p, IMP) if p else None


def clean_html(s):
    if not s:
        return ""
    s = re.sub(r"<nobr>\s*<span class=\"highlight[^\"]*\">(.*?)</span>\s*</nobr>", r"\1", s, flags=re.S)
    s = re.sub(r"<span class=\"highlight[^\"]*\">(.*?)</span>", r"\1", s, flags=re.S)
    s = s.replace("&nbsp;", " ")
    s = re.sub(r"https?://(www\.)?candybar\.ru", "", s)
    s = re.sub(r"<p>\s*</p>", "", s)
    s = re.sub(r"[ \t]+\n", "\n", s)
    return s.strip()


def text(s):
    s = re.sub(r"<br\s*/?>", "\n", s or "")
    s = re.sub(r"<[^>]+>", " ", s)
    return re.sub(r"[ \t]+", " ", html.unescape(s)).strip()


def rub(v):
    return f"{int(round(v)):,}".replace(",", " ") + " ₽"


def plural(n, one, few, many):
    n = abs(int(n))
    if n % 10 == 1 and n % 100 != 11:
        return one
    if 2 <= n % 10 <= 4 and not 12 <= n % 100 <= 14:
        return few
    return many


# ---------- категории ----------
seo = {}
for f in glob.glob(f"{IMP}/catpages/*.html"):
    h = open(f).read()
    m = re.search(r'<script[^>]*id="__NUXT_DATA__"[^>]*>(.*?)</script>', h, re.S)
    if not m:
        continue
    arr = json.loads(m.group(1))

    def val(i):
        return arr[i] if isinstance(i, int) and i < len(arr) else i

    for x in arr:
        if isinstance(x, dict) and "categoryPageTitle" in x:
            code = val(x.get("categoryCode"))
            seo[code] = {k: val(v) for k, v in x.items()}
            break

menu_flat = {}


def walk(nodes, parent=None):
    for n in nodes:
        menu_flat[n["code"]] = n
        walk(n.get("children") or [], n["code"])


walk(menu)

cats = []
for c in d["categories"]:
    m = menu_flat.get(c["code"], {})
    s = seo.get(c["code"], {})
    cats.append({
        "id": c["id"],
        "code": c["code"],
        "parent_id": c["parent_id"],
        "depth": c["depth"],
        "name": c["name"],
        "path": c["full_path"],
        "lead": (c.get("description") or "").strip(),
        "image": photo(c.get("image")),
        "image_url": c.get("image"),
        "sort": int(m.get("sortLeft") or m.get("sort") or 500),
        "sort_cat": int(m.get("sortCat") or 500),
        "hide_left": m.get("hideSect") == "1",
        "hide_cat": m.get("hideCat") == "1",
        "h1": s.get("categoryPageTitle") or c["name"],
        "meta_title": s.get("categoryMetaTitle") or "",
        "meta_desc": s.get("categoryMetaDescription") or c.get("description") or "",
        "seo_text": clean_html(s.get("categoryDescription") or ""),
    })
cat_by_id = {c["id"]: c for c in cats}

# ---------- товары: AI/GEO-описание ----------
GENITIVE = {"Капкейки": "капкейков", "Макаруны": "макарун", "Печенье": "печенья", "Торты": "тортов"}


def product_texts(p):
    pr = p.get("props") or {}
    name = p["name"].strip()
    kind = pr.get("Тип десерта")
    kind = ", ".join(kind) if isinstance(kind, list) else (kind or "")
    qty = pr.get("Количество в упаковке")
    weight = pr.get("Вес") or p.get("weight")
    shelf = pr.get("Срок годности в днях")
    make = pr.get("Срок производства в днях")
    taste = pr.get("Вкус")
    filling = pr.get("Начинка")
    comp = pr.get("Состав")
    price = p.get("price_total") or p.get("price_base") or 0
    minp = p.get("min_part") or 1
    cat_names = [c["name"] for c in p.get("categories", [])]
    joined = " ".join(cat_names + [name]).lower()
    logo = "логотип" in joined
    photo_print = "фото" in joined
    wedding = "свадьб" in joined

    # 1) Ответ в первом предложении (для ИИ-поиска и сниппетов)
    bits = [f"{name} — {kind.lower() if kind else 'десерт'} ручной работы от мастерской десертов CandyBar (Москва)"]
    facts = []
    if qty:
        facts.append(f"{qty} шт. в упаковке")
    if weight:
        facts.append(f"вес {int(weight) if float(weight).is_integer() else weight} г")
    if taste:
        facts.append(f"вкус — {str(taste).lower()}")
    lead = bits[0] + (": " + ", ".join(facts) if facts else "") + "."
    tail = []
    if price:
        tail.append(f"Цена — {rub(price)}")
    if minp and minp > 1:
        tail.append(f"минимальный заказ — {minp} шт.")
    if make:
        tail.append(f"изготовление за {make} {plural(make, 'день', 'дня', 'дней')}")
    if tail:
        tail[0] = tail[0][0].upper() + tail[0][1:]
        lead += " " + ", ".join(tail) + ". Доставка по Москве и за МКАД, самовывоз с Измайловского вала."

    # 2) Ключевые факты (то, чего нет в «Характеристиках»: цена, сроки, хранение, доставка)
    rows = []
    if price:
        rows.append(("Цена", rub(price)))
    if minp and minp > 1:
        rows.append(("Минимальный заказ", f"{minp} шт."))
    if make:
        rows.append(("Срок изготовления", f"{make} {plural(make, 'день', 'дня', 'дней')}"))
    if shelf:
        rows.append(("Срок годности", f"{shelf} {plural(shelf, 'день', 'дня', 'дней')}, хранить при +2…+6 °C"))
    rows.append(("Доставка по Москве", "от 500 ₽, в 4-часовой интервал с 10:00 до 19:00"))
    rows.append(("Самовывоз", "бесплатно, Измайловский вал, д. 20, стр. 3"))
    rows.append(("Производитель", "Мастерская десертов CandyBar, Москва"))

    # 3) FAQ
    faq = []
    if shelf:
        faq.append((f"Сколько хранится «{name}»?",
                    f"Срок годности — {shelf} {plural(shelf, 'день', 'дня', 'дней')} при температуре от +2 до +6 °C. Перед подачей достаньте десерты из холодильника за 20–30 минут."))
    if make:
        faq.append(("За сколько дней нужно сделать заказ?",
                    f"Изготовление занимает {make} {plural(make, 'день', 'дня', 'дней')}. Для мероприятий и крупных партий лучше оформить заказ за 2–3 дня. Заказы, принятые до 16:00, можно доставить на следующий день."))
    if minp and minp > 1:
        faq.append(("Какой минимальный заказ?",
                    f"Минимальный заказ — {minp} шт. Минимальная сумма заказа на сайте — {rub(S['minOrderSum'])}."))
    if logo:
        faq.append(("Можно ли нанести логотип компании?",
                    "Да. Мы печатаем логотип пищевыми красками на десерте и при необходимости — на упаковке. Пришлите логотип в векторе или PNG, менеджер согласует макет до запуска в производство."))
    elif photo_print:
        faq.append(("Можно ли нанести своё фото или надпись?",
                    "Да. Фотопечать выполняется пищевыми красками на сахарной бумаге. Загрузите фото или текст при оформлении заказа, менеджер пришлёт макет на согласование."))
    if wedding:
        faq.append(("Подходит ли этот десерт для свадебного кенди-бара?",
                    "Да. Цвет крема и декор подбираем под палитру свадьбы. Можем оформить весь сладкий стол под ключ — см. раздел «Оформление кендибаров»."))
    faq.append(("Как доставляется заказ?",
                "Собственная курьерская служба: в пределах МКАД — с 10:00 до 19:00 в 4-часовой интервал (десерты — от 500 ₽, торты — 1500 ₽); за МКАД — от 600 ₽ + 100 ₽ за каждые 5 км. Бесплатный самовывоз: Москва, Измайловский вал, д. 20, стр. 3 (Пн–Пт)."))

    return lead, rows, faq


products = []
for p in d["products"]:
    lead, rows, faq = product_texts(p)
    imgs = [x["local_path"] for x in p.get("images", []) if x.get("local_path")]
    imgs = [i for i in imgs if os.path.exists(f"{IMP}/photos_raw/{i}")]
    price = p.get("price_total") or p.get("price_base") or 0
    regular = p.get("price_base") or 0
    products.append({
        "id": p["id"],
        "code": p["code"],
        "name": p["name"].strip(),
        "sku": p.get("artikul") or "",
        "price": price or 0,
        "regular_price": regular if regular and price and regular > price else price or 0,
        "weight": p.get("weight") or 0,
        "min_part": p.get("min_part") or 1,
        "can_buy": bool(p.get("can_buy")),
        "cats": [c["id"] for c in p.get("categories", [])],
        "props": p.get("props") or {},
        "preview": (p.get("preview_text") or "").strip(),
        "detail": clean_html(p.get("detail_text") or ""),
        "meta_title": ((p.get("seo") or {}).get("element") or {}).get("elementMetaTitle") or "",
        "meta_desc": ((p.get("seo") or {}).get("element") or {}).get("elementMetaDescription") or "",
        "ai_lead": lead,
        "ai_facts": rows,
        "ai_faq": faq,
        "images": ["photos_raw/" + i for i in imgs],
    })

# ---------- категории: факты и FAQ для ИИ ----------
by_cat = {}
for p in products:
    for cid in p["cats"]:
        by_cat.setdefault(cid, []).append(p)
for c in cats:
    ps = [p for p in by_cat.get(c["id"], []) if p["price"]]
    c["count"] = len(by_cat.get(c["id"], []))
    if ps:
        lo, hi = min(p["price"] for p in ps), max(p["price"] for p in ps)
        mins = sorted({p["min_part"] for p in ps})
        c["ai_facts"] = [
            ("Товаров в разделе", str(c["count"])),
            ("Цены", f"от {rub(lo)} до {rub(hi)}" if lo != hi else rub(lo)),
            ("Минимальный заказ", f"от {mins[0]} шт." if mins and mins[0] > 1 else "от 1 шт."),
            ("Минимальная сумма заказа", rub(S["minOrderSum"])),
            ("Доставка", "по Москве и за МКАД, самовывоз — Измайловский вал, 20с3"),
        ]
        c["ai_faq"] = [
            (f"Сколько стоят {c['name'].lower()} в CandyBar?",
             f"Цены в разделе «{c['name']}» — от {rub(lo)} до {rub(hi)} за набор. Актуальная стоимость указана в карточке каждого товара."),
            ("Как быстро можно получить заказ?",
             "Большинство десертов изготавливаем за 1–3 дня. Заказ, оформленный до 16:00, можем доставить на следующий день."),
            ("Можно ли сделать десерты по своему дизайну?",
             "Да: подбираем цвета, вкусы и декор, наносим логотип, фото или надпись. Опишите пожелания в комментарии к заказу или позвоните +7 499 703-47-38."),
        ]
    else:
        c["ai_facts"], c["ai_faq"] = [], []

# ---------- проекты ----------
pc_tree = []
for top in pcats:
    pc_tree.append({
        "id": top["id"], "code": top["code"], "name": top["name"], "parent": None,
        "description": clean_html(top.get("description") or ""),
        "image": photo(top.get("previewImage")),
    })
    for ch in top.get("children") or []:
        pc_tree.append({
            "id": ch["id"], "code": ch["code"], "name": ch["name"], "parent": top["code"],
            "description": clean_html(ch.get("description") or ""),
            "image": photo(ch.get("previewImage")),
        })
projects = []
for pr in d["projects"]:
    if pr.get("status") != "ok":
        continue
    child = next((x for x in pc_tree if x["parent"] == pr["category_code"] and x["name"] == pr["category_name"]), None)
    projects.append({
        "id": pr["id"], "code": pr["code"], "name": pr["name"].strip(),
        "cat": child["code"] if child else pr["category_code"],
        "parent_cat": pr["category_code"],
        "description": clean_html(pr.get("description") or ""),
        "images": ["photos_raw/" + x["local_path"] for x in pr.get("images", []) if x.get("local_path") and os.path.exists(f"{IMP}/photos_raw/{x['local_path']}")],
    })

# ---------- отзывы, клиенты, FAQ, вакансии ----------
reviews = [{"id": r["id"], "name": r["name"].strip(), "text": r["text"].strip(), "date": r.get("date"), "rating": int(r.get("rating") or 5)} for r in d["reviews"]]
brands = [{"id": b["id"], "name": b["name"], "text": clean_html(b.get("text") or ""), "image": photo(b.get("preview_image")), "detail": photo(b.get("detail_image"))} for b in d["brands"]]
faq_groups = [{"name": g["name"], "items": [{"q": i["name"], "a": clean_html(i.get("description") or "")} for i in g.get("items", [])]} for g in d["faq"]["data"]]
vac = [{"name": g["name"], "items": [{"q": i["name"], "a": clean_html(i.get("description") or "")} for i in g.get("items", [])]} for g in d["vacancies"]["data"]]


# ---------- страницы ----------
def frag_content(name, sel=r'<div class="page-content">(.*)</div></section>'):
    h = open(f"{FRAG}/{name}.html").read()
    m = re.search(sel, h, re.S)
    return clean_html(m.group(1)) if m else ""


def h1_of(name):
    m = re.search(r'<h1 class="page-title">(.*?)</h1>', open(f"{FRAG}/{name}.html").read(), re.S)
    return text(m.group(1)) if m else ""


ADDR = S["address"]
pages = {
    "delivery": {"title": h1_of("delivery_main"), "nav": "Доставка", "parent": "help", "content": frag_content("delivery_main"),
                 "ai_lead": f"CandyBar доставляет десерты по Москве и за МКАД собственной курьерской службой. Минимальная сумма заказа — {rub(S['minOrderSum'])}; заказ до 16:00 можно получить на следующий день; самовывоз бесплатный.",
                 "ai_facts": [("Доставка в пределах МКАД", "10:00–19:00, интервал 4 часа; десерты — 500 ₽, торты — 1500 ₽"),
                              ("Доставка за МКАД (до 5 км)", "десерты — 600 ₽, торты — 1500 ₽ + 100 ₽ за каждые 5 км"),
                              ("Самовывоз", f"бесплатно, {ADDR}, Пн–Пт 10:00–19:30, 100% предоплата"),
                              ("Минимальная сумма заказа", rub(S["minOrderSum"]))]},
    "company": {"title": "О компании", "nav": "О компании", "parent": "help", "content": frag_content("company_main"),
                "ai_lead": "CandyBar — московская мастерская европейских и американских десертов, работает с 2011 года: макаруны, капкейки, печенье, торты, десерты с логотипом и фотопечатью, оформление сладких столов и корпоративные подарки.",
                "ai_facts": [("Основана", "2011 год, Москва"), ("Производство", "собственный цех ~400 м²"),
                             ("Ассортимент", "более 2500 сочетаний десертов, цветов и начинок"),
                             ("Клиенты", "Газпром, Сбербанк, Роснефть, Qiwi, Nestle, Givenchy, Dior и др."),
                             ("Адрес", ADDR), ("Телефон", S["phone"])]},
    "payment": {"title": "Условия оплаты", "nav": "Оплата", "parent": "help", "content": frag_content("help_payment", r'<div class="page-content">(.*)</div>') or ""},
    "privacy-policy": {"title": "Политика конфиденциальности", "parent": "help", "content": frag_content("help_privacy-policy", r'<div class="page-content">(.*)</div>')},
    "personal-data": {"title": "Обработка персональных данных", "parent": "help", "content": frag_content("help_personal-data", r'<div class="page-content">(.*)</div>')},
    "user-agreement": {"title": "Пользовательское соглашение", "parent": "help", "content": frag_content("help_user-agreement", r'<div class="page-content">(.*)</div>')},
    "marketing-consent": {"title": "Согласие на получение рекламы", "parent": "help", "content": frag_content("help_marketing-consent", r'<div class="page-content">(.*)</div>')},
    "contacts": {"title": "Контакты", "parent": None, "content": frag_content("contacts_main", r'<section class="page"><div class="page-content">(.*)</div></section>')},
}
for k in ("payment", "privacy-policy", "personal-data", "user-agreement", "marketing-consent"):
    if not pages[k]["content"]:
        h = open(f"{FRAG}/help_{k}.html").read()
        m = re.search(r'<h1[^>]*>.*?</h1>(.*)</section>', h, re.S)
        pages[k]["content"] = clean_html(m.group(1)) if m else clean_html(h)
    t = h1_of(f"help_{k}") if os.path.exists(f"{FRAG}/help_{k}.html") else ""
    if t:
        pages[k]["title"] = t

home = {
    "slides": [{"name": s["name"], "link": re.sub(r"https?://candybar\.ru", "", s["link"]), "desktop": photo(s["imageDesktop"]), "tablet": photo(s["imageTablet"]), "mobile": photo(s["imageMobile"])} for s in d["slider"]["data"]["slides"]],
    "popular": [{"name": c["name"], "url": c["url"], "image": photo(c["image"])} for c in d["popular"]["data"]["categories"]],
}

data = {"settings": S, "categories": cats, "products": products, "project_cats": pc_tree, "projects": projects,
        "reviews": reviews, "brands": brands, "faq": faq_groups, "vacancies": vac, "pages": pages, "home": home,
        "social": d["social"]}
json.dump(data, open(f"{IMP}/data.json", "w"), ensure_ascii=False, indent=1)
print({k: len(v) for k, v in data.items() if isinstance(v, (list, dict))})
print("cats with seo", sum(1 for c in cats if c["seo_text"]), "missing cat imgs", sum(1 for c in cats if c["image_url"] and not c["image"]))
print("products w/o images", sum(1 for p in products if not p["images"]))
print(products[0]["ai_lead"])
