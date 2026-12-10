<?php
defined('ABSPATH') || exit;
get_header();
cb_breadcrumbs([['name' => 'Главная', 'url' => '/'], ['name' => is_404() ? 'Страница не найдена' : wp_get_document_title()]]);
?>
<div class="wrap"><div class="content"><section class="page">
<?php if (is_404()) : ?>
<h1 class="page-title">Страница не найдена</h1><div class="page-content"><p>Такой страницы нет. Перейдите в <a href="/catalog/">каталог десертов</a> или на <a href="/">главную</a>.</p></div>
<?php else : ?>
<h1 class="page-title"><?= esc_html(wp_get_document_title()) ?></h1><div class="page-content"><?php while (have_posts()) : the_post(); ?><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><?php the_excerpt(); endwhile; ?></div>
<?php endif; ?>
</section></div><?php cb_sidebar(); ?></div>
<?php get_footer();
