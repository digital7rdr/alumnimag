<?php
/**
 * Plugin Name: TML Dashboard Bridge
 * Description: Receives drafts from drive.readthemissinglink.net and fills the theme templates: real author byline, subtitle,
 *              edition, section, reading time, and per-section single templates.
 * Version: 2.4.1
 * Author: Digital7
 *
 * Install: copy this file to wp-content/mu-plugins/tml-bridge.php (create the mu-plugins folder if needed),
 * or upload tml-bridge.zip under Plugins > Add New > Upload Plugin and activate it. Installing both is harmless.
 *
 * Template tags for the theme (all safe to call when the plugin is missing if wrapped in function_exists):
 *   tml_field('subtitle' | 'author' | 'author_role' | 'author_batch' | 'edition' | 'section' | 'section_num' | 'reading_time')
 *   tml_subtitle()   prints <p class="tml-subtitle">…</p> when there is one
 *   tml_byline()     prints <div class="tml-byline">By Name · Role · Batch 1990–94</div>
 *   tml_section_color()  the section's accent colour
 * A theme that prints these itself should call them; otherwise the plugin adds subtitle and byline above the article text.
 *
 * Per-section templates: a post in category "09 Light & Colour" looks for, in order,
 *   single-section-09.php, single-light-colour.php (category slug), then the theme's usual single.php.
 */

if (!defined('ABSPATH')) exit;
if (defined('TML_BRIDGE_LOADED')) return; // installed both as must-use and normal plugin
define('TML_BRIDGE_LOADED', '2.4.1');

const TML_FIELDS = array('subtitle', 'author', 'author_role', 'author_batch', 'edition', 'section', 'section_num', 'reading_time', 'article_id', 'layout');

// Lets the dashboard check that this plugin is active and which Divi it talks to: GET /wp-json/tml/v1/info
add_action('rest_api_init', function () {
    register_rest_route('tml/v1', '/info', array(
        'methods'             => 'GET',
        'permission_callback' => function () { return current_user_can('edit_posts'); },
        'callback'            => function () {
            $theme = wp_get_theme();
            return array(
                'bridge' => TML_BRIDGE_LOADED,
                'divi'   => defined('ET_BUILDER_VERSION') ? ET_BUILDER_VERSION : null,
                'theme'  => $theme->get('Name') . ' ' . $theme->get('Version'),
                'file'   => str_replace(ABSPATH, '', __FILE__),
            );
        },
    ));
});

add_action('init', function () {
    $keys = array('_et_pb_use_builder', '_et_pb_page_layout', '_et_pb_built_for_post_type', '_et_pb_old_content');
    foreach (TML_FIELDS as $f) $keys[] = '_tml_' . $f;
    foreach ($keys as $key) {
        register_post_meta('post', $key, array(
            'type'          => 'string',
            'single'        => true,
            'show_in_rest'  => true,
            'auth_callback' => function () { return current_user_can('edit_posts'); },
        ));
    }
});

function tml_field($name, $post = null) {
    $post = get_post($post);
    if (!$post) return '';
    return trim((string) get_post_meta($post->ID, '_tml_' . $name, true));
}

function tml_section_color($post = null) {
    $colors = array(
        '01' => '#059669', '02' => '#7c3aed', '03' => '#2563eb', '04' => '#0d9488', '05' => '#dc2626', '06' => '#ea580c',
        '07' => '#db2777', '08' => '#9333ea', '09' => '#0891b2', '10' => '#ca8a04', '11' => '#4f46e5',
    );
    $num = tml_field('section_num', $post);
    if ($num === '') {
        $cats = get_the_category(get_post($post) ? get_post($post)->ID : 0);
        if ($cats && preg_match('/^(\d{2})\b/', $cats[0]->name, $m)) $num = $m[1];
    }
    return isset($colors[$num]) ? $colors[$num] : '#2563eb';
}

function tml_subtitle($post = null) {
    $GLOBALS['tml_header_done'][get_the_ID()] = true;
    $s = tml_field('subtitle', $post);
    if ($s !== '') echo '<p class="tml-subtitle">' . esc_html($s) . '</p>';
}

function tml_byline($post = null) {
    $GLOBALS['tml_header_done'][get_the_ID()] = true;
    $name = tml_field('author', $post);
    if ($name === '') return;
    $bits = array('By <strong>' . esc_html($name) . '</strong>');
    if (($r = tml_field('author_role', $post)) !== '') $bits[] = esc_html($r);
    if (($b = tml_field('author_batch', $post)) !== '') $bits[] = 'Batch ' . esc_html($b);
    echo '<div class="tml-byline">' . implode(' · ', $bits) . '</div>';
}

// The article's real author (not the WordPress account that created the draft) wherever the theme prints the author.
add_filter('the_author', function ($name) {
    if (is_admin() || !in_the_loop()) return $name;
    $a = tml_field('author');
    return $a !== '' ? $a : $name;
});
add_filter('author_link', function ($link, $author_id) {
    return (!is_admin() && in_the_loop() && tml_field('author') !== '') ? get_permalink() : $link;
}, 10, 2);

// Optional: themes that do not call tml_subtitle()/tml_byline() can show them above the text with
//   add_filter('tml_inject_header', '__return_true');
// Off by default so Divi posts look like the earlier issues (nothing between the featured image and the text).
add_filter('the_content', function ($content) {
    if (!apply_filters('tml_inject_header', false)) return $content;
    if (!is_singular('post') || !in_the_loop() || !is_main_query()) return $content;
    if (!empty($GLOBALS['tml_header_done'][get_the_ID()])) return $content;
    ob_start();
    tml_subtitle();
    $min = tml_field('reading_time');
    if (tml_field('author') !== '' || $min !== '') {
        echo '<div class="tml-meta">';
        tml_byline();
        if ($min !== '') echo '<span class="tml-reading">' . esc_html($min) . ' min read</span>';
        echo '</div>';
    }
    return ob_get_clean() . $content;
}, 5);

// Body classes for styling: tml-layout-photo / -interview / -verse / -article and tml-section-09.
add_filter('body_class', function ($classes) {
    if (!is_singular('post')) return $classes;
    if (($l = tml_field('layout')) !== '') $classes[] = 'tml-layout-' . sanitize_html_class($l);
    if (($n = tml_field('section_num')) !== '') $classes[] = 'tml-section-' . sanitize_html_class($n);
    return $classes;
});

// Per-section single templates.
add_filter('single_template_hierarchy', function ($templates) {
    $post = get_queried_object();
    if (!$post || $post->post_type !== 'post') return $templates;
    $extra = array();
    $num = tml_field('section_num', $post);
    $cats = get_the_category($post->ID);
    if ($num === '' && $cats && preg_match('/^(\d{2})\b/', $cats[0]->name, $m)) $num = $m[1];
    if ($num !== '') $extra[] = "single-section-$num.php";
    if ($cats) $extra[] = 'single-' . $cats[0]->slug . '.php';
    return array_merge($extra, $templates);
});

// Table-of-contents pages made by the dashboard (content wrapped in <div class="tml-toc">).
add_action('wp_head', function () {
    if (!is_page()) return;
    $post = get_queried_object();
    if (!$post || strpos((string) $post->post_content, 'class="tml-toc"') === false) return;
    $colors = array('#059669', '#7c3aed', '#2563eb', '#0d9488', '#dc2626', '#ea580c', '#db2777', '#9333ea', '#0891b2', '#ca8a04', '#4f46e5');
    // Same look as the earlier TOC pages (the theme's serif text, blue links, indented entries), tidied up:
    // aligned numbers, quieter "by" lines, a thin coloured rule per section, hover underline.
    $css = '.tml-toc{max-width:860px;font-size:18px;line-height:1.7;color:#111}'
        . '.tml-toc p{margin:0;padding:0}'
        . '.tml-toc a{color:#3366ff;text-decoration:none}.tml-toc a:hover{text-decoration:underline;text-underline-offset:3px}'
        . '.tml-toc-foreword{padding:6px 0 18px !important;margin-bottom:6px !important;border-bottom:1px solid #eceef2}'
        . '.tml-toc-foreword .tml-toc-title a{font-weight:600}'
        . '.tml-toc-section{padding:16px 0 10px;border-bottom:1px solid #eceef2}'
        . '.tml-toc-section:last-child{border-bottom:0}'
        . '.tml-toc-heading{font-size:1.12em;font-weight:600;margin-bottom:6px !important;padding-left:12px !important;border-left:3px solid var(--c,#3366ff)}'
        . '.tml-toc-heading .tml-toc-num{color:#111;margin-right:2px}'
        . '.tml-toc-item{position:relative;padding:7px 0 7px 88px !important}'
        . '.tml-toc-no{position:absolute;left:40px;top:7px;color:#555;font-variant-numeric:tabular-nums}'
        . '.tml-toc-by{color:#444}.tml-toc-batch{white-space:nowrap}'
        . '@media(max-width:600px){.tml-toc{font-size:16.5px}.tml-toc-item{padding-left:44px !important}.tml-toc-no{left:4px}}';
    foreach ($colors as $i => $c) $css .= sprintf('.tml-toc-section[data-section="%02d"]{--c:%s}', $i + 1, $c);
    echo '<style>' . $css . "</style>\n";
});

add_action('wp_head', function () {
    if (!is_singular('post')) return;
    $c = esc_attr(tml_section_color());
    echo "<style>.tml-subtitle{font-size:1.25rem;font-style:italic;color:#555;margin:0 0 12px;line-height:1.5}"
        . ".tml-meta,.tml-byline{display:flex;flex-wrap:wrap;gap:6px 14px;align-items:center;font-size:.95rem;color:#666;margin:0 0 24px}"
        . ".tml-byline strong{color:$c}.tml-reading{color:#888}"
        . ".post-content figure.wp-block-image{margin:28px 0;text-align:center}.post-content figure.wp-block-image img{max-width:100%;height:auto;border-radius:6px}"
        . ".post-content figcaption{font-size:.9rem;color:#777;margin-top:6px}.has-text-align-center{text-align:center}.has-text-align-right{text-align:right}.has-text-align-justify{text-align:justify}"
        . ".tml-gallery{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:28px 0}.tml-gallery.columns-2{grid-template-columns:repeat(2,1fr)}"
        . ".tml-gallery>figure{margin:0!important;width:auto!important}.tml-gallery>figure.tml-span{grid-column:1/-1}.tml-gallery>figure img{width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:6px}"
        . "p.tml-lead{font-size:1.15em}p.tml-q{font-weight:600}p.tml-q strong,p.tml-a strong{color:$c}p.tml-verse{font-style:italic;text-align:center;line-height:2}"
        . "@media(max-width:600px){.tml-gallery{grid-template-columns:repeat(2,1fr)}}</style>\n";
});
