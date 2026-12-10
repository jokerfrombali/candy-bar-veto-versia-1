<?php
defined('ABSPATH') || exit;
get_header();
cb_breadcrumbs([['name' => 'Главная', 'url' => '/'], ['name' => 'Вакансии']]);
$groups = get_option('cb_vacancies', []);
?>
<div class="wrap"><div class="content">
<h1 class="page-title">Вакансии</h1>
<?php foreach ($groups as $g) : ?>
<div><h2 class="page-block_title"><?= esc_html($g['name']) ?></h2><div class="panel-group">
<?php foreach ($g['items'] as $it) : ?><div class="panel"><div class="panel-header"><h3 class="panel-title"><?= esc_html($it['q']) ?></h3><?= cb_icon('plus', 'icon') ?></div><div class="panel-body"><div><?= wp_kses_post($it['a']) ?></div></div></div><?php endforeach; ?>
</div></div>
<?php endforeach; ?>
</div><?php cb_sidebar(); ?></div>
<?php get_footer();
