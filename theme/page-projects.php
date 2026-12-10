<?php
defined('ABSPATH') || exit;
get_header();
$tree = cb_project_tree();
cb_breadcrumbs([['name' => 'Главная', 'url' => '/'], ['name' => 'Проекты', 'dropdown' => array_map(fn($p) => [$p['term']->name, $p['url']], $tree)]]);
?>
<h1 class="page-title">Наши проекты</h1>
<div class="wrap"><div class="content"><div class="project-list">
<?php foreach ($tree as $p) : ?>
<a href="<?= esc_attr($p['url']) ?>" class="card"><div class="card-image"><img src="<?= esc_attr(cb_term_img($p['term'], 'cb_card')) ?>" alt="<?= esc_attr($p['term']->name) ?>" loading="lazy"></div><div class="card-body"><div class="card-title"><?= esc_html($p['term']->name) ?></div><button type="button" class="btn btn-primary btn-sm"> Подробнее </button></div></a>
<?php endforeach; ?>
</div>
<?php cb_ai_summary('Портфолио CandyBar — более 160 реализованных проектов: кенди-бары для свадеб, дней рождения, детских праздников и автосалонов, корпоративные десерты с логотипом и выездной кейтеринг в Москве.', [['Проектов', (string) wp_count_posts('cb_project')->publish], ['Направления', implode(', ', array_map(fn($p) => $p['term']->name, $tree))]]); ?>
</div><?php cb_sidebar(); ?></div>
<?php get_footer();
