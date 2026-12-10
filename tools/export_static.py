"""Статическая копия локального WordPress для GitHub Pages.

python3 -I tools/export_static.py
Обходит http://localhost:8090, сохраняет страницы как <путь>/index.html,
скачивает только используемые ресурсы и переписывает ссылки под BASE.
"""
import concurrent.futures as cf
import os
import re
import shutil
import sys
import urllib.parse
import urllib.request

SRC = "http://localhost:8090"
BASE = "/candy-bar-veto-versia-1"
SITE = "https://jokerfrombali.github.io" + BASE
OUT = sys.argv[1] if len(sys.argv) > 1 else "/Users/macbookm4/candybar/site"

SKIP = re.compile(r"^/(wp-admin|wp-json|wp-login|xmlrpc|cart|checkout|personal|feed|comments|product-tag)|[?#]|/feed/|\.xml$|/embed/")
ATTR = re.compile(r'''(\s(?:href|src|data-src|xlink:href|action|data-more|content)=)(["'])(.*?)\2''', re.S)
SRCSET = re.compile(r'''(\ssrcset=)(["'])(.*?)\2''', re.S)
CSSURL = re.compile(r'''url\((['"]?)(.*?)\1\)''')


def fetch(path):
    req = urllib.request.Request(SRC + path, headers={"User-Agent": "static-export"})
    try:
        with urllib.request.urlopen(req, timeout=60) as r:
            return r.status, r.headers.get("Content-Type", ""), r.read()
    except urllib.error.HTTPError as e:
        return e.code, e.headers.get("Content-Type", ""), e.read()


def norm(u, cur="/"):
    """Ссылка → локальный путь (/...) или None, если внешняя."""
    u = u.strip().replace("&amp;", "&")
    if not u or u.startswith(("data:", "mailto:", "tel:", "javascript:", "#")):
        return None
    if u.startswith("//"):
        return None
    if u.startswith(SRC):
        u = u[len(SRC):] or "/"
    elif re.match(r"^https?://", u):
        return None
    elif not u.startswith("/"):
        u = urllib.parse.urljoin(cur, u)
    return urllib.parse.unquote(u)


def is_page(p):
    last = p.split("?")[0].rstrip("/").rsplit("/", 1)[-1]
    return "." not in last or p.endswith("/")


pages, assets = set(), set()
queue = ["/", "/catalog/", "/projects/", "/brands/", "/reviews/", "/contacts/", "/help/delivery/", "/help/payment/",
         "/help/company/", "/info/faq/", "/info/vacancy/", "/help/privacy-policy/", "/help/personal-data/",
         "/help/user-agreement/", "/help/marketing-consent/"]
store = {}


def collect(html, cur):
    found_pages, found_assets = set(), set()
    for m in ATTR.finditer(html):
        attr = m.group(1).strip().rstrip("=")
        p = norm(m.group(3), cur)
        if p:
            p = p.split("#")[0] or "/"
        if not p or SKIP.search(p.split("?")[0] + ("?" if "?" in p else "")):
            if p and attr in ("src", "data-src", "xlink:href") and "?ver=" in p:
                found_assets.add(p.split("?")[0])
            elif p and attr == "href" and "?ver=" in p:
                found_assets.add(p.split("?")[0])
            continue
        if attr == "content" and not re.search(r"\.(png|jpe?g|webp|gif|svg)$", p):
            continue
        path = p.split("#")[0]
        if attr in ("src", "data-src", "xlink:href", "content") or not is_page(path):
            found_assets.add(path.split("?")[0])
        elif attr in ("href", "data-more"):
            if path.startswith("/upload/"):
                found_assets.add(path)
            else:
                found_pages.add(path if path.endswith("/") else path + "/")
    for m in SRCSET.finditer(html):
        for part in m.group(3).split(","):
            p = norm(part.strip().split(" ")[0], cur)
            if p:
                found_assets.add(p.split("?")[0])
    return found_pages, found_assets


def crawl():
    seen = set()
    todo = list(queue)
    while todo:
        batch = [p for p in dict.fromkeys(todo) if p not in seen]
        todo = []
        seen.update(batch)
        with cf.ThreadPoolExecutor(8) as ex:
            for path, (st, ct, body) in zip(batch, ex.map(fetch, batch)):
                if st != 200 or "text/html" not in ct:
                    continue
                html = body.decode("utf-8", "replace")
                store[path] = html
                np, na = collect(html, path)
                assets.update(na)
                todo += [p for p in np if p not in seen]
        print(f"pages: {len(store)}  queued: {len(todo)}  assets: {len(assets)}", flush=True)


def prefix_attr(m):
    p = m.group(3)
    if p.startswith("/") and not p.startswith("//") and not p.startswith(BASE + "/"):
        p = BASE + p
    return m.group(1) + m.group(2) + p + m.group(2)


def rewrite(text):
    # ресурсы — относительно пути сайта (работает и локально, и на github.io); ссылки в мета/JSON-LD — абсолютные
    text = re.sub(re.escape(SRC) + r"(?=/(?:wp-content|wp-includes|images|upload)/)", BASE, text)
    text = text.replace(SRC.replace("/", "\\/"), SITE.replace("/", "\\/")).replace(SRC, SITE)
    text = ATTR.sub(prefix_attr, text)
    text = SRCSET.sub(lambda m: m.group(1) + m.group(2) + ", ".join(
        (BASE + x.strip() if x.strip().startswith("/") and not x.strip().startswith(BASE + "/") else x.strip()) for x in m.group(3).split(",")) + m.group(2), text)
    text = CSSURL.sub(lambda m: f"url({m.group(1)}{BASE + m.group(2) if m.group(2).startswith('/') and not m.group(2).startswith('//') and not m.group(2).startswith(BASE + '/') else m.group(2)}{m.group(1)})", text)
    return text


def out_path(p):
    p = urllib.parse.unquote(p)
    return os.path.join(OUT, p.lstrip("/"))


def save_asset(p):
    dest = out_path(p)
    if os.path.exists(dest):
        return 0
    st, ct, body = fetch(urllib.parse.quote(p))
    if st != 200:
        return 0
    os.makedirs(os.path.dirname(dest), exist_ok=True)
    extra = set()
    if p.endswith(".css"):
        css = body.decode("utf-8", "replace")
        for m in CSSURL.finditer(css):
            u = m.group(2)
            if u.startswith("data:") or re.match(r"^https?://", u) and not u.startswith(SRC):
                continue
            q = norm(u.split("?")[0].split("#")[0], p)
            if q:
                extra.add(q)
        body = rewrite(css).encode()
    with open(dest, "wb") as f:
        f.write(body)
    for q in extra:
        save_asset(q)
    return len(body)


if __name__ == "__main__":
    if os.path.isdir(OUT):
        shutil.rmtree(OUT)
    os.makedirs(OUT)
    crawl()
    for path, html in store.items():
        dest = out_path(path) + "index.html" if path.endswith("/") else out_path(path) + "/index.html"
        os.makedirs(os.path.dirname(dest), exist_ok=True)
        with open(dest, "w") as f:
            f.write(rewrite(html))
    with cf.ThreadPoolExecutor(8) as ex:
        total = sum(ex.map(save_asset, sorted(assets)))
    for extra in ("/llms.txt", "/llms-full.txt", "/robots.txt"):
        st, ct, body = fetch(extra)
        if st == 200:
            with open(out_path(extra), "w") as f:
                f.write(body.decode().replace(SRC, SITE))
    st, ct, body = fetch("/__nope__/")
    with open(os.path.join(OUT, "404.html"), "w") as f:
        f.write(rewrite(body.decode("utf-8", "replace")))
    open(os.path.join(OUT, ".nojekyll"), "w").close()
    print(f"done: {len(store)} pages, {len(assets)} assets, {total / 1e6:.0f} MB")
