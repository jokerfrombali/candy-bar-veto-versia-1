<?php
defined('ABSPATH') || exit;
get_header();
cb_breadcrumbs([['name' => 'Главная', 'url' => '/'], ['name' => 'Отзывы']]);
$paged = max(1, (int) get_query_var('paged'));
$q = new WP_Query(['post_type' => 'cb_review', 'posts_per_page' => 20, 'paged' => $paged, 'orderby' => 'date', 'order' => 'DESC']);
$all = wp_count_posts('cb_review')->publish;
?>
<div class="wrap"><div class="content">
<h1 class="page-title">Отзывы</h1>
<div class="info-block"><p>Мы благодарны нашим клиентам за оказанное доверие и положительные отзывы о сотрудничестве. На этой странице — <?= (int) $all ?> отзывов наших клиентов.</p><button type="button" class="btn btn-primary btn-block" data-review> Оставить свой отзыв </button></div>
<div class="card-list">
<?php while ($q->have_posts()) : $q->the_post(); $r = (int) get_post_meta(get_the_ID(), '_cb_rating', true) ?: 5; ?>
<div class="card review"><div class="card-header"><div class="review-rate"><?= $r ?> <?= cb_icon('star', 'icon') ?></div><div class="review-date"><?= esc_html(get_the_date('d.m.Y')) ?></div><div class="card-title"><?php the_title(); ?></div></div><div class="card-body"><?= nl2br(esc_html(get_the_content())) ?></div></div>
<?php endwhile; wp_reset_postdata(); ?>
</div>
<?php
cb_pagination((int) $q->max_num_pages, $paged);
?>
</div><?php cb_sidebar(); ?></div>
<?php get_footer();
