<?php
defined('ABSPATH') || exit;
get_header();
$term  = get_queried_object();
$chain = cb_term_chain($term);
$items = [['name' => 'Главная', 'url' => '/'], ['name' => 'Проекты', 'url' => '/projects/', 'dropdown' => array_map(fn($p) => [$p['term']->name, $p['url']], cb_project_tree())]];
foreach ($chain as $i => $t) {
    $kids = get_terms(['taxonomy' => 'cb_project_cat', 'parent' => $t->term_id, 'hide_empty' => false]);
    $items[] = ['name' => $t->name, 'url' => $i === count($chain) - 1 ? '' : cb_rel(get_term_link($t)), 'dropdown' => is_wp_error($kids) ? [] : array_map(fn($k) => [$k->name, cb_rel(get_term_link($k))], $kids)];
}
cb_breadcrumbs($items);
$paged = max(1, get_query_var('paged'));
global $wp_query;
?>
<h1 class="page-title"><?= esc_html($term->name) ?></h1>
<div class="wrap"><div class="catalog content"><div class="catalog-content">
<?php if ($paged === 1 && trim(term_description($term))) : ?><div class="info-block"><?= wp_kses_post(term_description($term)) ?></div><?php endif; ?>
<div class="project-list"><?php while (have_posts()) : the_post(); cb_project_card(get_post()); endwhile; ?></div>
<?php cb_pagination((int) $wp_query->max_num_pages, $paged); ?>
<?php if ($paged === 1) {
    cb_ai_summary(
        sprintf('«%s» — портфолио мастерской десертов CandyBar: %d %s с фото. Мы оформляем сладкие столы, готовим десерты с логотипом и корпоративные подарки под ключ в Москве.', $term->name, $wp_query->found_posts, $wp_query->found_posts % 10 === 1 && $wp_query->found_posts % 100 !== 11 ? 'реализованный проект' : 'реализованных проектов'),
        [['Проектов в разделе', (string) $wp_query->found_posts], ['География', 'Москва и Московская область'], ['Заказ', cb_s('phone') . ', ' . cb_s('email')]],
        'Коротко'
    );
} ?>
</div></div><?php cb_sidebar(); ?></div>
<?php get_footer();
