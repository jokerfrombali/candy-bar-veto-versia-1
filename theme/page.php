<?php
defined('ABSPATH') || exit;
get_header();
the_post();
$items = [['name' => 'Главная', 'url' => '/']];
foreach (array_reverse(get_post_ancestors(get_the_ID())) as $a) {
    $items[] = ['name' => get_the_title($a), 'url' => cb_rel(get_permalink($a))];
}
$items[] = ['name' => get_the_title()];
$wc = function_exists('is_cart') && (is_cart() || is_checkout() || is_account_page());
if (!$wc) {
    cb_breadcrumbs($items);
}
$h1 = get_post_meta(get_the_ID(), '_cb_h1', true) ?: get_the_title();
?>
<div class="wrap"><div class="content<?= $wc ? ' cb-woo' : '' ?>"><section class="page"><h1 class="page-title"><?= esc_html($h1) ?></h1>
<?php cb_ai_summary(get_post_meta(get_the_ID(), '_cb_ai_lead', true), cb_meta_json(get_the_ID(), '_cb_ai_facts'), 'Коротко'); ?>
<div class="page-content"><?php the_content(); ?></div></section>
<?php cb_faq(cb_meta_json(get_the_ID(), '_cb_ai_faq')); ?>
</div><?php if (!$wc) { cb_sidebar(); } ?></div>
<?php get_footer();
