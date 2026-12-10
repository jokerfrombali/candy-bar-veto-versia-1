<?php
/**
 * Импорт базы CandyBar в WordPress/WooCommerce.
 * Запуск: ./wp.sh eval-file /import/../tools/import.php <stage>
 *   stage: setup | cats | products | projects | misc | all
 * Идемпотентный: повторный запуск обновляет записи по мета _cb_id.
 */
if (!defined('ABSPATH')) {
    exit;
}
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
wp_suspend_cache_invalidation(true);
wp_defer_term_counting(true);

$stage = $args[0] ?? 'all';
$limit = isset($args[1]) ? (int) $args[1] : 0;
$D = json_decode(file_get_contents('/import/data.json'), true);
define('CB_IMP', '/import/');

function cb_log($m)
{
    WP_CLI::log('[' . date('H:i:s') . '] ' . $m);
}

/** Фото из базы → вложение медиатеки (кэш по имени файла) */
function cb_attach($rel, $title = '', $parent = 0)
{
    if (!$rel) {
        return 0;
    }
    $src = CB_IMP . $rel;
    if (!file_exists($src)) {
        return 0;
    }
    $key = basename($src);
    $found = get_posts(['post_type' => 'attachment', 'post_status' => 'any', 'meta_key' => '_cb_src', 'meta_value' => $key, 'fields' => 'ids', 'numberposts' => 1]);
    if ($found) {
        return $found[0];
    }
    $up = wp_upload_dir();
    $dir = $up['basedir'] . '/cb/' . substr(md5($key), 0, 2);
    wp_mkdir_p($dir);
    $name = preg_replace('/^[0-9a-f]{10}_/', '', $key);
    $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $slug = cb_translit(mb_substr($title ?: 'candybar', 0, 60));
    $dest = $dir . '/' . ($slug ? $slug . '-' : '') . substr(md5($key), 0, 6) . '.' . $ext;
    copy($src, $dest);
    $ft = wp_check_filetype($dest);
    $id = wp_insert_attachment([
        'post_mime_type' => $ft['type'],
        'post_title'     => $title ?: $name,
        'post_status'    => 'inherit',
    ], $dest, $parent);
    if (is_wp_error($id)) {
        return 0;
    }
    update_post_meta($id, '_cb_src', $key);
    update_post_meta($id, '_wp_attachment_image_alt', $title);
    wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $dest));
    return $id;
}

function cb_translit($s)
{
    $map = ['а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'kh','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'shch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya'];
    $s = strtr(mb_strtolower($s), $map);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-');
}

function cb_find($type, $cbid)
{
    $q = get_posts(['post_type' => $type, 'post_status' => 'any', 'meta_key' => '_cb_id', 'meta_value' => (string) $cbid, 'fields' => 'ids', 'numberposts' => 1]);
    return $q ? $q[0] : 0;
}

function cb_page($slug, $title, $content = '', $parent = 0, $meta = [])
{
    $p = get_page_by_path($parent ? get_post_field('post_name', $parent) . '/' . $slug : $slug);
    $data = ['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $title, 'post_content' => $content, 'post_parent' => $parent];
    if ($p) {
        $data['ID'] = $p->ID;
    }
    $id = wp_insert_post(wp_slash($data));
    foreach ($meta as $k => $v) {
        update_post_meta($id, $k, is_array($v) ? wp_slash(json_encode($v, JSON_UNESCAPED_UNICODE)) : $v);
    }
    return $id;
}

/* ================= SETUP ================= */
if (in_array($stage, ['setup', 'all'])) {
    update_option('cb_settings', $D['settings']);
    update_option('blogdescription', 'Производство европейских и американских десертов');
    update_option('woocommerce_weight_unit', 'g');
    update_option('woocommerce_currency', 'RUB');
    update_option('woocommerce_currency_pos', 'right_space');
    update_option('woocommerce_price_thousand_sep', ' ');
    update_option('woocommerce_price_num_decimals', 0);
    update_option('woocommerce_default_country', 'RU:MOW');
    update_option('woocommerce_store_city', 'Москва');
    update_option('woocommerce_store_address', 'Измайловский вал, д. 20, стр. 3');
    update_option('woocommerce_calc_taxes', 'no');
    update_option('woocommerce_enable_guest_checkout', 'yes');
    update_option('woocommerce_coming_soon', 'no');
    update_option('woocommerce_store_pages_only', 'no');
    update_option('woocommerce_thumbnail_cropping', '1:1');
    update_option('woocommerce_permalinks', ['product_base' => '/product', 'category_base' => 'catalog', 'tag_base' => 'product-tag', 'attribute_base' => '', 'use_verbose_page_rules' => false]);
    update_option('woocommerce_cod_settings', ['enabled' => 'yes', 'title' => 'Оплата при получении', 'description' => 'Наличными или картой курьеру / при самовывозе.']);
    update_option('woocommerce_bacs_settings', ['enabled' => 'yes', 'title' => 'Безналичный расчёт (для юрлиц)', 'description' => 'Выставим счёт после подтверждения заказа менеджером.']);

    // Доставка: Москва — курьер 500 ₽ / самовывоз бесплатно
    if (class_exists('WC_Shipping_Zones') && !WC_Shipping_Zones::get_zones()) {
        $zone = new WC_Shipping_Zone();
        $zone->set_zone_name('Москва и область');
        $zone->add_location('RU', 'country');
        $zone->save();
        $fr = $zone->add_shipping_method('flat_rate');
        update_option('woocommerce_flat_rate_' . $fr . '_settings', ['title' => 'Курьер по Москве (в пределах МКАД)', 'cost' => '500', 'tax_status' => 'none']);
        $lp = $zone->add_shipping_method('local_pickup');
        update_option('woocommerce_local_pickup_' . $lp . '_settings', ['title' => 'Самовывоз: Измайловский вал, 20с3', 'cost' => '0', 'tax_status' => 'none']);
    }
    // Страницы
    $home = cb_page('home', 'Главная');
    $shop = cb_page('catalog', 'Каталог сладостей и десертов');
    update_option('show_on_front', 'page');
    update_option('page_on_front', $home);
    update_option('woocommerce_shop_page_id', $shop);
    update_option('woocommerce_cart_page_id', cb_page('cart', 'Корзина', '[woocommerce_cart]'));
    update_option('woocommerce_checkout_page_id', cb_page('checkout', 'Оформление заказа', '[woocommerce_checkout]'));
    update_option('woocommerce_myaccount_page_id', cb_page('personal', 'Личный кабинет', '[woocommerce_my_account]'));
    $help = cb_page('help', 'Помощь покупателю', '<ul><li><a href="/help/delivery/">Доставка</a></li><li><a href="/help/payment/">Оплата</a></li><li><a href="/help/company/">О компании</a></li><li><a href="/info/faq/">Вопросы и ответы</a></li></ul>');
    $info = cb_page('info', 'Информация', '<ul><li><a href="/info/faq/">Вопросы и ответы</a></li><li><a href="/info/vacancy/">Вакансии</a></li></ul>');
    foreach ($D['pages'] as $slug => $p) {
        $parent = $p['parent'] === 'help' ? $help : 0;
        cb_page($slug, $p['title'], $p['content'], $parent, array_filter([
            '_cb_ai_lead'  => $p['ai_lead'] ?? '',
            '_cb_ai_facts' => $p['ai_facts'] ?? [],
        ]));
    }
    // FAQ для страниц доставки/оплаты
    $faqDelivery = [
        ['Сколько стоит доставка десертов по Москве?', 'В пределах МКАД — 500 ₽ для десертов и 1500 ₽ для тортов. За МКАД до 5 км — 600 ₽ (торты — 1500 ₽) + 100 ₽ за каждые следующие 5 км.'],
        ['Можно ли получить заказ завтра?', 'Да, если оформить заказ до 16:00 — доставим на следующий день (при наличии свободных интервалов).'],
        ['Есть ли самовывоз?', 'Да, бесплатный самовывоз: Москва, Измайловский вал, д. 20, стр. 3, Пн–Пт 10:00–19:30, после 100% предоплаты и согласования с менеджером.'],
        ['Какая минимальная сумма заказа?', 'Минимальная сумма заказа — 1000 ₽.'],
    ];
    update_post_meta(get_page_by_path('help/delivery')->ID, '_cb_ai_faq', wp_slash(json_encode($faqDelivery, JSON_UNESCAPED_UNICODE)));
    cb_page('reviews', 'Отзывы');
    cb_page('projects', 'Наши проекты');
    cb_page('faq', 'Вопросы и ответы', '', $info);
    cb_page('vacancy', 'Вакансии', '', $info);
    update_option('cb_faq', $D['faq']);
    update_option('cb_vacancies', $D['vacancies']);
    // удалить стандартный контент
    foreach (['hello-world', 'sample-page', 'privacy-policy', 'refund_returns', 'shop', 'my-account'] as $s) {
        foreach (get_posts(['name' => $s, 'post_type' => ['post', 'page'], 'post_status' => 'any', 'numberposts' => -1]) as $p) {
            if (!in_array($p->ID, [$shop, $home])) {
                wp_delete_post($p->ID, true);
            }
        }
    }
    flush_rewrite_rules();
    cb_log('setup done');
}

/* ================= КАТЕГОРИИ ================= */
if (in_array($stage, ['cats', 'all'])) {
    $map = [];
    $cats = $D['categories'];
    usort($cats, fn($a, $b) => $a['depth'] <=> $b['depth']);
    foreach ($cats as $c) {
        $parent = $c['parent_id'] && $c['parent_id'] !== '0' ? ($map[$c['parent_id']] ?? 0) : 0;
        $ex = get_term_by('slug', $c['code'], 'product_cat');
        $args = ['slug' => $c['code'], 'parent' => $parent, 'description' => $c['lead']];
        if ($ex) {
            wp_update_term($ex->term_id, 'product_cat', $args + ['name' => $c['name']]);
            $tid = $ex->term_id;
        } else {
            $r = wp_insert_term($c['name'], 'product_cat', $args);
            if (is_wp_error($r)) {
                cb_log('cat error ' . $c['code'] . ': ' . $r->get_error_message());
                continue;
            }
            $tid = $r['term_id'];
        }
        $map[$c['id']] = $tid;
        update_term_meta($tid, '_cb_id', $c['id']);
        update_term_meta($tid, 'order', $c['sort']);
        update_term_meta($tid, 'cb_sort_cat', $c['sort_cat']);
        update_term_meta($tid, 'cb_hide_left', $c['hide_left'] ? 1 : 0);
        update_term_meta($tid, 'cb_hide_cat', $c['hide_cat'] ? 1 : 0);
        update_term_meta($tid, 'cb_h1', $c['h1']);
        update_term_meta($tid, 'cb_meta_title', $c['meta_title']);
        update_term_meta($tid, 'cb_meta_desc', $c['meta_desc']);
        update_term_meta($tid, 'cb_seo_text', wp_slash($c['seo_text']));
        update_term_meta($tid, 'cb_ai_facts', wp_slash(json_encode($c['ai_facts'], JSON_UNESCAPED_UNICODE)));
        update_term_meta($tid, 'cb_ai_faq', wp_slash(json_encode($c['ai_faq'], JSON_UNESCAPED_UNICODE)));
        if ($c['image']) {
            update_term_meta($tid, 'thumbnail_id', cb_attach($c['image'], $c['name']));
        }
    }
    update_option('cb_cat_map', $map);
    delete_transient('cb_cat_tree');
    cb_log('cats: ' . count($map));
}

/* ================= ТОВАРЫ ================= */
if (in_array($stage, ['products', 'all'])) {
    $map = get_option('cb_cat_map', []);
    $n = 0;
    foreach ($D['products'] as $order => $p) {
        if ($limit && $n >= $limit) {
            break;
        }
        $pid = cb_find('product', $p['id']);
        if ($pid && get_post_meta($pid, '_cb_done', true) && !in_array('--force', $args)) {
            continue;
        }
        $product = $pid ? wc_get_product($pid) : new WC_Product_Simple();
        $product->set_name($p['name']);
        $product->set_slug($p['code']);
        $product->set_status('publish');
        $product->set_menu_order($order);
        $product->set_catalog_visibility('visible');
        // описание: ответ-first + оригинальный текст
        $detail = trim($p['detail']);
        $content = $detail ? wpautop($detail) : '<p>' . esc_html($p['ai_lead']) . '</p>';
        $product->set_description($content);
        $product->set_short_description($p['ai_lead']);
        if ($p['price'] > 0) {
            $product->set_regular_price((string) ($p['regular_price'] ?: $p['price']));
            $product->set_sale_price($p['regular_price'] > $p['price'] ? (string) $p['price'] : '');
        } else {
            $product->set_regular_price('');
        }
        if ($p['weight']) {
            $product->set_weight((string) $p['weight']);
        }
        try {
            if ($p['sku']) {
                $product->set_sku($p['sku']);
            }
        } catch (Exception $e) {
            try {
                $product->set_sku($p['sku'] . '-' . $p['id']);
            } catch (Exception $e2) {
            }
        }
        $product->set_stock_status($p['can_buy'] || $p['price'] > 0 ? 'instock' : 'outofstock');
        $product->set_sold_individually(false);
        $cats = array_values(array_filter(array_map(fn($c) => $map[$c] ?? 0, $p['cats'])));
        $product->set_category_ids($cats);
        // атрибуты из свойств (видимы на карточке и в фидах)
        $attrs = [];
        foreach ($p['props'] as $k => $v) {
            $a = new WC_Product_Attribute();
            $a->set_name($k);
            $a->set_options(array_map('strval', is_array($v) ? $v : [$v]));
            $a->set_visible(true);
            $a->set_variation(false);
            $attrs[] = $a;
        }
        $product->set_attributes($attrs);
        $pid = $product->save();

        // фото
        $ids = [];
        foreach ($p['images'] as $i => $img) {
            $ids[] = cb_attach($img, $p['name'] . ($i ? ' — фото ' . ($i + 1) : ''), $pid);
        }
        $ids = array_values(array_filter($ids));
        if ($ids) {
            $product->set_image_id($ids[0]);
            $product->set_gallery_image_ids(array_slice($ids, 1));
            $product->save();
        }
        update_post_meta($pid, '_cb_id', (string) $p['id']);
        update_post_meta($pid, '_cb_min_part', (int) $p['min_part']);
        update_post_meta($pid, '_cb_weight_g', $p['weight']);
        update_post_meta($pid, '_cb_props', wp_slash(json_encode($p['props'], JSON_UNESCAPED_UNICODE)));
        update_post_meta($pid, '_cb_facts', wp_slash(json_encode($p['ai_facts'], JSON_UNESCAPED_UNICODE)));
        update_post_meta($pid, '_cb_faq', wp_slash(json_encode($p['ai_faq'], JSON_UNESCAPED_UNICODE)));
        update_post_meta($pid, '_cb_meta_title', $p['meta_title']);
        update_post_meta($pid, '_cb_meta_desc', $p['meta_desc'] ?: $p['ai_lead']);
        // основная категория: первая в исходнике (самая точная, напр. «Капкейки › По цветам и вкусам»)
        if ($cats) {
            update_post_meta($pid, '_cb_primary_cat', $map[$p['cats'][0]] ?? $cats[0]);
        }
        update_post_meta($pid, '_cb_done', 1);
        $n++;
        if ($n % 25 === 0) {
            cb_log("products: {$n}");
            wp_cache_flush();
        }
    }
    wp_defer_term_counting(false);
    cb_log("products done: {$n}");
}

/* ================= ТОЛЬКО ТЕКСТЫ/МЕТА ТОВАРОВ (без фото) ================= */
if ($stage === 'texts') {
    foreach ($D['products'] as $p) {
        $pid = cb_find('product', $p['id']);
        if (!$pid) {
            continue;
        }
        $detail = trim($p['detail']);
        wp_update_post(wp_slash(['ID' => $pid, 'post_content' => $detail ? wpautop($detail) : '<p>' . esc_html($p['ai_lead']) . '</p>', 'post_excerpt' => $p['ai_lead']]));
        update_post_meta($pid, '_cb_facts', wp_slash(json_encode($p['ai_facts'], JSON_UNESCAPED_UNICODE)));
        update_post_meta($pid, '_cb_faq', wp_slash(json_encode($p['ai_faq'], JSON_UNESCAPED_UNICODE)));
        update_post_meta($pid, '_cb_meta_desc', $p['meta_desc'] ?: $p['ai_lead']);
    }
    cb_log('texts updated');
}

/* ================= ПРОЕКТЫ ================= */
if (in_array($stage, ['projects', 'all'])) {
    $tmap = [];
    foreach ($D['project_cats'] as $i => $c) {
        $parent = $c['parent'] ? ($tmap[$c['parent']] ?? 0) : 0;
        $ex = get_term_by('slug', $c['code'], 'cb_project_cat');
        $args = ['slug' => $c['code'], 'parent' => $parent, 'description' => $c['description']];
        $tid = $ex ? $ex->term_id : wp_insert_term($c['name'], 'cb_project_cat', $args)['term_id'];
        if ($ex) {
            wp_update_term($tid, 'cb_project_cat', $args);
        }
        $tmap[$c['code']] = $tid;
        update_term_meta($tid, 'order', $i);
        if ($c['image']) {
            update_term_meta($tid, 'thumbnail_id', cb_attach($c['image'], $c['name']));
        }
    }
    // описание услуги «Оформление кендибаров» (общий блок карточки проекта)
    $frag = @file_get_contents('/import/project_service.html');
    if ($frag) {
        update_option('cb_project_service_oformlenie-candybarov', $frag);
    }
    $n = 0;
    foreach ($D['projects'] as $order => $p) {
        $id = cb_find('cb_project', $p['id']);
        if ($id && get_post_meta($id, '_cb_done', true)) {
            continue;
        }
        $catName = get_term($tmap[$p['cat']] ?? 0)->name ?? '';
        $lead = sprintf('<p><strong>%s — проект мастерской десертов CandyBar в разделе «%s».</strong> На фото — оформление и десерты, которые мы подготовили для этого мероприятия. Похожий сладкий стол или набор можно заказать по телефону %s.</p>', esc_html($p['name']), esc_html($catName), esc_html($D['settings']['phone']));
        $id = wp_insert_post(wp_slash(['ID' => $id, 'post_type' => 'cb_project', 'post_status' => 'publish', 'post_title' => $p['name'], 'post_name' => $p['code'], 'post_content' => $lead . $p['description'], 'menu_order' => $order]));
        wp_set_object_terms($id, array_values(array_unique(array_filter([$tmap[$p['cat']] ?? 0]))), 'cb_project_cat');
        $ids = [];
        foreach ($p['images'] as $i => $img) {
            $ids[] = cb_attach($img, $p['name'] . ($i ? ' — фото ' . ($i + 1) : ''), $id);
        }
        $ids = array_values(array_filter($ids));
        if ($ids) {
            set_post_thumbnail($id, $ids[0]);
            update_post_meta($id, '_cb_gallery', array_slice($ids, 1));
        }
        update_post_meta($id, '_cb_id', $p['id']);
        update_post_meta($id, '_cb_done', 1);
        if (++$n % 20 === 0) {
            cb_log("projects: {$n}");
        }
    }
    cb_log("projects done: {$n}");
}

/* ================= ОТЗЫВЫ, КЛИЕНТЫ, ГЛАВНАЯ ================= */
if (in_array($stage, ['misc', 'all'])) {
    foreach ($D['reviews'] as $r) {
        $id = cb_find('cb_review', $r['id']);
        $date = DateTime::createFromFormat('d.m.Y', $r['date'] ?: '01.01.2020');
        $id = wp_insert_post(wp_slash(['ID' => $id, 'post_type' => 'cb_review', 'post_status' => 'publish', 'post_title' => $r['name'], 'post_content' => $r['text'], 'post_date' => $date ? $date->format('Y-m-d 12:00:00') : current_time('mysql')]));
        update_post_meta($id, '_cb_id', $r['id']);
        update_post_meta($id, '_cb_rating', $r['rating']);
    }
    foreach ($D['brands'] as $i => $b) {
        $id = cb_find('cb_brand', $b['id']);
        $id = wp_insert_post(wp_slash(['ID' => $id, 'post_type' => 'cb_brand', 'post_status' => 'publish', 'post_title' => $b['name'], 'post_name' => $b['id'], 'post_content' => $b['text'], 'menu_order' => $i]));
        update_post_meta($id, '_cb_id', $b['id']);
        if ($b['image']) {
            set_post_thumbnail($id, cb_attach($b['image'], $b['name']));
        }
        if ($b['detail']) {
            update_post_meta($id, '_cb_detail_image', cb_attach($b['detail'], $b['name']));
        }
    }
    $home = $D['home'];
    foreach ($home['slides'] as &$s) {
        foreach (['desktop', 'tablet', 'mobile'] as $k) {
            $s[$k] = cb_attach($s[$k], $s['name']);
        }
    }
    unset($s);
    foreach ($home['popular'] as &$c) {
        $c['image'] = cb_attach($c['image'], $c['name']);
    }
    unset($c);
    update_option('cb_home', $home);
    $vk = $D['social']['data'][0]['image'] ?? '';
    if ($vk) {
        $local = glob('/import/photos_raw/photos/*/*_' . basename($vk));
        if ($local) {
            update_option('cb_vk_icon', cb_attach(str_replace('/import/', '', $local[0]), 'ВКонтакте'));
        }
    }
    cb_log('misc done');
}
wp_suspend_cache_invalidation(false);
foreach (['product_cat', 'cb_project_cat'] as $tx) {
    delete_option($tx . '_children');
    clean_taxonomy_cache($tx);
    _get_term_hierarchy($tx);
}
delete_transient('cb_cat_tree');
flush_rewrite_rules(false);
