<?php
defined('ABSPATH') || exit;

/** Настройки магазина (импортируются из базы) */
function cb_s($key, $default = '')
{
    static $s = null;
    if ($s === null) {
        $s = get_option('cb_settings', []);
    }
    return $s[$key] ?? $default;
}

function cb_phone_href()
{
    return 'tel:' . preg_replace('/[^\d+]/', '', cb_s('phone', '+7 499 703-47-38'));
}

function cb_icon($name, $class = 'btn-icon')
{
    return '<svg class="' . esc_attr($class) . '"><use xlink:href="/images/icons.svg#' . esc_attr($name) . '"></use></svg>';
}

function cb_att_url($id, $size = 'full')
{
    if (!$id) {
        return '/images/pixel.webp';
    }
    $u = wp_get_attachment_image_url((int) $id, $size);
    return $u ? wp_make_link_relative($u) : '/images/pixel.webp';
}

function cb_term_img($term, $size = 'full')
{
    $id = get_term_meta(is_object($term) ? $term->term_id : $term, 'thumbnail_id', true);
    return cb_att_url($id, $size);
}

function cb_rel($url)
{
    return wp_make_link_relative($url);
}

function cb_price($v)
{
    return number_format((float) $v, 0, '', ' ') . ' ₽';
}

/** Дерево категорий каталога в порядке как в меню сайта */
function cb_cat_children($parent = 0, $context = 'left')
{
    $terms = get_terms([
        'taxonomy'   => 'product_cat',
        'parent'     => $parent,
        'hide_empty' => false,
        'orderby'    => 'meta_value_num',
        'meta_key'   => 'order',
        'order'      => 'ASC',
    ]);
    if (is_wp_error($terms)) {
        return [];
    }
    $flag = $context === 'left' ? 'cb_hide_left' : 'cb_hide_cat';
    return array_values(array_filter($terms, fn($t) => $t->slug !== 'uncategorized' && !get_term_meta($t->term_id, $flag, true)));
}

function cb_cat_tree()
{
    $tree = get_transient('cb_cat_tree');
    if ($tree !== false) {
        return $tree;
    }
    $tree = [];
    foreach (cb_cat_children(0, 'left') as $t) {
        $node = ['term' => $t, 'url' => cb_rel(get_term_link($t)), 'img' => cb_term_img($t, 'cb_icon'), 'children' => []];
        foreach (cb_cat_children($t->term_id, 'left') as $c) {
            $node['children'][] = ['term' => $c, 'url' => cb_rel(get_term_link($c)), 'img' => cb_term_img($c, 'thumbnail')];
        }
        $tree[] = $node;
    }
    set_transient('cb_cat_tree', $tree, DAY_IN_SECONDS);
    return $tree;
}
add_action('edited_product_cat', fn() => delete_transient('cb_cat_tree'));
add_action('created_product_cat', fn() => delete_transient('cb_cat_tree'));

function cb_project_tree()
{
    $out = [];
    $tops = get_terms(['taxonomy' => 'cb_project_cat', 'parent' => 0, 'hide_empty' => false, 'orderby' => 'meta_value_num', 'meta_key' => 'order']);
    foreach ((array) $tops as $t) {
        $kids = get_terms(['taxonomy' => 'cb_project_cat', 'parent' => $t->term_id, 'hide_empty' => false, 'orderby' => 'meta_value_num', 'meta_key' => 'order']);
        $out[] = ['term' => $t, 'url' => cb_rel(get_term_link($t)), 'children' => is_wp_error($kids) ? [] : $kids];
    }
    return $out;
}

/** Цепочка предков термина (от корня) */
function cb_term_chain($term)
{
    $chain = [];
    $ids = array_reverse(get_ancestors($term->term_id, $term->taxonomy));
    foreach ($ids as $id) {
        $chain[] = get_term($id, $term->taxonomy);
    }
    $chain[] = $term;
    return $chain;
}

/** Основная категория товара (самая глубокая, видимая в меню) */
function cb_primary_cat($product_id)
{
    $terms = get_the_terms($product_id, 'product_cat');
    if (!$terms || is_wp_error($terms)) {
        return null;
    }
    $prim = (int) get_post_meta($product_id, '_cb_primary_cat', true);
    if ($prim) {
        foreach ($terms as $t) {
            if ($t->term_id === $prim) {
                return $t;
            }
        }
    }
    usort($terms, fn($a, $b) => count(get_ancestors($a->term_id, 'product_cat')) <=> count(get_ancestors($b->term_id, 'product_cat')));
    return $terms[0];
}

/** JSON массивы в мета */
function cb_meta_json($id, $key, $term = false)
{
    $raw = $term ? get_term_meta($id, $key, true) : get_post_meta($id, $key, true);
    $v = is_string($raw) ? json_decode($raw, true) : $raw;
    return is_array($v) ? $v : [];
}

/** Собираем FAQ со страницы для FAQPage JSON-LD */
function cb_collect_faq($items = null)
{
    static $all = [];
    if ($items !== null) {
        foreach ($items as $i) {
            $all[] = $i;
        }
    }
    return $all;
}
