<?php
/**
 * Карточка товара — разметка .item-details как на candybar.ru + AI-блоки.
 */
defined('ABSPATH') || exit;
get_header();
the_post();
$product = wc_get_product(get_the_ID());
$id      = $product->get_id();
$cat     = cb_primary_cat($id);
cb_cat_breadcrumbs($cat, $product->get_name());

$imgs  = array_values(array_filter(array_merge([$product->get_image_id()], $product->get_gallery_image_ids())));
$price = (float) $product->get_price();
$reg   = (float) $product->get_regular_price();
$min   = max(1, (int) get_post_meta($id, '_cb_min_part', true));
$buy   = $product->is_purchasable() && $price > 0;
$props = cb_meta_json($id, '_cb_props');
$lead  = $product->get_short_description();
?>
<div class="wrap"><div class="content"><article class="item-details">
<div class="item-gallery"><ul class="item-gallery_thumbs"><?php foreach ($imgs as $k => $img) : ?><li class="<?= $k ? '' : 'is-active' ?>"><img src="<?= esc_attr(cb_att_url($img, 'thumbnail')) ?>" loading="lazy" alt="<?= esc_attr($product->get_name() . ' — фото ' . ($k + 1)) ?>"></li><?php endforeach; ?></ul>
<div class="swiper" data-swiper="gallery"><div class="swiper-wrapper"><?php foreach ($imgs ?: [0] as $k => $img) : ?><div class="swiper-slide"><div class="swiper-zoom-container"><img src="<?= esc_attr($img ? cb_att_url($img, 'woocommerce_single') : wc_placeholder_img_src()) ?>" loading="<?= $k ? 'lazy' : 'eager' ?>" alt="<?= esc_attr($product->get_name()) ?>"></div></div><?php endforeach; ?></div><div class="swiper-button-prev"></div><div class="swiper-button-next"></div><div class="swiper-pagination"></div></div></div>
<section class="item-info"><h1 class="item-name"><?= esc_html($product->get_name()) ?></h1><div class="item-vendorcode">Арт. <?= esc_html($product->get_sku() ?: $id) ?></div>
<div class="row"><div class="col"><?php if ($price > 0) : ?><div class="item-price"><span class="item-price_new"><?= esc_html(cb_price($price)) ?></span><?php if ($reg > $price) : ?><span class="item-price_old"><?= esc_html(cb_price($reg)) ?></span><?php endif; ?></div><?php endif; ?>
<div class="item-checkout"><?php if ($buy) : ?><div class="spinner" data-min="<?= $min ?>"><button type="button" class="btn btn-lg" data-step="-1"><?= cb_icon('minus') ?></button><input class="spinner-input" type="text" value="<?= $min ?>"><button type="button" class="btn btn-lg" data-step="1"><?= cb_icon('plus') ?></button></div><button type="button" class="btn btn-primary btn-lg" data-add-to-cart="<?= (int) $id ?>"> В корзину </button><?php else : ?><button type="button" class="btn btn-primary_border btn-block btn-lg" data-callback> Заказать </button><?php endif; ?></div>
<?php if ($min > 1) : ?><p class="text-gray">Минимальный заказ — <?= $min ?> шт.</p><?php endif; ?></div>
<div class="col"><div class="item-description"><p><?= esc_html(wp_strip_all_tags($lead)) ?></p><a class="text-link" href="#detail-text">Все описание</a></div></div></div></section>

<div class="page-block" id="detail-text"><?= wp_kses_post(wpautop(get_the_content())) ?></div>
<ul class="item-label_list"></ul>
<?php if ($props) : ?>
<section class="page-block"><h2 class="page-block_title">Характеристики</h2><div class="item-prop_list"><?php foreach ($props as $k => $v) : ?><dl class="item-prop"><dt itemprop="name"><?= esc_html($k) ?></dt><dd itemprop="value"><?= esc_html(is_array($v) ? implode(', ', $v) : $v) ?></dd></dl><?php endforeach; ?></div></section>
<?php endif; ?>
<?php
cb_ai_summary('', cb_meta_json($id, '_cb_facts'), 'Коротко о товаре');
cb_faq(cb_meta_json($id, '_cb_faq'));
cb_delivery_block();
?>
</article>
<?php
$related = wc_get_related_products($id, 10);
if ($cat) {
    $same = get_posts(['post_type' => 'product', 'numberposts' => 10, 'fields' => 'ids', 'post__not_in' => [$id], 'orderby' => 'menu_order', 'order' => 'ASC', 'tax_query' => [['taxonomy' => 'product_cat', 'terms' => $cat->term_id]]]);
    $related = $same ?: $related;
}
if ($related) : ?>
<div class="page-block page-block_viewed"><h2 class="page-block_title">Похожие товары</h2><div class="swiper" data-swiper="items"><div class="swiper-wrapper"><?php foreach ($related as $rid) : ?><div class="swiper-slide"><?php cb_product_card($rid); ?></div><?php endforeach; ?></div><div class="swiper-button-prev"></div><div class="swiper-button-next"></div></div></div>
<?php endif; ?>
</div><?php cb_sidebar(); ?></div>
<?php get_footer();
