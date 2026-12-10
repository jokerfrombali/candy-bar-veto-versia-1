/* CandyBar theme behaviors — повторяет интерактив candybar.ru без Vue */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const on = (el, ev, sel, fn) => el.addEventListener(ev, (e) => {
    const t = e.target.closest(sel);
    if (t && el.contains(t)) fn(e, t);
  });

  /* ---------- Swiper ---------- */
  function initSwipers(root = document) {
    if (!window.Swiper) return;
    $$('[data-swiper]', root).forEach((el) => {
      if (el.swiper) return;
      const type = el.dataset.swiper;
      const nav = { nextEl: $('.swiper-button-next', el), prevEl: $('.swiper-button-prev', el) };
      const opts = {
        promo: { loop: true, autoplay: { delay: 5000, disableOnInteraction: false }, pagination: { el: $('.swiper-pagination', el), clickable: true } },
        brands: { slidesPerView: 2, spaceBetween: 16, loop: true, navigation: nav, breakpoints: { 768: { slidesPerView: 4 }, 1200: { slidesPerView: 5, spaceBetween: 24 } } },
        items: { slidesPerView: 1.3, spaceBetween: 16, navigation: nav, breakpoints: { 550: { slidesPerView: 2 }, 768: { slidesPerView: 3, spaceBetween: 24 }, 1200: { slidesPerView: 3.6, spaceBetween: 24 } } },
        gallery: { navigation: nav, pagination: { el: $('.swiper-pagination', el), clickable: true }, zoom: true },
      }[type] || {};
      const sw = new Swiper(el, opts);
      if (type === 'gallery') {
        const thumbs = $$('.item-gallery_thumbs li', el.closest('.item-gallery'));
        thumbs.forEach((li, i) => li.addEventListener('click', () => sw.slideTo(i)));
        sw.on('slideChange', () => thumbs.forEach((li, i) => li.classList.toggle('is-active', i === sw.activeIndex)));
      }
    });
    const ns = $('.nav-slider');
    if (ns && !ns.swiper) new Swiper(ns, { slidesPerView: 'auto', spaceBetween: 32, navigation: { nextEl: $('.swiper-button-next', ns), prevEl: $('.swiper-button-prev', ns) } });
  }

  /* ---------- карточки: листание фото при наведении ---------- */
  on(document, 'mouseover', '.item-image_nav li', (e, li) => {
    const box = li.closest('.item-image');
    const idx = $$('.item-image_nav li', box).indexOf(li);
    $$('.item-image_list li', box).forEach((x, i) => {
      x.classList.toggle('is-active', i === idx);
      const img = $('img', x);
      if (i === idx && img.dataset.src && img.getAttribute('src') !== img.dataset.src) img.src = img.dataset.src;
    });
    $$('.item-image_pagination li', box).forEach((x, i) => x.classList.toggle('is-active', i === idx));
  });

  /* ---------- спиннер количества ---------- */
  on(document, 'click', '.spinner [data-step]', (e, b) => {
    const sp = b.closest('.spinner');
    const inp = $('.spinner-input', sp);
    const min = parseInt(sp.dataset.min || '1', 10);
    inp.value = Math.max(min, (parseInt(inp.value, 10) || min) + parseInt(b.dataset.step, 10));
  });
  on(document, 'change', '.spinner-input', (e, inp) => {
    const min = parseInt(inp.closest('.spinner').dataset.min || '1', 10);
    inp.value = Math.max(min, parseInt(inp.value, 10) || min);
  });

  /* ---------- в корзину (WooCommerce AJAX) ---------- */
  on(document, 'click', '[data-add-to-cart]', async (e, b) => {
    const box = b.closest('.item-checkout') || b.parentElement;
    const inp = box && $('.spinner-input', box);
    const qty = inp ? parseInt(inp.value, 10) || 1 : 1;
    b.disabled = true;
    const fd = new FormData();
    fd.append('product_id', b.dataset.addToCart);
    fd.append('quantity', qty);
    try {
      const r = await fetch(CB.wcAjax.replace('%%endpoint%%', 'add_to_cart'), { method: 'POST', body: fd, credentials: 'same-origin' });
      const j = await r.json();
      if (j.error && j.product_url) { location.href = j.product_url; return; }
      if (j.fragments) Object.entries(j.fragments).forEach(([sel, html]) => $$(sel).forEach((el) => { el.outerHTML = html; }));
      b.textContent = ' В корзине ';
      b.classList.add('is-added');
      const pop = $('.cart-popup');
      if (pop) { pop.classList.add('cb-bump'); setTimeout(() => pop.classList.remove('cb-bump'), 600); }
    } catch (err) {
      location.href = '/?add-to-cart=' + b.dataset.addToCart + '&quantity=' + qty;
    } finally { b.disabled = false; }
  });

  /* ---------- избранное (localStorage) ---------- */
  const favs = new Set(JSON.parse(localStorage.getItem('cb_fav') || '[]'));
  $$('[data-fav]').forEach((el) => el.classList.toggle('is-active', favs.has(el.dataset.fav)));
  on(document, 'click', '[data-fav]', (e, el) => {
    const id = el.dataset.fav;
    favs.has(id) ? favs.delete(id) : favs.add(id);
    localStorage.setItem('cb_fav', JSON.stringify([...favs]));
    el.classList.toggle('is-active', favs.has(id));
  });

  /* ---------- быстрый просмотр → карточка ---------- */
  on(document, 'click', '[data-quick]', (e, b) => {
    e.preventDefault();
    const a = b.closest('.item-link');
    if (a) location.href = a.href;
  });

  /* ---------- сайдбар: выпадающее меню по наведению ---------- */
  $$('.sidebar-nav_item').forEach((li) => {
    let t;
    li.addEventListener('mouseenter', () => { clearTimeout(t); t = setTimeout(() => li.classList.add('is-active'), 120); });
    li.addEventListener('mouseleave', () => { clearTimeout(t); li.classList.remove('is-active'); });
  });

  /* ---------- кнопка «Каталог» в шапке ---------- */
  on(document, 'click', '[data-catalog-toggle]', (e, b) => {
    const dd = b.parentElement.querySelector('.nav-dropdown');
    const open = dd.style.display === 'none';
    dd.style.display = open ? '' : 'none';
    b.classList.toggle('is-active', open);
  });
  document.addEventListener('click', (e) => {
    const nc = $('.nav-catalog');
    if (nc && !nc.contains(e.target)) { const dd = $('.nav-dropdown', nc); if (dd) dd.style.display = 'none'; }
    $$('.dropdown.is-open').forEach((d) => { if (!d.contains(e.target)) d.classList.remove('is-open'); });
  });

  /* ---------- мобильное меню ---------- */
  const navbar = $('.navbar-mobile');
  const lvl1 = navbar && $('.nav-level_1', navbar);
  on(document, 'click', '.navbar-toggle', () => navbar && navbar.classList.add('navbar-open'));
  on(document, 'click', '.navbar-close', () => { navbar.classList.remove('navbar-open'); lvl1.className = 'nav-level_1'; $$('.nav-level_2,.nav-level_3', navbar).forEach((x) => (x.style.display = '')); });
  on(document, 'click', '.nav-level_1 > .nav-item > span.nav-link', (e, s) => { s.nextElementSibling.style.display = 'block'; lvl1.classList.add('is-level_2'); });
  on(document, 'click', '.nav-level_2 .nav-list > .nav-item > span.nav-link', (e, s) => { s.nextElementSibling.style.display = 'block'; lvl1.classList.remove('is-level_2'); lvl1.classList.add('is-level_3'); });
  on(document, 'click', '.nav-level_3 .nav-back', (e, b) => { b.closest('.nav-level_3').style.display = ''; lvl1.classList.remove('is-level_3'); lvl1.classList.add('is-level_2'); });
  on(document, 'click', '.nav-level_2 > .nav-header .nav-back', (e, b) => { b.closest('.nav-level_2').style.display = ''; lvl1.classList.remove('is-level_2'); });

  /* ---------- поиск на мобильном ---------- */
  on(document, 'click', '[data-search-open]', () => $('.search-form').classList.add('is-open'));
  on(document, 'click', '[data-search-close]', () => $('.search-form').classList.remove('is-open'));

  /* ---------- телефон-попап на мобильном ---------- */
  on(document, 'click', '.nav-item_phone > .nav-link', (e, l) => l.nextElementSibling.classList.add('nav-popup_open'));
  on(document, 'click', '.nav-popup .btn-action', (e, b) => b.closest('.nav-popup').classList.remove('nav-popup_open'));

  /* ---------- дропдауны (сортировка) ---------- */
  on(document, 'click', '.dropdown-toggle', (e, t) => t.parentElement.classList.toggle('is-open'));

  /* ---------- аккордеоны и табы ---------- */
  on(document, 'click', '.panel-header', (e, h) => h.parentElement.classList.toggle('panel-open'));
  on(document, 'click', '.tab-nav_item', (e, t) => {
    const i = t.dataset.tab;
    $$('.tab-nav_item').forEach((x) => x.classList.toggle('is-active', x === t));
    $$('.tab-pane').forEach((p) => p.classList.toggle('is-active', p.dataset.pane === i));
  });
  on(document, 'click', '.footer-nav_title .icon-caret', (e, c) => c.closest('.footer-nav').classList.toggle('is-open'));

  /* ---------- «Показать еще» ---------- */
  on(document, 'click', '[data-more]', async (e, b) => {
    b.disabled = true;
    const html = await (await fetch(b.dataset.more, { credentials: 'same-origin' })).text();
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const list = $('.item-list, .project-list, .card-list');
    const newList = $('.item-list, .project-list, .card-list', doc);
    if (list && newList) Array.from(newList.children).forEach((c) => list.appendChild(c));
    const pg = $('.pagination');
    const npg = $('.pagination', doc);
    if (pg) pg.replaceWith(npg || document.createTextNode(''));
    $$('[data-fav]').forEach((el) => el.classList.toggle('is-active', favs.has(el.dataset.fav)));
    history.replaceState(null, '', b.dataset.more);
  });

  /* ---------- модалка: звонок / отзыв ---------- */
  const modal = $('#cb-modal');
  function openModal(type) {
    const f = $('form', modal);
    f.reset();
    $('[name=type]', f).value = type;
    $('.cb-modal_title', f).textContent = type === 'review' ? 'Оставить отзыв' : 'Заказать звонок';
    $('[name=phone]', f).required = type !== 'review';
    $('[name=text]', f).placeholder = type === 'review' ? 'Ваш отзыв' : 'Комментарий';
    $('.cb-modal_msg', f).textContent = '';
    modal.hidden = false;
  }
  on(document, 'click', '[data-callback]', (e) => { e.preventDefault(); openModal('call'); });
  on(document, 'click', '[data-review]', (e) => { e.preventDefault(); openModal('review'); });
  on(document, 'click', '.cb-modal_close', () => (modal.hidden = true));
  modal && modal.addEventListener('click', (e) => { if (e.target === modal) modal.hidden = true; });
  on(document, 'submit', '[data-lead]', async (e, f) => {
    e.preventDefault();
    const fd = new FormData(f);
    fd.append('action', 'cb_lead');
    fd.append('nonce', CB.nonce);
    const j = await (await fetch(CB.ajax, { method: 'POST', body: fd, credentials: 'same-origin' })).json();
    $('.cb-modal_msg', f).textContent = (j.data && j.data.message) || 'Ошибка';
  });
  if (/openModal=true/.test(location.search) && $('[data-review]')) openModal('review');

  /* ---------- наверх ---------- */
  const up = $('[data-to-top]');
  if (up) {
    window.addEventListener('scroll', () => (up.style.display = window.scrollY > 600 ? '' : 'none'), { passive: true });
    up.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
  }

  document.addEventListener('DOMContentLoaded', () => initSwipers());
  if (document.readyState !== 'loading') initSwipers();
})();
