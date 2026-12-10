<?php
defined('ABSPATH') || exit;
get_header();
the_post();
cb_breadcrumbs([['name' => 'Главная', 'url' => '/'], ['name' => 'Контакты']]);
$c = cb_s('coordinates', ['37.719855', '55.785043']);
?>
<div class="wrap"><div class="contacts-page content"><h1 class="page-title">Контакты</h1>
<div class="row"><div class="col tablet:col-6 mobile:col-12"><img class="contacts-image" src="/images/company.webp" alt="Производство мастерской десертов CandyBar"><div class="row"><div class="col tablet:col-6 mobile:col-12"><dl><dt>Адрес</dt><dd><?= esc_html(cb_s('address')) ?></dd></dl><dl><dt>Режим работы</dt><dd><?= esc_html(cb_s('worktime')) ?></dd></dl></div><div class="col tablet:col-6 mobile:col-12"><dl><dt>Телефон</dt><dd><a href="<?= esc_attr(cb_phone_href()) ?>"><?= esc_html(cb_s('phone')) ?></a></dd></dl><dl><dt>E-mail</dt><dd><a href="mailto:<?= esc_attr(cb_s('email')) ?>"><?= esc_html(cb_s('email')) ?></a></dd></dl></div></div><?php cb_social(); ?><button type="button" class="btn btn-primary_border" data-callback> Свяжитесь с нами </button></div>
<div class="col tablet:col-6 mobile:col-12"><div class="map"><iframe title="CandyBar на карте" src="https://yandex.ru/map-widget/v1/?ll=<?= esc_attr($c[0] . ',' . $c[1]) ?>&z=16&pt=<?= esc_attr($c[0] . ',' . $c[1]) ?>,pm2rdm" width="100%" height="100%" frameborder="0" loading="lazy" style="border:0;min-height:360px"></iframe></div></div></div>
<?php cb_ai_summary(get_post_meta(get_the_ID(), '_cb_ai_lead', true) ?: 'Мастерская десертов CandyBar находится в Москве по адресу Измайловский вал, д. 20, стр. 3 (район Соколиная гора, ст. м. «Семёновская»). Заказы принимаем по телефону ' . cb_s('phone') . ' и на сайте.', [['Адрес', cb_s('address')], ['Телефон', cb_s('phone')], ['E-mail', cb_s('email')], ['Режим работы', cb_s('worktime')], ['Самовывоз', 'Пн–Пт 10:00–19:30, по согласованию с менеджером']]); ?>
<section class="page"><div class="page-content"><?php the_content(); ?></div></section>
</div><?php cb_sidebar(); ?></div>
<?php get_footer();
