<?php
/**
 * SEO + AI/GEO: мета-теги, Schema.org JSON-LD, llms.txt, robots.txt.
 */
defined('ABSPATH') || exit;

/* ---------- <title> и description ---------- */
function cb_seo_title()
{
    if (is_front_page()) {
        return cb_s('indexMetaTitle', get_bloginfo('name'));
    }
    if (is_product_category() || is_tax('cb_project_cat')) {
        $t = get_queried_object();
        $mt = get_term_meta($t->term_id, 'cb_meta_title', true);
        return ($mt ?: $t->name) . ' | CandyBar';
    }
    if (is_singular()) {
        $id = get_queried_object_id();
        $mt = get_post_meta($id, '_cb_meta_title', true);
        if (is_singular('product')) {
            return $mt ? $mt . ' | CandyBar' : get_the_title($id) . ' — купить в Москве | CandyBar';
        }
        return ($mt ?: get_the_title($id)) . ' | CandyBar';
    }
    if (is_post_type_archive('cb_brand')) {
        return 'Наши клиенты | CandyBar';
    }
    if (function_exists('is_shop') && is_shop()) {
        return 'Каталог сладостей и десертов | CandyBar';
    }
    if (is_search()) {
        return 'Поиск: ' . get_search_query() . ' | CandyBar';
    }
    return '';
}

function cb_seo_desc()
{
    if (is_front_page()) {
        return cb_s('indexMetaDescription');
    }
    if (is_product_category() || is_tax('cb_project_cat')) {
        $t = get_queried_object();
        return get_term_meta($t->term_id, 'cb_meta_desc', true) ?: wp_strip_all_tags(term_description($t));
    }
    if (is_singular()) {
        $id = get_queried_object_id();
        $d = get_post_meta($id, '_cb_meta_desc', true);
        if (!$d) {
            $d = has_excerpt($id) ? get_the_excerpt($id) : wp_trim_words(wp_strip_all_tags(get_post_field('post_content', $id)), 35, '…');
        }
        return $d;
    }
    return get_bloginfo('description');
}

add_filter('pre_get_document_title', function () {
    $t = cb_seo_title();
    return $t ? preg_replace('/(\s*\|\s*CandyBar)+(\s*\|\s*CandyBar)$/u', '$2', $t) : $t;
});

add_action('wp_head', function () {
    $desc = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) cb_seo_desc())));
    $url  = home_url(add_query_arg([], $GLOBALS['wp']->request ? '/' . $GLOBALS['wp']->request . '/' : '/'));
    if (is_paged()) {
        echo '<meta name="robots" content="noindex,follow">' . "\n";
    }
    if ($desc) {
        echo '<meta name="description" content="' . esc_attr(mb_substr($desc, 0, 300)) . '">' . "\n";
    }
    if (is_front_page()) {
        echo '<meta name="keywords" content="' . esc_attr(cb_s('indexMetaKeywords')) . '">' . "\n";
    }
    echo '<link rel="canonical" href="' . esc_url($url) . '">' . "\n";
    echo '<link rel="icon" href="/images/favicon.png">' . "\n";
    echo '<link rel="alternate" type="text/plain" title="llms.txt" href="' . esc_url(home_url('/llms.txt')) . '">' . "\n";
    // Open Graph
    $img = '';
    if (is_singular() && has_post_thumbnail()) {
        $img = get_the_post_thumbnail_url(null, 'large');
    } elseif (is_product_category()) {
        $img = home_url(cb_term_img(get_queried_object(), 'large'));
    }
    echo '<meta property="og:type" content="' . (is_singular('product') ? 'product' : 'website') . '">' . "\n";
    echo '<meta property="og:site_name" content="CandyBar — мастерская десертов">' . "\n";
    echo '<meta property="og:locale" content="ru_RU">' . "\n";
    echo '<meta property="og:title" content="' . esc_attr(cb_seo_title()) . '">' . "\n";
    if ($desc) {
        echo '<meta property="og:description" content="' . esc_attr(mb_substr($desc, 0, 300)) . '">' . "\n";
    }
    echo '<meta property="og:url" content="' . esc_url($url) . '">' . "\n";
    if ($img) {
        echo '<meta property="og:image" content="' . esc_url($img) . '">' . "\n";
    }
}, 1);

/* ---------- JSON-LD ---------- */
function cb_org_schema()
{
    $c = cb_s('coordinates', ['37.719855', '55.785043']);
    return [
        '@type'       => ['Bakery', 'Organization'],
        '@id'         => home_url('/#org'),
        'name'        => 'CandyBar — мастерская десертов',
        'alternateName' => ['Кэнди Бар', 'Candy Bar', 'Мастерская десертов CandyBar'],
        'url'         => home_url('/'),
        'logo'        => home_url('/images/logo.webp'),
        'image'       => home_url('/images/about.webp'),
        'description' => 'Московская мастерская европейских и американских десертов с 2011 года: макаруны, капкейки, печенье, торты, десерты с логотипом и фотопечатью, подарочные наборы, оформление кенди-баров и корпоративные подарки.',
        'telephone'   => cb_s('phone'),
        'email'       => cb_s('email'),
        'foundingDate' => '2011',
        'priceRange'  => '₽₽',
        'currenciesAccepted' => 'RUB',
        'paymentAccepted' => 'Наличные, банковская карта, безналичный расчёт, Yandex Pay',
        'servesCuisine' => ['Европейские десерты', 'Американские десерты'],
        'address'     => [
            '@type'           => 'PostalAddress',
            'streetAddress'   => 'Измайловский вал, д. 20, стр. 3',
            'addressLocality' => 'Москва',
            'addressCountry'  => 'RU',
        ],
        'geo'         => ['@type' => 'GeoCoordinates', 'latitude' => (float) $c[1], 'longitude' => (float) $c[0]],
        'openingHoursSpecification' => [[
            '@type'     => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
            'opens'     => '10:00',
            'closes'    => '20:00',
        ]],
        'areaServed'  => ['@type' => 'City', 'name' => 'Москва'],
        'sameAs'      => ['https://vk.com/candybar_ru', 'https://candybar.ru'],
    ];
}

function cb_breadcrumb_schema()
{
    $items = $GLOBALS['cb_breadcrumbs'] ?? [];
    if (!$items) {
        return null;
    }
    $list = [];
    foreach ($items as $i => $it) {
        $e = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $it['name']];
        if (!empty($it['url'])) {
            $e['item'] = home_url($it['url']);
        }
        $list[] = $e;
    }
    return ['@type' => 'BreadcrumbList', 'itemListElement' => $list];
}

function cb_product_schema($product)
{
    $id   = $product->get_id();
    $imgs = array_filter(array_merge([$product->get_image_id()], $product->get_gallery_image_ids()));
    $props = [];
    foreach (cb_meta_json($id, '_cb_props') as $k => $v) {
        $props[] = ['@type' => 'PropertyValue', 'name' => $k, 'value' => is_array($v) ? implode(', ', $v) : (string) $v];
    }
    $cat = cb_primary_cat($id);
    $s = [
        '@type'       => 'Product',
        '@id'         => get_permalink($id) . '#product',
        'name'        => $product->get_name(),
        'url'         => get_permalink($id),
        'sku'         => $product->get_sku() ?: (string) $id,
        'description' => wp_strip_all_tags($product->get_short_description() ?: $product->get_description()),
        'image'       => array_values(array_map(fn($i) => wp_get_attachment_image_url($i, 'large'), $imgs)),
        'brand'       => ['@type' => 'Brand', 'name' => 'CandyBar'],
        'manufacturer' => ['@id' => home_url('/#org')],
        'category'    => $cat ? $cat->name : null,
        'additionalProperty' => $props,
    ];
    if ($w = get_post_meta($id, '_cb_weight_g', true)) {
        $s['weight'] = ['@type' => 'QuantitativeValue', 'value' => (float) $w, 'unitCode' => 'GRM'];
    }
    if ((float) $product->get_price() > 0) {
        $min = max(1, (int) get_post_meta($id, '_cb_min_part', true));
        $s['offers'] = [
            '@type'         => 'Offer',
            'url'           => get_permalink($id),
            'price'         => (float) $product->get_price(),
            'priceCurrency' => 'RUB',
            'availability'  => 'https://schema.org/InStock',
            'itemCondition' => 'https://schema.org/NewCondition',
            'seller'        => ['@id' => home_url('/#org')],
            'eligibleQuantity' => ['@type' => 'QuantitativeValue', 'minValue' => $min, 'unitCode' => 'C62'],
            'areaServed'    => 'Москва',
            'shippingDetails' => [
                '@type' => 'OfferShippingDetails',
                'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => 500, 'currency' => 'RUB'],
                'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'RU', 'addressRegion' => 'Москва'],
            ],
        ];
    }
    return array_filter($s, fn($v) => $v !== null && $v !== []);
}

add_action('wp_footer', function () {
    $graph = [cb_org_schema(), [
        '@type'     => 'WebSite',
        '@id'       => home_url('/#website'),
        'url'       => home_url('/'),
        'name'      => 'CandyBar',
        'inLanguage' => 'ru-RU',
        'publisher' => ['@id' => home_url('/#org')],
        'potentialAction' => [
            '@type'       => 'SearchAction',
            'target'      => home_url('/?s={search_term_string}&post_type=product'),
            'query-input' => 'required name=search_term_string',
        ],
    ]];
    if ($bc = cb_breadcrumb_schema()) {
        $graph[] = $bc;
    }
    if (is_singular('product')) {
        $graph[] = cb_product_schema(wc_get_product(get_queried_object_id()));
    }
    if (is_product_category() || is_shop()) {
        global $wp_query;
        $list = [];
        foreach ($wp_query->posts as $i => $p) {
            $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'url' => get_permalink($p), 'name' => get_the_title($p)];
        }
        $graph[] = [
            '@type' => 'CollectionPage',
            'name'  => is_shop() ? 'Каталог сладостей и десертов' : single_term_title('', false),
            'url'   => home_url(add_query_arg([], $GLOBALS['wp']->request) . '/'),
            'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => (int) $wp_query->found_posts, 'itemListElement' => $list],
        ];
    }
    if (is_singular('cb_project')) {
        $graph[] = [
            '@type' => 'CreativeWork',
            'name'  => get_the_title(),
            'url'   => get_permalink(),
            'image' => get_the_post_thumbnail_url(null, 'large'),
            'creator' => ['@id' => home_url('/#org')],
            'about' => 'Оформление сладкого стола (кенди-бара) и десерты от CandyBar',
        ];
    }
    if (is_page('reviews')) {
        $q = get_posts(['post_type' => 'cb_review', 'numberposts' => -1, 'fields' => 'ids']);
        $sum = 0;
        $rev = [];
        foreach ($q as $i => $rid) {
            $r = (int) get_post_meta($rid, '_cb_rating', true) ?: 5;
            $sum += $r;
            if ($i < 30) {
                $rev[] = ['@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => get_the_title($rid)], 'datePublished' => get_the_date('Y-m-d', $rid), 'reviewBody' => wp_strip_all_tags(get_post_field('post_content', $rid)), 'reviewRating' => ['@type' => 'Rating', 'ratingValue' => $r, 'bestRating' => 5]];
            }
        }
        if ($q) {
            $graph[0]['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => round($sum / count($q), 2), 'reviewCount' => count($q), 'bestRating' => 5];
            $graph[0]['review'] = $rev;
        }
    }
    $faq = cb_collect_faq();
    if ($faq) {
        $graph[] = ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($qa) => [
            '@type' => 'Question',
            'name'  => $qa[0] ?? $qa['q'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => wp_strip_all_tags($qa[1] ?? $qa['a'])],
        ], $faq)];
    }
    echo '<script type="application/ld+json">' . wp_json_encode(['@context' => 'https://schema.org', '@graph' => array_values($graph)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
}, 99);

/* ---------- robots.txt: открыть сайт поисковым и ИИ-ботам ---------- */
add_filter('robots_txt', function ($out, $public) {
    $bots = ['Googlebot', 'Yandex', 'Bingbot', 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended', 'YandexAdditional', 'CCBot', 'Amazonbot', 'DuckAssistBot', 'meta-externalagent'];
    $o = "# CandyBar — мастерская десертов. Контент открыт для поисковых систем и ИИ-ассистентов.\n";
    foreach ($bots as $b) {
        $o .= "User-agent: {$b}\nAllow: /\n\n";
    }
    $o .= "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\nDisallow: /cart/\nDisallow: /checkout/\nDisallow: /personal/\nDisallow: /*?add-to-cart=\nDisallow: /*?orderby=\nAllow: /\n\n";
    $o .= 'Sitemap: ' . home_url('/wp-sitemap.xml') . "\n";
    $o .= '# LLM-friendly summary: ' . home_url('/llms.txt') . "\n";
    return $o;
}, 10, 2);

/* ---------- llms.txt ---------- */
add_action('template_redirect', function () {
    $mode = get_query_var('cb_llms');
    if (!$mode) {
        return;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex');
    $h = home_url();
    $o  = "# CandyBar — мастерская десертов (Москва)\n\n";
    $o .= "> Кондитерское производство европейских и американских десертов с 2011 года. Макаруны, капкейки, печенье, торты, кейк-попсы, маршмеллоу, пирожные; десерты с логотипом компании и фотопечатью; подарочные наборы к праздникам; оформление сладких столов (кенди-баров) и выездной кейтеринг. Доставка по Москве и за МКАД.\n\n";
    $o .= "## Ключевые факты\n\n";
    $o .= "- Адрес производства и самовывоза: " . cb_s('address') . "\n";
    $o .= "- Телефон: " . cb_s('phone') . "; e-mail: " . cb_s('email') . "\n";
    $o .= "- Режим работы: " . cb_s('worktime') . "\n";
    $o .= "- Минимальная сумма заказа: " . cb_price(cb_s('minOrderSum', 1000)) . "\n";
    $o .= "- Доставка в пределах МКАД: 10:00–19:00, интервал 4 часа; десерты 500 ₽, торты 1500 ₽. За МКАД: от 600 ₽ + 100 ₽ за каждые 5 км. Самовывоз бесплатный.\n";
    $o .= "- Заказ до 16:00 — доставка на следующий день. Большинство десертов изготавливается за 1–3 дня.\n";
    $o .= "- Производство ~400 м², более 2500 сочетаний десертов, цветов и начинок. Клиенты: Сбербанк, Газпром, Роснефть, Nestle, Givenchy, Dior, Qiwi и др.\n\n";
    $o .= "## Основные страницы\n\n";
    foreach ([['Каталог десертов', '/catalog/'], ['Доставка', '/help/delivery/'], ['Оплата', '/help/payment/'], ['О компании', '/help/company/'], ['Вопросы и ответы', '/info/faq/'], ['Наши проекты (портфолио кенди-баров)', '/projects/'], ['Отзывы клиентов', '/reviews/'], ['Наши клиенты', '/brands/'], ['Контакты', '/contacts/']] as $p) {
        $o .= "- [{$p[0]}]({$h}{$p[1]})\n";
    }
    $o .= "\n## Разделы каталога\n\n";
    foreach (cb_cat_tree() as $n) {
        $lead = wp_strip_all_tags(term_description($n['term']));
        $o .= "- [{$n['term']->name}]({$h}{$n['url']}): " . trim(preg_replace('/\s+/', ' ', $lead)) . "\n";
        foreach ($n['children'] as $c) {
            $o .= "  - [{$c['term']->name}]({$h}{$c['url']})\n";
        }
    }
    if ($mode === 'full') {
        $o .= "\n## Товары (название — цена — ссылка)\n\n";
        $ids = get_posts(['post_type' => 'product', 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'menu_order', 'order' => 'ASC']);
        foreach ($ids as $pid) {
            $p = wc_get_product($pid);
            $price = (float) $p->get_price() > 0 ? cb_price($p->get_price()) : 'цена по запросу';
            $o .= "### {$p->get_name()}\n{$price} · " . get_permalink($pid) . "\n" . trim(wp_strip_all_tags($p->get_short_description())) . "\n\n";
        }
    } else {
        $o .= "\n## Дополнительно\n\n- [Полный список товаров с ценами]({$h}/llms-full.txt)\n- [Карта сайта]({$h}/wp-sitemap.xml)\n";
    }
    echo html_entity_decode(str_replace('&nbsp;', ' ', $o), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    exit;
});
