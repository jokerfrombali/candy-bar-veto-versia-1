#!/usr/bin/env python3
"""
Полный парсер и архиватор сайта candybar.ru (Nuxt + Bitrix REST API).
Сохраняет:
  - SQLite БД (catalog_data/catalog.db, WAL) — возобновляемый сбор
  - Все товары (591+), категории, привязки товаров к категориям, проекты/портфолио,
    бренды, отзывы, FAQ, вакансии, статические страницы, настройки, слайдер, редиректы
  - HTML-снимки ключевых страниц сайта
  - Все уникальные фотографии и медиафайлы в оригинальном разрешении (catalog_data/photos/)
  - Экспорт в catalog.xlsx, catalog.csv (UTF-8 BOM, ';'), catalog.json и site_dump/
"""

import argparse
import csv
import hashlib
import html as html_lib
import json
import os
import re
import sqlite3
import sys
import threading
import time
from concurrent.futures import ThreadPoolExecutor, as_completed
from pathlib import Path
from urllib.parse import unquote, urljoin, urlparse

import openpyxl
import requests
from requests.adapters import HTTPAdapter
from urllib3.util.retry import Retry

SITE_BASE = "https://candybar.ru"
API_BASE = "https://backend.candybar.ru/api"
USER_AGENT = (
    "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) "
    "AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36"
)

RESIZE_CACHE_RE = re.compile(
    r"^(/upload)/resize_cache(/iblock/[^/]+)/\d+_\d+_\d+/(.+)$"
)
MEDIA_PATH_RE = re.compile(
    r"(?:https?://(?:backend\.)?candybar\.ru)?(/(?:upload|images)/[^\s\"'<>\\)]+)",
    re.IGNORECASE,
)


def make_session(timeout: int = 20) -> requests.Session:
    s = requests.Session()
    retry = Retry(
        total=4,
        backoff_factor=0.6,
        status_forcelist=[429, 500, 502, 503, 504],
        allowed_methods=["GET", "POST"],
    )
    adapter = HTTPAdapter(max_retries=retry, pool_connections=32, pool_maxsize=32)
    s.mount("https://", adapter)
    s.mount("http://", adapter)
    s.headers.update(
        {
            "User-Agent": USER_AGENT,
            "Referer": SITE_BASE + "/",
            "Accept-Language": "ru-RU,ru;q=0.9,en;q=0.8",
        }
    )
    s.request_timeout = timeout  # type: ignore[attr-defined]
    return s


_thread_local = threading.local()


def get_session(timeout: int = 20) -> requests.Session:
    sess = getattr(_thread_local, "session", None)
    if sess is None:
        sess = make_session(timeout=timeout)
        _thread_local.session = sess
    return sess


def init_db(db_path: Path) -> sqlite3.Connection:
    conn = sqlite3.connect(str(db_path), timeout=60, check_same_thread=False)
    conn.execute("PRAGMA journal_mode=WAL;")
    conn.execute("PRAGMA synchronous=NORMAL;")
    conn.executescript(
        """
        CREATE TABLE IF NOT EXISTS meta (
            key TEXT PRIMARY KEY,
            json_value TEXT
        );

        CREATE TABLE IF NOT EXISTS categories (
            id TEXT PRIMARY KEY,
            code TEXT,
            parent_id TEXT,
            depth INTEGER,
            name TEXT,
            full_path TEXT,
            description TEXT,
            image TEXT,
            raw_json TEXT
        );

        CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY,
            code TEXT UNIQUE,
            status TEXT,
            name TEXT,
            artikul TEXT,
            path TEXT,
            price_base REAL,
            price_total REAL,
            weight REAL,
            min_part INTEGER,
            can_buy INTEGER,
            categories_json TEXT,
            props_json TEXT,
            preview_text TEXT,
            detail_text TEXT,
            seo_json TEXT,
            images_json TEXT,
            raw_json TEXT,
            error TEXT
        );

        CREATE TABLE IF NOT EXISTS projects (
            code TEXT PRIMARY KEY,
            id TEXT,
            status TEXT,
            name TEXT,
            category_code TEXT,
            category_name TEXT,
            description TEXT,
            images_json TEXT,
            raw_json TEXT,
            error TEXT
        );

        CREATE TABLE IF NOT EXISTS brands (
            id TEXT PRIMARY KEY,
            name TEXT,
            text TEXT,
            preview_image TEXT,
            detail_image TEXT,
            raw_json TEXT
        );

        CREATE TABLE IF NOT EXISTS reviews (
            id TEXT PRIMARY KEY,
            name TEXT,
            text TEXT,
            date TEXT,
            rating TEXT,
            raw_json TEXT
        );

        CREATE TABLE IF NOT EXISTS pages (
            url TEXT PRIMARY KEY,
            status TEXT,
            http_code INTEGER,
            title TEXT,
            html TEXT,
            error TEXT
        );

        CREATE TABLE IF NOT EXISTS images (
            url TEXT PRIMARY KEY,
            fallback_url TEXT,
            source_type TEXT,
            local_rel_path TEXT,
            status TEXT,
            size_bytes INTEGER,
            content_type TEXT,
            error TEXT
        );
        """
    )
    conn.commit()
    return conn


def normalize_media_url(raw_url: str) -> tuple[str, str]:
    """Return (primary_original_url, fallback_url)."""
    if not raw_url or not isinstance(raw_url, str):
        return "", ""
    u = html_lib.unescape(raw_url.strip())
    if not u or u.startswith("data:") or u.startswith("mailto:") or u.startswith("tel:"):
        return "", ""
    # Strip trailing punctuation from regex matches
    u = u.rstrip(".,;'\")")
    if u.startswith("//"):
        u = "https:" + u
    elif u.startswith("/"):
        u = SITE_BASE + u
    elif not u.startswith("http"):
        return "", ""

    parsed = urlparse(u)
    if parsed.netloc not in ("candybar.ru", "www.candybar.ru", "backend.candybar.ru"):
        return "", ""

    path = parsed.path
    # Convert resize_cache to original iblock path
    m = RESIZE_CACHE_RE.match(path)
    if m:
        orig_path = f"{m.group(1)}{m.group(2)}/{m.group(3)}"
        orig_url = f"{SITE_BASE}{orig_path}"
        fallback_url = f"{SITE_BASE}{path}"
        return orig_url, fallback_url

    clean_url = f"{SITE_BASE}{path}"
    if parsed.query:
        clean_url += f"?{parsed.query}"
    return clean_url, ""


def extract_media_from_obj(obj, found: dict[str, tuple[str, str]], source_type: str):
    """Recursively find all /upload/ and /images/ URLs in any JSON object or HTML string."""
    if obj is None:
        return
    if isinstance(obj, str):
        # Direct path
        if obj.startswith("/upload/") or obj.startswith("/images/") or "candybar.ru/upload/" in obj or "candybar.ru/images/" in obj:
            prim, fb = normalize_media_url(obj)
            if prim and prim not in found:
                found[prim] = (fb, source_type)
        # Embedded in HTML/text
        if "/upload/" in obj or "/images/" in obj:
            for m in MEDIA_PATH_RE.findall(obj):
                prim, fb = normalize_media_url(m)
                if prim and prim not in found:
                    found[prim] = (fb, source_type)
    elif isinstance(obj, list):
        for item in obj:
            extract_media_from_obj(item, found, source_type)
    elif isinstance(obj, dict):
        for k, v in obj.items():
            # Skip imagesSmall if images is present to avoid redundant fallback entries,
            # though normalize_media_url maps them to the same original anyway.
            extract_media_from_obj(v, found, source_type)


def flatten_categories(nodes: list, parent_path: str = "", parent_id: str = "0") -> list[dict]:
    out = []
    for n in nodes or []:
        cid = str(n.get("id", ""))
        code = str(n.get("code", ""))
        full_path = f"{parent_path}/{code}" if parent_path else f"/catalog/{code}"
        out.append(
            {
                "id": cid,
                "code": code,
                "parent_id": str(n.get("parentId", parent_id)),
                "depth": int(n.get("depth", 1) or 1),
                "name": n.get("name", ""),
                "full_path": full_path,
                "description": n.get("description", "") or "",
                "image": n.get("image") or n.get("previewImage") or n.get("detailImage") or "",
                "raw": n,
            }
        )
        if n.get("children"):
            out.extend(flatten_categories(n["children"], full_path, cid))
    return out


def flatten_project_cats(nodes: list, parent_path: str = "") -> list[dict]:
    out = []
    for n in nodes or []:
        code = str(n.get("code", ""))
        full_path = f"{parent_path}/{code}" if parent_path else f"/projects/{code}"
        out.append({"id": str(n.get("id", "")), "code": code, "name": n.get("name", ""), "full_path": full_path, "raw": n})
        if n.get("children"):
            out.extend(flatten_project_cats(n["children"], full_path))
    return out


def fetch_meta_endpoints(conn: sqlite3.Connection, timeout: int):
    sess = make_session(timeout=timeout)
    endpoints = {
        "menu": "/main/menu/",
        "slider": "/main/slider/",
        "popular": "/main/popular/",
        "faq": "/main/faq/",
        "vac": "/main/vac/",
        "settings": "/main/settings/",
        "social": "/main/social/",
        "redirects": "/main/redirects/",
        "project_categories": "/projects/categories/",
    }
    results = {}
    for key, ep in endpoints.items():
        r = sess.get(API_BASE + ep, timeout=timeout)
        r.raise_for_status()
        data = r.json()
        results[key] = data
        conn.execute(
            "INSERT OR REPLACE INTO meta (key, json_value) VALUES (?, ?)",
            (key, json.dumps(data, ensure_ascii=False)),
        )
        print(f"  [meta] {key}: OK ({len(r.text):,} bytes)")
    conn.commit()

    # Save catalog categories
    catalog_tree = results["menu"].get("data", {}).get("catalog", [])
    flat_cats = flatten_categories(catalog_tree)
    for c in flat_cats:
        conn.execute(
            """
            INSERT OR REPLACE INTO categories
            (id, code, parent_id, depth, name, full_path, description, image, raw_json)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            """,
            (
                c["id"],
                c["code"],
                c["parent_id"],
                c["depth"],
                c["name"],
                c["full_path"],
                c["description"],
                c["image"],
                json.dumps(c["raw"], ensure_ascii=False),
            ),
        )
    conn.commit()
    print(f"  [categories] saved {len(flat_cats)} catalog categories/subcategories")
    return results, flat_cats


def fetch_all_products(conn: sqlite3.Connection, flat_cats: list[dict], workers: int, timeout: int):
    sess = make_session(timeout=timeout)

    # 1. Fetch complete product list via pagination
    all_list_products: dict[str, dict] = {}
    page = 1
    per_page = 100
    while True:
        r = sess.post(
            API_BASE + "/catalog/list/",
            json={"pagen": {"page": page, "perPage": per_page}},
            timeout=timeout,
        )
        r.raise_for_status()
        payload = r.json()
        data = payload.get("data") or {}
        prods = data.get("products") or []
        total = data.get("total", 0)
        for p in prods:
            code = p.get("code")
            if code:
                all_list_products[code] = p
        print(f"  [catalog/list] page {page}: got {len(prods)} (collected {len(all_list_products)}/{total})")
        if not prods or len(all_list_products) >= total or len(prods) < per_page:
            break
        page += 1

    # 2. Map every product to all its categories/subcategories
    prod_cats: dict[str, list[dict]] = {code: [] for code in all_list_products}
    print(f"  [category-mapping] scanning {len(flat_cats)} categories with {workers} workers...")

    def fetch_cat_products(cat: dict):
        s = get_session(timeout)
        codes = []
        pg = 1
        while True:
            resp = s.post(
                API_BASE + "/catalog/list/",
                json={"filter": {"categoryCode": cat["code"]}, "pagen": {"page": pg, "perPage": 100}},
                timeout=timeout,
            )
            if resp.status_code != 200:
                break
            js = resp.json()
            if not js.get("success"):
                break
            d = js.get("data") or {}
            items = d.get("products") or []
            for it in items:
                c = it.get("code")
                if c:
                    codes.append(c)
                    if c not in all_list_products:
                        all_list_products[c] = it
            tot = d.get("total", 0)
            if not items or len(codes) >= tot or len(items) < 100:
                break
            pg += 1
        return cat, codes

    with ThreadPoolExecutor(max_workers=workers) as ex:
        futs = [ex.submit(fetch_cat_products, c) for c in flat_cats]
        for fut in as_completed(futs):
            cat, codes = fut.result()
            cat_info = {"id": cat["id"], "code": cat["code"], "name": cat["name"], "full_path": cat["full_path"]}
            for code in codes:
                prod_cats.setdefault(code, []).append(cat_info)

    print(f"  [category-mapping] total unique products discovered: {len(all_list_products)}")

    # 3. Fetch full product details via GET /catalog/product/<code>/ (skip already ok)
    existing_ok = set(
        row[0] for row in conn.execute("SELECT code FROM products WHERE status='ok'").fetchall()
    )
    to_fetch = [code for code in all_list_products if code not in existing_ok]
    print(f"  [product-details] fetching {len(to_fetch)} products ({len(existing_ok)} already ok)...")

    def fetch_one_product(code: str):
        s = get_session(timeout)
        try:
            resp = s.get(f"{API_BASE}/catalog/product/{code}/", timeout=timeout)
            if resp.status_code == 200:
                js = resp.json()
                if js.get("success") and js.get("data"):
                    return code, "ok", js["data"], ""
            # Fallback to list item if detail fails
            return code, "ok_list_only", all_list_products[code], f"detail HTTP {resp.status_code}"
        except Exception as e:
            return code, "error", all_list_products.get(code, {}), str(e)

    done = 0
    with ThreadPoolExecutor(max_workers=workers) as ex:
        futs = [ex.submit(fetch_one_product, c) for c in to_fetch]
        for fut in as_completed(futs):
            code, status, pdata, err = fut.result()
            cats = prod_cats.get(code, [])
            # Merge any missing fields from list item
            list_item = all_list_products.get(code, {})
            if isinstance(pdata, dict) and isinstance(list_item, dict):
                merged = dict(list_item)
                merged.update({k: v for k, v in pdata.items() if v is not None})
            else:
                merged = list_item

            price = merged.get("price") or {}
            imgs = []
            for field in ("previewImage", "detailImage"):
                if merged.get(field):
                    imgs.append(merged[field])
            for im in merged.get("images") or []:
                if im and im not in imgs:
                    imgs.append(im)

            conn.execute(
                """
                INSERT OR REPLACE INTO products
                (id, code, status, name, artikul, path, price_base, price_total, weight,
                 min_part, can_buy, categories_json, props_json, preview_text, detail_text,
                 seo_json, images_json, raw_json, error)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                """,
                (
                    merged.get("id"),
                    code,
                    status,
                    merged.get("name", ""),
                    merged.get("artikul", ""),
                    merged.get("path", f"/product/{code}"),
                    price.get("base"),
                    price.get("total"),
                    merged.get("weight"),
                    merged.get("minPart"),
                    1 if merged.get("canBuy") else 0,
                    json.dumps(cats, ensure_ascii=False),
                    json.dumps(merged.get("props") or {}, ensure_ascii=False),
                    merged.get("previewText") or "",
                    merged.get("detailText") or "",
                    json.dumps(merged.get("seo") or {}, ensure_ascii=False),
                    json.dumps(imgs, ensure_ascii=False),
                    json.dumps(merged, ensure_ascii=False),
                    err,
                ),
            )
            done += 1
            if done % 100 == 0 or done == len(to_fetch):
                conn.commit()
                print(f"    [product-details] {done}/{len(to_fetch)}")

    # Update categories_json for already-ok products too
    for code, cats in prod_cats.items():
        if code in existing_ok:
            conn.execute(
                "UPDATE products SET categories_json=? WHERE code=?",
                (json.dumps(cats, ensure_ascii=False), code),
            )
    conn.commit()


def fetch_all_projects(conn: sqlite3.Connection, project_cats_raw: list, workers: int, timeout: int):
    flat_pcats = flatten_project_cats(project_cats_raw)
    print(f"  [projects] scanning {len(flat_pcats)} project categories...")
    discovered: dict[str, dict] = {}

    sess = make_session(timeout=timeout)
    for pc in flat_pcats:
        pg = 1
        while True:
            r = sess.post(
                API_BASE + "/projects/list/",
                json={"filter": {"categoryCode": pc["code"]}, "pagen": {"page": pg, "perPage": 100}},
                timeout=timeout,
            )
            if r.status_code != 200:
                break
            js = r.json()
            if not js.get("success"):
                break
            d = js.get("data") or {}
            items = d.get("project") or d.get("projects") or []
            for it in items:
                code = it.get("code")
                if code and code not in discovered:
                    it["_categoryCode"] = pc["code"]
                    it["_categoryName"] = it.get("categoryName") or pc["name"]
                    discovered[code] = it
            tot = d.get("total", 0)
            if not items or len(items) < 100 or pg * 100 >= tot:
                break
            pg += 1

    print(f"  [projects] discovered {len(discovered)} unique projects, fetching details...")

    def fetch_one_project(code: str):
        s = get_session(timeout)
        base_item = discovered[code]
        try:
            r = s.get(f"{API_BASE}/projects/detail/{code}/", timeout=timeout)
            if r.status_code == 200:
                js = r.json()
                if js.get("success") and js.get("data"):
                    merged = dict(base_item)
                    merged.update(js["data"])
                    return code, "ok", merged, ""
            return code, "ok_list_only", base_item, f"HTTP {r.status_code}"
        except Exception as e:
            return code, "error", base_item, str(e)

    with ThreadPoolExecutor(max_workers=workers) as ex:
        futs = [ex.submit(fetch_one_project, c) for c in discovered]
        for fut in as_completed(futs):
            code, status, pdata, err = fut.result()
            imgs = []
            for field in ("previewImage", "detailImage", "image"):
                if pdata.get(field) and pdata[field] not in imgs:
                    imgs.append(pdata[field])
            for im in (pdata.get("images") or []) + (pdata.get("gallery") or []):
                if isinstance(im, str) and im not in imgs:
                    imgs.append(im)
                elif isinstance(im, dict):
                    for v in im.values():
                        if isinstance(v, str) and v.startswith("/") and v not in imgs:
                            imgs.append(v)
            conn.execute(
                """
                INSERT OR REPLACE INTO projects
                (code, id, status, name, category_code, category_name, description, images_json, raw_json, error)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                """,
                (
                    code,
                    str(pdata.get("id", "")),
                    status,
                    pdata.get("name", ""),
                    pdata.get("_categoryCode", ""),
                    pdata.get("categoryName") or pdata.get("_categoryName", ""),
                    pdata.get("detailText") or pdata.get("previewText") or pdata.get("text") or "",
                    json.dumps(imgs, ensure_ascii=False),
                    json.dumps(pdata, ensure_ascii=False),
                    err,
                ),
            )
    conn.commit()
    print(f"  [projects] saved {len(discovered)} projects")


def fetch_all_brands_and_reviews(conn: sqlite3.Connection, timeout: int):
    sess = make_session(timeout=timeout)

    # Brands
    page = 1
    brands_count = 0
    while True:
        r = sess.post(API_BASE + "/brand/list/", json={"pagen": {"page": page, "perPage": 50}}, timeout=timeout)
        r.raise_for_status()
        d = r.json().get("data") or {}
        items = d.get("brands") or []
        total = d.get("total", 0)
        for b in items:
            bid = str(b.get("id", ""))
            # Fetch detail if available
            detail = dict(b)
            try:
                rd = sess.get(f"{API_BASE}/brand/detail/{bid}/", timeout=timeout)
                if rd.status_code == 200 and rd.json().get("success") and rd.json().get("data"):
                    detail.update(rd.json()["data"])
            except Exception:
                pass
            conn.execute(
                """
                INSERT OR REPLACE INTO brands (id, name, text, preview_image, detail_image, raw_json)
                VALUES (?, ?, ?, ?, ?, ?)
                """,
                (
                    bid,
                    detail.get("name", ""),
                    detail.get("text") or detail.get("detailText") or "",
                    detail.get("previewImage", ""),
                    detail.get("detailImage", ""),
                    json.dumps(detail, ensure_ascii=False),
                ),
            )
            brands_count += 1
        if not items or brands_count >= total or len(items) < 50:
            break
        page += 1
    conn.commit()
    print(f"  [brands] saved {brands_count} brands")

    # Reviews
    page = 1
    reviews_count = 0
    while True:
        r = sess.post(API_BASE + "/review/list/", json={"pagen": {"page": page, "perPage": 50}}, timeout=timeout)
        r.raise_for_status()
        d = r.json().get("data") or {}
        items = d.get("reviews") or []
        total = d.get("total", 0)
        for rv in items:
            conn.execute(
                """
                INSERT OR REPLACE INTO reviews (id, name, text, date, rating, raw_json)
                VALUES (?, ?, ?, ?, ?, ?)
                """,
                (
                    str(rv.get("id", "")),
                    rv.get("name", ""),
                    rv.get("text", ""),
                    str(rv.get("date", "")),
                    str(rv.get("rating", "")),
                    json.dumps(rv, ensure_ascii=False),
                ),
            )
            reviews_count += 1
        if not items or reviews_count >= total or len(items) < 50:
            break
        page += 1
    conn.commit()
    print(f"  [reviews] saved {reviews_count} reviews")


def fetch_html_snapshots(conn: sqlite3.Connection, menu_data: dict, timeout: int):
    urls = [
        SITE_BASE + "/",
        SITE_BASE + "/catalog/",
        SITE_BASE + "/projects/",
        SITE_BASE + "/brands/",
        SITE_BASE + "/reviews/",
        SITE_BASE + "/contacts/",
        SITE_BASE + "/info/faq",
        SITE_BASE + "/info/vacancy",
        SITE_BASE + "/help/company",
        SITE_BASE + "/help/delivery/",
        SITE_BASE + "/help/privacy-policy",
        SITE_BASE + "/help/personal-data",
        SITE_BASE + "/help/user-agreement",
        SITE_BASE + "/help/marketing-consent",
    ]
    # Add static pages from menu
    for group in menu_data.get("data", {}).get("static", []) or []:
        for ch in group.get("children", []) or []:
            code = ch.get("code")
            gcode = group.get("code")
            if code and gcode:
                u = f"{SITE_BASE}/{gcode}/{code}"
                if u not in urls:
                    urls.append(u)

    sess = make_session(timeout=timeout)
    title_re = re.compile(r"<title>(.*?)</title>", re.IGNORECASE | re.DOTALL)
    for u in urls:
        try:
            r = sess.get(u, timeout=timeout)
            m = title_re.search(r.text)
            title = html_lib.unescape(m.group(1).strip()) if m else ""
            conn.execute(
                "INSERT OR REPLACE INTO pages (url, status, http_code, title, html, error) VALUES (?, ?, ?, ?, ?, ?)",
                (u, "ok" if r.status_code == 200 else "http_err", r.status_code, title, r.text, ""),
            )
        except Exception as e:
            conn.execute(
                "INSERT OR REPLACE INTO pages (url, status, http_code, title, html, error) VALUES (?, ?, ?, ?, ?, ?)",
                (u, "error", 0, "", "", str(e)),
            )
    conn.commit()
    print(f"  [pages] saved {len(urls)} HTML snapshots")


def collect_and_download_images(conn: sqlite3.Connection, out_dir: Path, img_workers: int, timeout: int):
    found: dict[str, tuple[str, str]] = {}

    # Scan meta
    for key, val in conn.execute("SELECT key, json_value FROM meta").fetchall():
        extract_media_from_obj(json.loads(val), found, f"meta:{key}")

    # Scan categories
    for (raw,) in conn.execute("SELECT raw_json FROM categories").fetchall():
        extract_media_from_obj(json.loads(raw), found, "category")

    # Scan products
    for (raw,) in conn.execute("SELECT raw_json FROM products").fetchall():
        extract_media_from_obj(json.loads(raw), found, "product")

    # Scan projects
    for (raw,) in conn.execute("SELECT raw_json FROM projects").fetchall():
        extract_media_from_obj(json.loads(raw), found, "project")

    # Scan brands
    for (raw,) in conn.execute("SELECT raw_json FROM brands").fetchall():
        extract_media_from_obj(json.loads(raw), found, "brand")

    # Scan reviews
    for (raw,) in conn.execute("SELECT raw_json FROM reviews").fetchall():
        extract_media_from_obj(json.loads(raw), found, "review")

    # Scan HTML snapshots for /images/ and /upload/
    for (html_text,) in conn.execute("SELECT html FROM pages WHERE status='ok'").fetchall():
        extract_media_from_obj(html_text, found, "page")

    # Insert new URLs into images table
    for url, (fb, stype) in found.items():
        conn.execute(
            """
            INSERT OR IGNORE INTO images (url, fallback_url, source_type, local_rel_path, status, size_bytes, content_type, error)
            VALUES (?, ?, ?, '', 'pending', 0, '', '')
            """,
            (url, fb, stype),
        )
    conn.commit()

    # Determine pending/error images
    rows = conn.execute(
        "SELECT url, fallback_url, local_rel_path, status FROM images"
    ).fetchall()
    photos_root = out_dir / "photos"
    photos_root.mkdir(parents=True, exist_ok=True)

    to_download = []
    for url, fb, rel_path, status in rows:
        if status == "ok" and rel_path and (out_dir / rel_path).is_file():
            continue
        to_download.append((url, fb))

    print(f"  [images] total unique media URLs: {len(rows)}, to download: {len(to_download)}")

    def safe_filename(url: str) -> tuple[str, str]:
        h = hashlib.sha1(url.encode("utf-8")).hexdigest()
        subdir = h[:2]
        path_part = unquote(urlparse(url).path)
        base = os.path.basename(path_part) or "file"
        base = re.sub(r"[^A-Za-z0-9._\-\u0400-\u04FF]+", "_", base)
        if len(base) > 90:
            stem, ext = os.path.splitext(base)
            base = stem[:80] + ext
        return subdir, f"{h[:10]}_{base}"

    def download_one(item: tuple[str, str]):
        url, fb = item
        s = get_session(timeout)
        subdir, fname = safe_filename(url)
        rel_path = f"photos/{subdir}/{fname}"
        dest = out_dir / rel_path
        dest.parent.mkdir(parents=True, exist_ok=True)

        candidates = [url] + ([fb] if fb and fb != url else [])
        last_err = ""
        for cand in candidates:
            try:
                r = s.get(cand, timeout=timeout, stream=True)
                if r.status_code == 200:
                    ct = r.headers.get("Content-Type", "")
                    tmp = dest.with_suffix(dest.suffix + ".part")
                    size = 0
                    with open(tmp, "wb") as f:
                        for chunk in r.iter_content(chunk_size=65536):
                            if chunk:
                                f.write(chunk)
                                size += len(chunk)
                    if size == 0:
                        tmp.unlink(missing_ok=True)
                        last_err = "empty response"
                        continue
                    tmp.replace(dest)
                    return url, rel_path, "ok", size, ct, ""
                else:
                    last_err = f"HTTP {r.status_code} ({cand})"
            except Exception as e:
                last_err = f"{e} ({cand})"
        return url, "", "error", 0, "", last_err

    done = 0
    ok_cnt = 0
    err_cnt = 0
    with ThreadPoolExecutor(max_workers=img_workers) as ex:
        futs = [ex.submit(download_one, it) for it in to_download]
        for fut in as_completed(futs):
            url, rel_path, status, size, ct, err = fut.result()
            conn.execute(
                """
                UPDATE images SET local_rel_path=?, status=?, size_bytes=?, content_type=?, error=?
                WHERE url=?
                """,
                (rel_path, status, size, ct, err, url),
            )
            done += 1
            if status == "ok":
                ok_cnt += 1
            else:
                err_cnt += 1
            if done % 150 == 0 or done == len(to_download):
                conn.commit()
                print(f"    [images] {done}/{len(to_download)} (ok={ok_cnt}, err={err_cnt})")
    conn.commit()


def export_all(conn: sqlite3.Connection, out_dir: Path):
    dump_dir = out_dir / "site_dump"
    dump_dir.mkdir(parents=True, exist_ok=True)
    html_dir = dump_dir / "html_snapshots"
    html_dir.mkdir(parents=True, exist_ok=True)

    # Image lookup map
    img_map = {
        row[0]: row[1]
        for row in conn.execute("SELECT url, local_rel_path FROM images WHERE status='ok'").fetchall()
    }

    def map_img_list(urls):
        out = []
        for u in urls or []:
            prim, _ = normalize_media_url(u)
            if prim:
                out.append({"url": prim, "local_path": img_map.get(prim, "")})
        return out

    # 1. Dump meta JSONs
    meta_all = {}
    for key, val in conn.execute("SELECT key, json_value FROM meta").fetchall():
        parsed = json.loads(val)
        meta_all[key] = parsed
        (dump_dir / f"{key}.json").write_text(
            json.dumps(parsed, ensure_ascii=False, indent=2), encoding="utf-8"
        )

    # 2. Dump HTML snapshots
    for url, status, http_code, title, html_text in conn.execute(
        "SELECT url, status, http_code, title, html FROM pages"
    ).fetchall():
        slug = urlparse(url).path.strip("/").replace("/", "__") or "index"
        (html_dir / f"{slug}.html").write_text(html_text or "", encoding="utf-8")

    # 3. Load structured tables
    categories = [
        {
            "id": r[0],
            "code": r[1],
            "parent_id": r[2],
            "depth": r[3],
            "name": r[4],
            "full_path": r[5],
            "description": r[6],
            "image": r[7],
        }
        for r in conn.execute(
            "SELECT id, code, parent_id, depth, name, full_path, description, image FROM categories ORDER BY depth, id"
        ).fetchall()
    ]

    products = []
    for r in conn.execute(
        """
        SELECT id, code, status, name, artikul, path, price_base, price_total, weight,
               min_part, can_buy, categories_json, props_json, preview_text, detail_text,
               seo_json, images_json
        FROM products ORDER BY id
        """
    ).fetchall():
        cats = json.loads(r[11] or "[]")
        props = json.loads(r[12] or "{}")
        seo = json.loads(r[15] or "{}")
        imgs = json.loads(r[16] or "[]")
        products.append(
            {
                "id": r[0],
                "code": r[1],
                "status": r[2],
                "name": r[3],
                "artikul": r[4],
                "url": SITE_BASE + (r[5] or f"/product/{r[1]}"),
                "price_base": r[6],
                "price_total": r[7],
                "weight": r[8],
                "min_part": r[9],
                "can_buy": bool(r[10]),
                "categories": cats,
                "category_names": " | ".join(c["name"] for c in cats),
                "category_paths": " | ".join(c["full_path"] for c in cats),
                "props": props,
                "preview_text": r[13] or "",
                "detail_text": r[14] or "",
                "seo": seo,
                "images": map_img_list(imgs),
            }
        )

    projects = []
    for r in conn.execute(
        "SELECT code, id, status, name, category_code, category_name, description, images_json FROM projects ORDER BY id"
    ).fetchall():
        imgs = json.loads(r[7] or "[]")
        projects.append(
            {
                "code": r[0],
                "id": r[1],
                "status": r[2],
                "name": r[3],
                "url": f"{SITE_BASE}/project/{r[0]}",
                "category_code": r[4],
                "category_name": r[5],
                "description": r[6] or "",
                "images": map_img_list(imgs),
            }
        )

    brands = [
        {
            "id": r[0],
            "name": r[1],
            "text": r[2],
            "preview_image": r[3],
            "detail_image": r[4],
        }
        for r in conn.execute("SELECT id, name, text, preview_image, detail_image FROM brands ORDER BY id").fetchall()
    ]

    reviews = [
        {"id": r[0], "name": r[1], "text": r[2], "date": r[3], "rating": r[4]}
        for r in conn.execute("SELECT id, name, text, date, rating FROM reviews ORDER BY id").fetchall()
    ]

    # Save catalog.json (complete structured export)
    full_json = {
        "site": SITE_BASE,
        "exported_at": time.strftime("%Y-%m-%d %H:%M:%S"),
        "stats": {
            "categories": len(categories),
            "products": len(products),
            "projects": len(projects),
            "brands": len(brands),
            "reviews": len(reviews),
            "images_ok": len(img_map),
        },
        "settings": meta_all.get("settings"),
        "slider": meta_all.get("slider"),
        "popular": meta_all.get("popular"),
        "social": meta_all.get("social"),
        "redirects": meta_all.get("redirects"),
        "faq": meta_all.get("faq"),
        "vacancies": meta_all.get("vac"),
        "categories": categories,
        "products": products,
        "projects": projects,
        "brands": brands,
        "reviews": reviews,
    }
    (out_dir / "catalog.json").write_text(
        json.dumps(full_json, ensure_ascii=False, indent=2), encoding="utf-8"
    )

    # Save catalog.csv (UTF-8 BOM, ';')
    csv_fields = [
        "id",
        "code",
        "artikul",
        "name",
        "url",
        "price_base",
        "price_total",
        "weight",
        "min_part",
        "can_buy",
        "category_names",
        "category_paths",
        "props_json",
        "preview_text",
        "detail_text",
        "image_urls",
        "image_local_paths",
    ]
    with open(out_dir / "catalog.csv", "w", encoding="utf-8-sig", newline="") as f:
        w = csv.DictWriter(f, fieldnames=csv_fields, delimiter=";")
        w.writeheader()
        for p in products:
            w.writerow(
                {
                    "id": p["id"],
                    "code": p["code"],
                    "artikul": p["artikul"],
                    "name": p["name"],
                    "url": p["url"],
                    "price_base": p["price_base"],
                    "price_total": p["price_total"],
                    "weight": p["weight"],
                    "min_part": p["min_part"],
                    "can_buy": "Да" if p["can_buy"] else "Нет",
                    "category_names": p["category_names"],
                    "category_paths": p["category_paths"],
                    "props_json": json.dumps(p["props"], ensure_ascii=False),
                    "preview_text": p["preview_text"],
                    "detail_text": p["detail_text"],
                    "image_urls": " | ".join(i["url"] for i in p["images"]),
                    "image_local_paths": " | ".join(i["local_path"] for i in p["images"]),
                }
            )

    # Save catalog.xlsx (write_only=True)
    wb = openpyxl.Workbook(write_only=True)

    ws_prod = wb.create_sheet("Товары")
    ws_prod.append(
        [
            "ID",
            "Код",
            "Артикул",
            "Название",
            "URL",
            "Цена базовая",
            "Цена итого",
            "Вес (г)",
            "Мин. партия",
            "В наличии",
            "Категории",
            "Пути категорий",
            "Характеристики",
            "Краткое описание",
            "Полное описание",
            "SEO Title",
            "SEO Description",
            "Кол-во фото",
            "URL фото",
            "Локальные пути фото",
        ]
    )
    for p in products:
        props_str = "; ".join(
            f"{k}: {v}" for k, v in (p["props"] or {}).items()
        )
        seo = p["seo"] or {}
        ws_prod.append(
            [
                p["id"],
                p["code"],
                p["artikul"],
                p["name"],
                p["url"],
                p["price_base"],
                p["price_total"],
                p["weight"],
                p["min_part"],
                "Да" if p["can_buy"] else "Нет",
                p["category_names"],
                p["category_paths"],
                props_str,
                p["preview_text"],
                p["detail_text"],
                seo.get("title", ""),
                seo.get("description", ""),
                len(p["images"]),
                " | ".join(i["url"] for i in p["images"]),
                " | ".join(i["local_path"] for i in p["images"]),
            ]
        )

    ws_cat = wb.create_sheet("Категории")
    ws_cat.append(["ID", "Parent ID", "Глубина", "Код", "Название", "Путь", "Фото", "Описание"])
    for c in categories:
        ws_cat.append([c["id"], c["parent_id"], c["depth"], c["code"], c["name"], c["full_path"], c["image"], c["description"]])

    ws_proj = wb.create_sheet("Проекты")
    ws_proj.append(["ID", "Код", "Название", "Категория", "URL", "Описание", "Кол-во фото", "URL фото", "Локальные пути фото"])
    for pr in projects:
        ws_proj.append(
            [
                pr["id"],
                pr["code"],
                pr["name"],
                pr["category_name"],
                pr["url"],
                pr["description"],
                len(pr["images"]),
                " | ".join(i["url"] for i in pr["images"]),
                " | ".join(i["local_path"] for i in pr["images"]),
            ]
        )

    ws_br = wb.create_sheet("Бренды")
    ws_br.append(["ID", "Название", "Описание", "Preview Image", "Detail Image"])
    for b in brands:
        ws_br.append([b["id"], b["name"], b["text"], b["preview_image"], b["detail_image"]])

    ws_rev = wb.create_sheet("Отзывы")
    ws_rev.append(["ID", "Автор", "Дата", "Рейтинг", "Текст"])
    for rv in reviews:
        ws_rev.append([rv["id"], rv["name"], rv["date"], rv["rating"], rv["text"]])

    ws_red = wb.create_sheet("Редиректы")
    ws_red.append(["From", "To", "Status"])
    for rd in (meta_all.get("redirects", {}).get("data") or []):
        ws_red.append([rd.get("from", ""), rd.get("to", ""), rd.get("status", "")])

    wb.save(out_dir / "catalog.xlsx")
    print("  [export] saved catalog.xlsx, catalog.csv, catalog.json, site_dump/")


def main():
    parser = argparse.ArgumentParser(description="Full scraper for candybar.ru")
    parser.add_argument("--out", default="catalog_data", help="Output directory")
    parser.add_argument("--workers", type=int, default=12, help="API worker threads")
    parser.add_argument("--img-workers", type=int, default=16, help="Image download threads")
    parser.add_argument("--timeout", type=int, default=25, help="HTTP timeout seconds")
    args = parser.parse_args()

    out_dir = Path(args.out).resolve()
    out_dir.mkdir(parents=True, exist_ok=True)
    db_path = out_dir / "catalog.db"
    conn = init_db(db_path)

    t0 = time.time()
    print("=== 1. Meta & Categories ===")
    meta_results, flat_cats = fetch_meta_endpoints(conn, args.timeout)

    print("=== 2. Catalog Products ===")
    fetch_all_products(conn, flat_cats, args.workers, args.timeout)

    print("=== 3. Projects / Portfolio ===")
    fetch_all_projects(conn, meta_results.get("project_categories") or [], args.workers, args.timeout)

    print("=== 4. Brands & Reviews ===")
    fetch_all_brands_and_reviews(conn, args.timeout)

    print("=== 5. HTML Snapshots ===")
    fetch_html_snapshots(conn, meta_results.get("menu") or {}, args.timeout)

    print("=== 6. Downloading All Original Photos & Media ===")
    collect_and_download_images(conn, out_dir, args.img_workers, args.timeout)

    print("=== 7. Exporting Tables & Dumps ===")
    export_all(conn, out_dir)

    # Final summary
    stats = {
        "categories": conn.execute("SELECT COUNT(*) FROM categories").fetchone()[0],
        "products_ok": conn.execute("SELECT COUNT(*) FROM products WHERE status LIKE 'ok%'").fetchone()[0],
        "products_err": conn.execute("SELECT COUNT(*) FROM products WHERE status='error'").fetchone()[0],
        "projects_ok": conn.execute("SELECT COUNT(*) FROM projects WHERE status LIKE 'ok%'").fetchone()[0],
        "projects_err": conn.execute("SELECT COUNT(*) FROM projects WHERE status='error'").fetchone()[0],
        "brands": conn.execute("SELECT COUNT(*) FROM brands").fetchone()[0],
        "reviews": conn.execute("SELECT COUNT(*) FROM reviews").fetchone()[0],
        "pages_ok": conn.execute("SELECT COUNT(*) FROM pages WHERE status='ok'").fetchone()[0],
        "images_ok": conn.execute("SELECT COUNT(*) FROM images WHERE status='ok'").fetchone()[0],
        "images_err": conn.execute("SELECT COUNT(*) FROM images WHERE status='error'").fetchone()[0],
        "images_bytes": conn.execute("SELECT COALESCE(SUM(size_bytes), 0) FROM images WHERE status='ok'").fetchone()[0],
    }
    elapsed = time.time() - t0
    print(f"\n=== DONE in {elapsed:.1f}s ===")
    print(json.dumps(stats, ensure_ascii=False, indent=2))
    conn.close()


if __name__ == "__main__":
    main()
