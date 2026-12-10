<?php
defined('ABSPATH') || exit;
get_header();
the_post();
$terms = get_the_terms(get_the_ID(), 'cb_project_cat');
$items = [['name' => 'Главная', 'url' => '/'], ['name' => 'Проекты', 'url' => '/projects/']];
if ($terms && !is_wp_error($terms)) {
    foreach (cb_term_chain($terms[0]) as $t) {
        $items[] = ['name' => $t->name, 'url' => cb_rel(get_term_link($t))];
    }
}
$items[] = ['name' => get_the_title()];
cb_breadcrumbs($items);
$gallery = array_filter(array_map('intval', (array) get_post_meta(get_the_ID(), '_cb_gallery', true)));
$service = get_option('cb_project_service_' . ($terms && !is_wp_error($terms) ? cb_term_chain($terms[0])[0]->slug : ''), '');
?>
<div class="wrap"><div class="content"><article class="project-details">
<h1 class="page-title"><?php the_title(); ?></h1>
<div class="project-image"><img src="<?= esc_attr(cb_att_url(get_post_thumbnail_id(), 'large')) ?>" alt="<?= esc_attr(get_the_title()) ?>"></div>
<?php if ($gallery) : ?><div class="cb-gallery"><?php foreach ($gallery as $g) : ?><a href="<?= esc_attr(cb_att_url($g, 'large')) ?>" target="_blank"><img src="<?= esc_attr(cb_att_url($g, 'cb_card')) ?>" alt="<?= esc_attr(get_the_title()) ?>" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?>
<div class="info-block"><p>Наши специалисты ответят на любой интересующий вопрос по проекту</p><div class="btn-group"><button type="button" class="btn btn-primary btn-lg" data-callback> Заказать услугу </button><a href="/info/faq/" class="btn btn-primary_border btn-lg"> ? </a></div></div>
<div class="project-description"><?php the_content(); ?><?= wp_kses_post($service) ?></div>
</article></div><?php cb_sidebar(); ?></div>
<?php get_footer();
