<?php
defined('ABSPATH') || exit;
get_header();
the_post();
cb_breadcrumbs([['name' => 'Главная', 'url' => '/'], ['name' => 'Наши клиенты', 'url' => '/brands/'], ['name' => get_the_title()]]);
$detail = (int) get_post_meta(get_the_ID(), '_cb_detail_image', true);
?>
<div class="wrap"><div class="content"><section class="page"><h1 class="page-title"><?php the_title(); ?></h1><div class="page-content">
<p><img src="<?= esc_attr(cb_att_url($detail ?: get_post_thumbnail_id(), 'large')) ?>" alt="<?= esc_attr(get_the_title()) ?>"></p>
<?php the_content(); ?>
<p><?= esc_html(get_the_title()) ?> — клиент мастерской десертов CandyBar. Мы готовим для компаний десерты с логотипом, корпоративные подарочные наборы и оформляем кенди-бары для мероприятий. <a href="/catalog/vse-deserty-s-logotipom">Десерты с логотипом</a> · <a href="/projects/">Наши проекты</a></p>
</div></section></div><?php cb_sidebar(); ?></div>
<?php get_footer();
