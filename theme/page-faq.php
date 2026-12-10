<?php
defined('ABSPATH') || exit;
get_header();
cb_breadcrumbs([['name' => 'Главная', 'url' => '/'], ['name' => 'Вопросы и ответы']]);
$groups = get_option('cb_faq', []);
$all = [];
?>
<div class="wrap"><div class="content">
<h1 class="page-title">Вопросы и ответы</h1>
<p class="text-gray">Здесь вы можете найти ответы на самые частые вопросы о нас, о доставке и оплате, о наших возможностях и услугах. Если вы не нашли ответ — позвоните <?= esc_html(cb_s('phone')) ?>.</p>
<ul class="tab-nav"><?php foreach ($groups as $i => $g) : ?><li class="tab-nav_item<?= $i ? '' : ' is-active' ?>" data-tab="<?= $i ?>"><span class="tab-nav_link"><?= esc_html($g['name']) ?></span></li><?php endforeach; ?></ul>
<?php foreach ($groups as $i => $g) : ?>
<div class="tab-pane<?= $i ? '' : ' is-active' ?>" data-pane="<?= $i ?>"><h2 class="sr-only"><?= esc_html($g['name']) ?></h2><div class="panel-group">
<?php foreach ($g['items'] as $k => $it) : $all[] = [$it['q'], $it['a']]; ?>
<div class="panel"><div class="panel-header"><h3 class="panel-title"><?= esc_html($it['q']) ?></h3><?= cb_icon('plus', 'icon') ?></div><div class="panel-body"><div><?= wp_kses_post($it['a']) ?></div></div></div>
<?php endforeach; ?>
</div></div>
<?php endforeach; cb_collect_faq($all); ?>
</div><?php cb_sidebar(); ?></div>
<?php get_footer();
