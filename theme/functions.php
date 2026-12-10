<?php
/**
 * CandyBar theme bootstrap.
 */
defined('ABSPATH') || exit;

define('CB_VER', '1.0.0');
define('CB_URI', get_template_directory_uri());
define('CB_DIR', get_template_directory());

require CB_DIR . '/inc/helpers.php';
require CB_DIR . '/inc/render.php';
require CB_DIR . '/inc/seo.php';
require CB_DIR . '/inc/ajax.php';

/* ---------- setup ---------- */
add_action('after_setup_theme', function () {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);
    add_theme_support('woocommerce', [
        'thumbnail_image_width' => 460,
        'single_image_width'    => 900,
    ]);
    add_image_size('cb_card', 460, 460, true);
    add_image_size('cb_icon', 96, 96, true);
});

/* Меньше промежуточных размеров — быстрее импорт и меньше диска */
add_filter('intermediate_image_sizes_advanced', function ($sizes) {
    foreach (['medium_large', '1536x1536', '2048x2048', 'woocommerce_gallery_thumbnail', 'shop_catalog', 'shop_single', 'shop_thumbnail'] as $k) {
        unset($sizes[$k]);
    }
    return $sizes;
});
add_filter('big_image_size_threshold', fn() => 1800);

/* ---------- типы записей ---------- */
add_action('init', function () {
    register_post_type('cb_project', [
        'label'        => 'Проекты',
        'labels'       => ['name' => 'Проекты', 'singular_name' => 'Проект', 'add_new_item' => 'Добавить проект'],
        'public'       => true,
        'show_in_rest' => true,
        'menu_icon'    => 'dashicons-format-gallery',
        'supports'     => ['title', 'editor', 'thumbnail', 'excerpt'],
        'rewrite'      => ['slug' => 'project', 'with_front' => false],
        'has_archive'  => false,
    ]);
    register_taxonomy('cb_project_cat', ['cb_project'], [
        'label'        => 'Разделы проектов',
        'hierarchical' => true,
        'public'       => true,
        'show_in_rest' => true,
        'rewrite'      => ['slug' => 'projects', 'with_front' => false, 'hierarchical' => true],
    ]);
    register_post_type('cb_review', [
        'label'        => 'Отзывы',
        'labels'       => ['name' => 'Отзывы', 'singular_name' => 'Отзыв'],
        'public'       => false,
        'show_ui'      => true,
        'show_in_rest' => true,
        'menu_icon'    => 'dashicons-star-filled',
        'supports'     => ['title', 'editor'],
    ]);
    register_post_type('cb_brand', [
        'label'        => 'Наши клиенты',
        'labels'       => ['name' => 'Наши клиенты', 'singular_name' => 'Клиент'],
        'public'       => true,
        'show_in_rest' => true,
        'menu_icon'    => 'dashicons-awards',
        'supports'     => ['title', 'editor', 'thumbnail'],
        'rewrite'      => ['slug' => 'brands', 'with_front' => false],
        'has_archive'  => 'brands',
    ]);
});

/* llms.txt / llms-full.txt */
add_action('init', function () {
    add_rewrite_rule('^llms\.txt$', 'index.php?cb_llms=short', 'top');
    add_rewrite_rule('^llms-full\.txt$', 'index.php?cb_llms=full', 'top');
});
add_filter('redirect_canonical', fn($r) => get_query_var('cb_llms') ? false : $r);
add_filter('query_vars', function ($v) {
    $v[] = 'cb_llms';
    return $v;
});

/* ---------- стили и скрипты ---------- */
add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('cb-inter', 'https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..600&display=swap', [], null);
    wp_enqueue_style('cb-entry', CB_URI . '/assets/css/entry.css', [], CB_VER);
    wp_enqueue_style('cb-swiper', CB_URI . '/assets/css/swiper.css', ['cb-entry'], CB_VER);
    wp_enqueue_style('cb-lightgallery', CB_URI . '/assets/css/lightgallery.css', ['cb-entry'], CB_VER);
    wp_enqueue_style('cb-contacts', CB_URI . '/assets/css/contacts.css', ['cb-entry'], CB_VER);
    wp_enqueue_style('cb-theme', CB_URI . '/assets/css/theme.css', ['cb-entry'], filemtime(CB_DIR . '/assets/css/theme.css'));

    wp_enqueue_script('cb-swiper', CB_URI . '/assets/js/swiper-bundle.min.js', [], '11', true);
    wp_enqueue_script('cb-theme', CB_URI . '/assets/js/theme.js', ['cb-swiper'], filemtime(CB_DIR . '/assets/js/theme.js'), true);
    wp_localize_script('cb-theme', 'CB', [
        'ajax'    => admin_url('admin-ajax.php'),
        'wcAjax'  => class_exists('WC_AJAX') ? WC_AJAX::get_endpoint('%%endpoint%%') : '',
        'cartUrl' => function_exists('wc_get_cart_url') ? wc_get_cart_url() : '/cart/',
        'nonce'   => wp_create_nonce('cb'),
    ]);

    // WooCommerce: не грузим его общие стили на витрине — используем стили сайта
    if (!is_cart() && !is_checkout() && !is_account_page()) {
        wp_dequeue_style('woocommerce-general');
        wp_dequeue_style('woocommerce-layout');
        wp_dequeue_style('woocommerce-smallscreen');
        wp_dequeue_style('wc-blocks-style');
    }
    wp_dequeue_style('wp-block-library');
    wp_dequeue_style('global-styles');
    wp_dequeue_style('classic-theme-styles');
}, 20);

add_filter('woocommerce_enqueue_styles', function ($styles) {
    return (is_cart() || is_checkout() || is_account_page()) ? $styles : [];
});

/* ---------- WooCommerce ---------- */
add_filter('loop_shop_per_page', fn() => 24, 20);
add_filter('woocommerce_add_to_cart_fragments', function ($f) {
    $n = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
    $f['.cb-cart-count'] = '<span class="cart-popup_count cb-cart-count">' . (int) $n . '</span>';
    return $f;
});
// Минимальная партия (min_part) — минимальное количество в корзине
add_filter('woocommerce_quantity_input_args', function ($args, $product) {
    $min = (int) get_post_meta($product->get_id(), '_cb_min_part', true);
    if ($min > 1) {
        $args['min_value'] = $min;
        if (empty($args['input_value']) || $args['input_value'] < $min) {
            $args['input_value'] = $min;
        }
    }
    return $args;
}, 10, 2);
add_filter('woocommerce_add_to_cart_validation', function ($ok, $pid, $qty) {
    $min = (int) get_post_meta($pid, '_cb_min_part', true);
    if ($min > 1 && $qty < $min) {
        wc_add_notice(sprintf('Минимальный заказ этого товара — %d шт.', $min), 'error');
        return false;
    }
    return $ok;
}, 10, 3);
// Сортировка как на сайте: «Наш выбор», популярность, алфавит, цена
add_filter('woocommerce_get_catalog_ordering_args', function ($args, $orderby, $order) {
    if ($orderby === 'title-desc') {
        $args['orderby'] = 'title';
        $args['order']   = 'DESC';
    } elseif ($orderby === 'popularity-asc') {
        $args['orderby']  = 'meta_value_num';
        $args['meta_key'] = 'total_sales';
        $args['order']    = 'ASC';
    }
    return $args;
}, 10, 3);
add_filter('woocommerce_catalog_orderby', function () {
    return [
        'menu_order'     => 'Наш выбор',
        'popularity-asc' => 'Сначала непопулярные',
        'popularity'     => 'Сначала популярные',
        'title'          => 'С начала алфавита',
        'title-desc'     => 'С конца алфавита',
        'price'          => 'Сначала дешевые',
        'price-desc'     => 'Сначала дорогие',
    ];
});
// хлебные крошки/обёртки WooCommerce не используем — они в шаблонах темы
remove_action('woocommerce_before_main_content', 'woocommerce_breadcrumb', 20);
add_filter('woocommerce_show_page_title', '__return_false');

/* Карта сайта WordPress — включить товары, категории, проекты */
add_filter('wp_sitemaps_post_types', function ($t) {
    unset($t['attachment']);
    return $t;
});

/* Без лишнего в <head> */
remove_action('wp_head', 'print_emoji_detection_script', 7);
remove_action('wp_print_styles', 'print_emoji_styles');
remove_action('wp_head', 'wp_generator');
remove_action('wp_head', 'wlwmanifest_link');
remove_action('wp_head', 'rsd_link');
add_filter('show_admin_bar', '__return_false');

/* Минимальная сумма заказа — как на candybar.ru */
add_action('woocommerce_check_cart_items', function () {
    $min = (float) cb_s('minOrderSum', 1000);
    if (WC()->cart && WC()->cart->get_subtotal() < $min) {
        wc_add_notice(sprintf('Минимальная сумма заказа — %s. Добавьте ещё товаров на %s.', cb_price($min), cb_price($min - WC()->cart->get_subtotal())), 'error');
    }
});

/* Оформление заказа: только нужные поля (как на candybar.ru) */
add_filter('woocommerce_checkout_fields', function ($f) {
    foreach (['billing_company', 'billing_address_2', 'billing_postcode', 'billing_state', 'billing_country', 'billing_last_name'] as $k) {
        unset($f['billing'][$k]);
    }
    $f['billing']['billing_first_name']['label'] = 'Имя';
    $f['billing']['billing_first_name']['class'] = ['form-row-wide'];
    $f['billing']['billing_phone']['priority'] = 20;
    $f['billing']['billing_phone']['required'] = true;
    $f['billing']['billing_email']['priority'] = 30;
    $f['billing']['billing_city']['default'] = 'Москва';
    $f['billing']['billing_city']['priority'] = 40;
    $f['billing']['billing_address_1']['label'] = 'Адрес доставки';
    $f['billing']['billing_address_1']['placeholder'] = 'Улица, дом, квартира/офис';
    $f['billing']['billing_address_1']['required'] = false;
    $f['order']['order_comments']['label'] = 'Комментарий к заказу';
    $f['order']['order_comments']['placeholder'] = 'Дата и время доставки, пожелания по оформлению, текст надписи';
    return $f;
});
add_filter('woocommerce_ship_to_different_address_checked', '__return_false');
add_filter('woocommerce_cart_needs_shipping_address', '__return_false');
add_filter('default_checkout_billing_country', fn() => 'RU');
