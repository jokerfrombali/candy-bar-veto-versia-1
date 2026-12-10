<?php
/**
 * Каталог: корень /catalog/, разделы /catalog/.../ и поиск — разметка как на candybar.ru.
 */
defined('ABSPATH') || exit;
get_header();
global $wp_query;

$term   = is_product_category() ? get_queried_object() : null;
$search = is_search();

/* ----- корень каталога: плитка разделов ----- */
if (!$term && !$search) {
    cb_breadcrumbs([['name' => 'Главная', 'url' => '/'], ['name' => 'Каталог сладостей и десертов']]);
    echo '<h1 class="page-title">Каталог сладостей и десертов интернет-магазина CandyBar.ru</h1>';
    echo '<div class="wrap"><div class="content"><div class="card-list catalog-list">';
    foreach (cb_cat_children(0, 'cat') as $t) {
        echo '<a href="' . esc_attr(cb_rel(get_term_link($t))) . '" class="card"><img class="card-image" src="' . esc_attr(cb_term_img($t, 'cb_icon')) . '" alt="' . esc_attr($t->name) . '" loading="lazy"> ' . esc_html($t->name) . ' </a>';
    }
    echo '</div>';
    cb_ai_summary(
        'В каталоге CandyBar — более 590 десертов собственного производства: макаруны, капкейки, печенье, торты, пирожные, кейк-попсы, маршмеллоу и безе, а также подарочные наборы к праздникам и десерты с логотипом или фото. Доставка по Москве и за МКАД.',
        [['Разделов каталога', (string) count(cb_cat_children(0, 'cat'))], ['Товаров', (string) wp_count_posts('product')->publish], ['Минимальная сумма заказа', cb_price(cb_s('minOrderSum', 1000))], ['Срок изготовления', '1–3 дня, заказ до 16:00 — доставка на следующий день']]
    );
    echo '</div>';
    cb_sidebar();
    echo '</div>';
    get_footer();
    return;
}

/* ----- раздел каталога или поиск ----- */
if ($term) {
    cb_cat_breadcrumbs($term);
    $h1   = get_term_meta($term->term_id, 'cb_h1', true) ?: $term->name;
    $lead = term_description($term);
} else {
    cb_breadcrumbs([['name' => 'Главная', 'url' => '/'], ['name' => 'Поиск']]);
    $h1   = 'Результаты поиска: «' . get_search_query() . '»';
    $lead = '';
}
$paged = max(1, get_query_var('paged'));
?>
<h1 class="page-title"><?= esc_html($h1) ?></h1>
<?php if ($lead && $paged === 1) : ?><div class="page-description"><?= wp_kses_post(wp_strip_all_tags($lead)) ?></div><?php endif; ?>
<div class="wrap"><div class="catalog content">
<?php
if ($term) {
    $kids = cb_cat_children($term->term_id, 'cat');
    if ($kids) {
        echo '<div class="category-list">';
        foreach ($kids as $k) {
            echo '<a href="' . esc_attr(cb_rel(get_term_link($k))) . '" class="category-item"><img class="category-image" src="' . esc_attr(cb_term_img($k, 'cb_card')) . '" alt="' . esc_attr($k->name) . '" loading="lazy"><div class="category-title">' . esc_html($k->name) . '</div></a>';
        }
        echo '</div>';
    }
}
?>
<div class="catalog-content">
<?php if (have_posts()) : ?>
<div class="item-list" itemscope itemtype="https://schema.org/OfferCatalog">
<?php while (have_posts()) : the_post(); cb_product_card(get_the_ID()); endwhile; ?>
</div>
<?php cb_pagination((int) $wp_query->max_num_pages, $paged); ?>
<?php else : ?>
<div class="info-block"><p>По вашему запросу ничего не найдено. Попробуйте изменить запрос или посмотрите <a href="/catalog/">весь каталог</a>.</p></div>
<?php endif; ?>
<?php if ($term && $paged === 1) :
    $seo = get_term_meta($term->term_id, 'cb_seo_text', true);
    if ($seo) {
        echo '<div class="catalog-description">' . wp_kses_post($seo) . '</div>';
    }
    cb_ai_summary(
        sprintf('Раздел «%s» мастерской десертов CandyBar: %s', $term->name, wp_strip_all_tags($lead)),
        cb_meta_json($term->term_id, 'cb_ai_facts', true),
        'Коротко о разделе'
    );
    cb_faq(cb_meta_json($term->term_id, 'cb_ai_faq', true));
endif; ?>
</div>
<div class="catalog-controls"><div class="catalog-control catalog-control_sort"><div class="dropdown"><?php
$orders  = apply_filters('woocommerce_catalog_orderby', []);
$current = isset($_GET['orderby']) ? wc_clean(wp_unslash($_GET['orderby'])) : 'menu_order';
?><div class="dropdown-toggle"><?= esc_html($orders[$current] ?? 'Наш выбор') ?> <?= cb_icon('caret-down', 'icon-caret') ?></div><ul class="dropdown-list"><?php foreach ($orders as $k => $label) : ?><li class="dropdown-item<?= $k === $current ? ' is-active' : '' ?>"><a href="<?= esc_attr(add_query_arg('orderby', $k, remove_query_arg('paged'))) ?>" rel="nofollow"><?= esc_html($label) ?></a></li><?php endforeach; ?></ul></div></div></div>
</div><?php cb_sidebar(); ?></div>
<?php get_footer();
