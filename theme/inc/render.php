<?php
defined('ABSPATH') || exit;

/* ========== Сайдбар каталога ========== */
function cb_sidebar()
{
    echo '<aside class="sidebar"><ul class="sidebar-nav">';
    foreach (cb_cat_tree() as $n) {
        $has = !empty($n['children']);
        echo '<li class="sidebar-nav_item"><a href="' . esc_attr($n['url']) . '" class="sidebar-nav_link"><img class="sidebar-nav_image" src="' . esc_attr($n['img']) . '" alt=""> ' . esc_html($n['term']->name) . ' ';
        if ($has) {
            echo cb_icon('chevron-right', 'sidebar-nav_icon');
        }
        echo '</a>';
        if ($has) {
            echo '<div class="nav-dropdown">';
            foreach ($n['children'] as $c) {
                echo '<div class="nav"><a href="' . esc_attr($c['url']) . '" class="nav-image"><img src="' . esc_attr($c['img']) . '" alt="" loading="lazy"></a><a href="' . esc_attr($c['url']) . '" class="nav-title">' . esc_html($c['term']->name) . '</a></div>';
            }
            echo '</div>';
        }
        echo '</li>';
    }
    echo '</ul></aside>';
}

/* ========== Хлебные крошки ========== */
/**
 * @param array $items [ ['name'=>..., 'url'=>..., 'dropdown'=>[[name,url],...]], ...] последний — без url
 */
function cb_breadcrumbs(array $items)
{
    $GLOBALS['cb_breadcrumbs'] = $items;
    echo '<div class="breadcrumbs">';
    $pos = 1;
    foreach ($items as $i => $it) {
        $last = $i === array_key_last($items);
        echo '<div class="breadcrumbs-item" itemscope="" itemtype="http://schema.org/ListItem">';
        if (!$last && !empty($it['url'])) {
            echo '<a href="' . esc_attr($it['url']) . '" class="breadcrumbs-link" itemprop="url"><span itemprop="name">' . esc_html($it['name']) . '</span>' . cb_icon('caret-right', 'icon-caret') . '<meta itemprop="position" content="' . $pos . '"></a>';
        } else {
            echo '<span itemprop="name">' . esc_html($it['name']) . '</span><meta itemprop="position" content="' . $pos . '">';
        }
        if (!empty($it['dropdown'])) {
            echo '<ul class="breadcrumbs-dropdown">';
            foreach ($it['dropdown'] as $d) {
                echo '<li><a href="' . esc_attr($d[1]) . '">' . esc_html($d[0]) . '</a></li>';
            }
            echo '</ul>';
        }
        echo '</div>';
        $pos++;
    }
    echo '</div>';
}

function cb_cat_breadcrumbs($term, $leaf = null)
{
    $items = [['name' => 'Главная', 'url' => '/'], ['name' => 'Каталог сладостей и десертов', 'url' => '/catalog/']];
    $chain = $term ? cb_term_chain($term) : [];
    foreach ($chain as $i => $t) {
        $kids = cb_cat_children($t->term_id, 'cat');
        $dd = array_map(fn($k) => [$k->name, cb_rel(get_term_link($k))], $kids);
        $isLast = !$leaf && $i === count($chain) - 1;
        $items[] = ['name' => $t->name, 'url' => $isLast ? '' : cb_rel(get_term_link($t)), 'dropdown' => $dd];
    }
    if ($leaf) {
        $items[] = ['name' => $leaf];
    }
    cb_breadcrumbs($items);
}

/* ========== Карточка товара (как .item на candybar.ru) ========== */
function cb_product_card($product)
{
    if (!$product instanceof WC_Product) {
        $product = wc_get_product($product);
    }
    if (!$product) {
        return;
    }
    $id    = $product->get_id();
    $name  = $product->get_name();
    $url   = cb_rel(get_permalink($id));
    $imgs  = array_merge([$product->get_image_id()], array_slice($product->get_gallery_image_ids(), 0, 5));
    $imgs  = array_values(array_filter($imgs));
    $price = (float) $product->get_price();
    $reg   = (float) $product->get_regular_price();
    $min   = max(1, (int) get_post_meta($id, '_cb_min_part', true));
    $buy   = $product->is_purchasable() && $price > 0;
    ?>
    <div class="item" itemprop="itemListElement" itemscope="" itemtype="https://schema.org/Offer"><a href="<?= esc_attr($url) ?>" class="item-link" itemprop="url"><div class="item-image"><ul class="item-image_list"><?php
    if (!$imgs) {
        echo '<li class="is-active"><img src="' . esc_attr(wc_placeholder_img_src()) . '" alt="' . esc_attr($name) . '"></li>';
    }
    foreach ($imgs as $k => $img) {
        $src = cb_att_url($img, 'cb_card');
        echo '<li class="' . ($k === 0 ? 'is-active' : '') . '"><img src="' . ($k === 0 ? esc_attr($src) : '/images/pixel.webp') . '" data-src="' . esc_attr($src) . '" width="1" height="1" loading="' . ($k === 0 ? 'lazy' : 'lazy') . '" alt="' . esc_attr($name) . '" itemprop="image"></li>';
    }
    ?></ul><?php if (count($imgs) > 1) : ?><ul class="item-image_nav"><?= str_repeat('<li></li>', count($imgs)) ?></ul><ul class="item-image_pagination"><?php foreach ($imgs as $k => $_) {
        echo '<li class="' . ($k === 0 ? 'is-active' : '') . '"></li>';
    } ?></ul><?php endif; ?><button type="button" class="btn btn-default btn-xs" data-quick="<?= (int) $id ?>"> Быстрый просмотр </button><ul class="item-label_list"></ul></div><?php if ($price > 0) : ?><div class="item-price"><span itemprop="offers" itemscope="itemscope" itemtype="http://schema.org/Offer" class="item-price_new"><span itemprop="price" content="<?= esc_attr($price) ?>"><?= esc_html(cb_price($price)) ?></span><span itemprop="priceCurrency" class="hide" content="RUB"></span><link itemprop="availability" href="http://schema.org/InStock"></span><?php if ($reg > $price) : ?><span class="item-price_old"><?= esc_html(cb_price($reg)) ?></span><?php endif; ?></div><?php endif; ?><div class="item-name" itemprop="name"><?= esc_html($name) ?></div></a><meta itemprop="description" content="<?= esc_attr(wp_strip_all_tags($product->get_short_description())) ?>"><div class="item-checkout"><?php if ($buy) : ?><div class="spinner" data-min="<?= $min ?>"><button type="button" class="btn btn-md" data-step="-1"><?= cb_icon('minus') ?></button><input class="spinner-input" type="text" value="<?= $min ?>"><button type="button" class="btn btn-md" data-step="1"><?= cb_icon('plus') ?></button></div><button type="button" class="btn btn-primary btn-md" data-add-to-cart="<?= (int) $id ?>"> В корзину </button><?php else : ?><a href="<?= esc_attr($url) ?>" class="btn btn-primary_border btn-block btn-md"> Заказать </a><?php endif; ?></div><div class="btn-favorite" data-fav="<?= (int) $id ?>"><?= cb_icon('heart') ?></div></div>
    <?php
}

/* ========== Пагинация (как на сайте) ========== */
function cb_pagination($total_pages, $current)
{
    if ($total_pages <= 1) {
        return;
    }
    $link = fn($n) => esc_attr(cb_rel(get_pagenum_link($n)));
    echo '<div class="pagination">';
    if ($current < $total_pages) {
        echo '<button type="button" class="btn btn-primary btn-block" data-more="' . $link($current + 1) . '"> Показать еще </button>';
    }
    echo '<ul class="pagination-list">';
    echo '<li class="' . ($current <= 1 ? 'is-hidden' : '') . '"><a href="' . $link(1) . '">' . cb_icon('chevron-left_double', 'icon') . '</a></li>';
    if ($current > 1) {
        echo '<li><a href="' . $link($current - 1) . '">' . cb_icon('chevron-left', 'icon icon-prev') . '</a></li>';
    }
    $pages = array_unique(array_filter([1, $current - 1, $current, $current + 1, $total_pages], fn($p) => $p >= 1 && $p <= $total_pages));
    sort($pages);
    $prev = 0;
    foreach ($pages as $p) {
        if ($prev && $p - $prev > 1) {
            echo '<li class="is-hidden is-disabled"><a> … </a></li>';
        }
        echo '<li class="' . ($p === $current ? 'is-active' : '') . '"><a href="' . $link($p) . '">' . $p . '</a></li>';
        $prev = $p;
    }
    if ($current < $total_pages) {
        echo '<li><a href="' . $link($current + 1) . '">' . cb_icon('chevron-right', 'icon icon-next') . '</a></li>';
        echo '<li><a href="' . $link($total_pages) . '">' . cb_icon('chevron-right_double', 'icon') . '</a></li>';
    }
    echo '</ul></div>';
}

/* ========== AI/GEO блоки ========== */
/** «Коротко» — ответ в первом абзаце + ключевые факты (для людей и ИИ-поиска) */
function cb_ai_summary($lead, array $facts, $title = 'Коротко')
{
    if (!$lead && !$facts) {
        return;
    }
    echo '<section class="page-block ai-summary" data-nosnippet-off>';
    echo '<h2 class="page-block_title">' . esc_html($title) . '</h2>';
    if ($lead) {
        echo '<p class="ai-summary_lead">' . esc_html($lead) . '</p>';
    }
    if ($facts) {
        echo '<div class="item-prop_list">';
        foreach ($facts as $f) {
            echo '<dl class="item-prop"><dt>' . esc_html($f[0]) . '</dt><dd>' . esc_html($f[1]) . '</dd></dl>';
        }
        echo '</div>';
    }
    echo '</section>';
}

/** FAQ-аккордеон (.panel-group как на /info/faq) + FAQPage JSON-LD */
function cb_faq(array $faq, $title = 'Частые вопросы')
{
    if (!$faq) {
        return;
    }
    cb_collect_faq($faq);
    echo '<section class="page-block ai-faq"><h2 class="page-block_title">' . esc_html($title) . '</h2><div class="panel-group">';
    foreach ($faq as $i => $qa) {
        $q = $qa[0] ?? $qa['q'];
        $a = $qa[1] ?? $qa['a'];
        echo '<div class="panel' . ($i === 0 ? ' panel-open' : '') . '"><div class="panel-header"><h3 class="panel-title">' . esc_html($q) . '</h3>' . cb_icon('plus', 'icon') . '</div><div class="panel-body"><div>' . wp_kses_post(wpautop($a)) . '</div></div></div>';
    }
    echo '</div></section>';
}

/* ========== Блок «Доставка и оплата» (общий для карточек товара) ========== */
function cb_delivery_block()
{
    ?>
    <section class="page-block"><h2 class="page-block_title">Доставка и оплата</h2><div><p>В пределах МКАД — 500 ₽.</p>
    <p>Осуществляется с 10 до 20 в 4-х часовые интервалы.<br><br>За пределы МКАД (до 5 км) — <b>600 ₽ + 100 ₽ за каждые 5 км</b>.<br>Осуществляется с 10 до 20.</p>
    <p><a target="_blank" href="/help/delivery/">Информация о доставке</a><br><a target="_blank" href="/help/payment/">Информация об оплате</a><br><a target="_blank" href="/projects/">Наши выполненные работы</a></p>
    <p><a href="/catalog/vse-deserty-s-logotipom">Десерты с логотипом</a> | <a href="/catalog/deserty-s-fotografiyami">Десерты с фотографиями</a> | <a href="/catalog/piramidy-s-desertami_1">Пирамиды с десертами</a> | <a href="/catalog/sladkie-podarochnye-nabory">Подарочные наборы</a> | <a href="/catalog/svadebnye-deserty">Десерты на свадьбу</a><br><br></p>
    <p><a href="/catalog/makaruny">Макаруны</a> | <a href="/catalog/kapkeyki">Капкейки</a> | <a href="/catalog/pechene">Печенье</a> | <a href="/catalog/torty">Торты</a> | <a href="/catalog/beze">Безе</a> | <a href="/catalog/keyk-popsy">Кейк Попсы</a> | <a href="/catalog/marshmellou">Маршмеллоу</a> | <a href="/catalog/pirozhnye">Пирожные</a></p></div></section>
    <?php
}

/* ========== Контакты (дропдаун в шапке/подвале) ========== */
function cb_contacts_dropdown()
{
    $phone = esc_html(cb_s('phone'));
    $href  = esc_attr(cb_phone_href());
    ?>
    <div class="contacts"><a class="contacts-phone" href="<?= $href ?>"><?= $phone ?> <?= cb_icon('caret-down', 'icon-caret') ?></a><div class="contacts-content"><div class="contacts-header"><a class="contacts-phone" href="<?= $href ?>"><?= $phone ?></a><button type="button" class="btn btn-primary btn-block btn-sm" data-callback> Заказать звонок </button></div><div class="contacts-body"><dl><dt>E-mail</dt><dd><?= esc_html(cb_s('email')) ?></dd></dl><dl><dt>Адрес</dt><dd><?= esc_html(cb_s('address')) ?></dd></dl><dl><dt>Режим работы</dt><dd><?= esc_html(cb_s('worktime')) ?></dd></dl><?php cb_social(); ?></div></div></div>
    <?php
}

function cb_social()
{
    $vk = cb_att_url(get_option('cb_vk_icon'), 'full');
    echo '<ul class="social-list"><li class="social-item"><a class="social-link" href="https://vk.com/candybar_ru" target="_blank" rel="noopener"><img class="social-icon" src="' . esc_attr($vk) . '" alt="ВКонтакте"></a></li></ul>';
}

/* ========== Карточка проекта ========== */
function cb_project_card($post, $subtitle = true)
{
    $terms = get_the_terms($post, 'cb_project_cat');
    $sub   = $terms && !is_wp_error($terms) ? $terms[0]->name : '';
    $img   = cb_att_url(get_post_thumbnail_id($post), 'cb_card');
    echo '<a href="' . esc_attr(cb_rel(get_permalink($post))) . '" class="card"><div class="card-image"><img src="' . esc_attr($img) . '" alt="' . esc_attr(get_the_title($post)) . '" loading="lazy"></div><div class="card-body">';
    if ($subtitle && $sub) {
        echo '<div class="card-subtitle">' . esc_html($sub) . '</div>';
    }
    echo '<div class="card-title">' . esc_html(get_the_title($post)) . '</div><button type="button" class="btn btn-primary btn-sm"> Подробнее </button></div></a>';
}
