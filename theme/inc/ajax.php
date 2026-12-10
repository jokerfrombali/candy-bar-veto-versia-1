<?php
defined('ABSPATH') || exit;

/* Заявки «Заказать звонок» / «Оставить отзыв» — сохраняются в админке (Отзывы — как черновик) */
add_action('init', function () {
    register_post_type('cb_lead', [
        'label'    => 'Заявки',
        'labels'   => ['name' => 'Заявки', 'singular_name' => 'Заявка'],
        'public'   => false,
        'show_ui'  => true,
        'menu_icon' => 'dashicons-phone',
        'supports' => ['title', 'editor'],
    ]);
});

function cb_ajax_lead()
{
    check_ajax_referer('cb', 'nonce');
    $type  = sanitize_key($_POST['type'] ?? 'call');
    $name  = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
    $text  = sanitize_textarea_field(wp_unslash($_POST['text'] ?? ''));
    if (!$name || (!$phone && $type === 'call')) {
        wp_send_json_error(['message' => 'Заполните имя и телефон']);
    }
    if ($type === 'review') {
        $id = wp_insert_post(['post_type' => 'cb_review', 'post_status' => 'pending', 'post_title' => $name, 'post_content' => $text]);
        update_post_meta($id, '_cb_rating', max(1, min(5, (int) ($_POST['rating'] ?? 5))));
    } else {
        $id = wp_insert_post(['post_type' => 'cb_lead', 'post_status' => 'publish', 'post_title' => "Звонок: {$name} {$phone}", 'post_content' => $text]);
        wp_mail(get_option('admin_email'), 'CandyBar: заказ звонка', "{$name}\n{$phone}\n{$text}");
    }
    wp_send_json_success(['message' => $type === 'review' ? 'Спасибо! Отзыв появится после модерации.' : 'Спасибо! Мы перезвоним вам в рабочее время.']);
}
add_action('wp_ajax_cb_lead', 'cb_ajax_lead');
add_action('wp_ajax_nopriv_cb_lead', 'cb_ajax_lead');
