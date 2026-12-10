<?php
defined('ABSPATH') || exit;
get_header();
$home   = get_option('cb_home', []);
$brands = get_posts(['post_type' => 'cb_brand', 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC']);
?>
<h1 class="sr-only">Мастерская десертов CandyBar — макаруны, капкейки, торты и сладкие подарки на заказ в Москве</h1>
<div class="wrap"><div class="content">
<div class="promo"><div class="swiper" data-swiper="promo"><div class="swiper-wrapper">
<?php foreach (($home['slides'] ?? []) as $i => $s) : ?>
<div class="swiper-slide"><a href="<?= esc_attr($s['link']) ?>"><picture><source media="(min-width: 1026px)" srcset="<?= esc_attr(cb_att_url($s['desktop'])) ?>"><source media="(min-width: 768px)" srcset="<?= esc_attr(cb_att_url($s['tablet'])) ?>"><img class="swiper-slide_image" src="<?= esc_attr(cb_att_url($s['mobile'])) ?>" alt="<?= esc_attr($s['name']) ?>" loading="<?= $i ? 'lazy' : 'eager' ?>" <?= $i ? '' : 'fetchpriority="high"' ?>></picture></a></div>
<?php endforeach; ?>
</div><div class="swiper-pagination"></div></div></div>

<div class="category-list">
<?php foreach (($home['popular'] ?? []) as $c) : ?>
<a href="<?= esc_attr($c['url']) ?>" class="category-item" aria-label="<?= esc_attr($c['name']) ?>"><img class="category-image" src="<?= esc_attr(cb_att_url($c['image'], 'large')) ?>" loading="lazy" alt="<?= esc_attr($c['name']) ?>"><div class="category-title"><?= esc_html($c['name']) ?></div></a>
<?php endforeach; ?>
</div>

<article class="about"><figure class="about-image"><img src="/images/about.webp" alt="Капкейки с ягодами от мастерской десертов CandyBar" loading="lazy"></figure><div class="about-content"><h2>О компании</h2>
<section class="page-block">
<h3 class="page-block_title">Candybar.ru это большой выбор десертов, тортов и сладких подарочных наборов</h3>
<p>CandyBar — мастерская десертов в Москве, которая с 2011 года готовит французские макаруны, капкейки, печенье, торты и другие сладости для праздников и корпоративных событий. Все десерты — ручной работы из натуральных ингредиентов. Выбирайте из более чем 2500 сочетаний цветов, вкусов и начинок или заказывайте торты и десерты по индивидуальному эскизу.</p>
<a href="/catalog/" class="btn btn-primary">Каталог</a></section>
<section class="page-block">
<h3 class="page-block_title">Оформление сладких столов от CandyBar.ru</h3>
<p>Мы оформляем кенди-бары под ключ: подбираем десерты под палитру мероприятия, привозим посуду и декор, декоратор собирает сладкий стол за два часа до начала праздника. Работаем со свадьбами, днями рождения, детскими праздниками, презентациями и корпоративами.</p>
<a href="/projects/oformlenie-candybarov/" class="btn btn-primary">Каталог</a></section>
<section class="page-block">
<h3 class="page-block_title">Мастерская десертов Кэнди Бар это большое кондитерское производство</h3>
<p>Собственный цех площадью около 400 м² позволяет выполнять как розничные заказы от 1000 ₽, так и крупные корпоративные тиражи — десерты с логотипом и фотопечатью для Сбербанка, Газпрома, Nestle, Givenchy, Dior и сотен других компаний.</p>
<a href="/projects/oformlenie-candybarov/" class="btn btn-primary">Примеры работ</a></section>
<section class="page-block">
<h3 class="page-block_title">Мастерская десертов Candybar - сделаем любой праздник особенным</h3>
<p>Индивидуальный подход к каждому клиенту делает нас уникальной компанией, которая сделает любой праздник особенным. Наша линейка сладостей и услуг растет и часто обновляется: доставка по Москве и за МКАД, заказ до 16:00 — доставка уже на следующий день.</p>
<a href="/help/company/" class="btn btn-primary">О нашей компании</a></section>
</div></article>

<?php
cb_ai_summary(
    'CandyBar — московская мастерская европейских и американских десертов с 2011 года. Делаем макаруны, капкейки, печенье, торты, кейк-попсы и маршмеллоу; наносим логотипы и фото; собираем подарочные наборы и оформляем кенди-бары. Доставляем по Москве и за МКАД.',
    [
        ['Адрес', cb_s('address')],
        ['Телефон', cb_s('phone')],
        ['Режим работы', cb_s('worktime')],
        ['Минимальная сумма заказа', cb_price(cb_s('minOrderSum', 1000))],
        ['Доставка по Москве', 'от 500 ₽, заказ до 16:00 — на следующий день'],
        ['Самовывоз', 'бесплатно, Измайловский вал, 20с3'],
    ],
    'CandyBar коротко'
);
$faq = get_option('cb_faq', []);
$first = array_slice(($faq[0]['items'] ?? []), 0, 5);
if ($first) {
    cb_faq(array_map(fn($i) => [$i['q'], $i['a']], $first), 'Вопросы о мастерской');
}
?>

<div class="brands"><div class="swiper" data-swiper="brands"><div class="swiper-wrapper">
<?php foreach ($brands as $b) : ?>
<div class="swiper-slide"><a href="<?= esc_attr(cb_rel(get_permalink($b))) ?>"><img src="<?= esc_attr(cb_att_url(get_post_thumbnail_id($b), 'medium')) ?>" alt="<?= esc_attr($b->post_title) ?>" loading="lazy"></a></div>
<?php endforeach; ?>
</div><div class="swiper-button-prev"></div><div class="swiper-button-next"></div></div></div>

</div><?php cb_sidebar(); ?></div>
<?php get_footer();
