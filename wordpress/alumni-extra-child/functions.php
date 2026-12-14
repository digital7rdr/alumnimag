<?php
/**
 * Alumni Magazine Extra Child Theme Functions
 * Version 2.0.0
 */

// Prevent direct access
if (!defined('ABSPATH')) exit;

/**
 * Enqueue parent and child theme styles
 */
function alumni_extra_child_enqueue_styles() {
    // Parent theme style
    wp_enqueue_style('extra-style', get_template_directory_uri() . '/style.css');
    
    // Child theme style
    wp_enqueue_style('alumni-extra-child-style',
        get_stylesheet_directory_uri() . '/style.css',
        array('extra-style'),
        '2.0.0'
    );
    
    // Google Fonts - Inter
    wp_enqueue_style('alumni-google-fonts', 
        'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Source+Serif+4:ital,opsz,wght@0,8..60,400;0,8..60,600;0,8..60,700;1,8..60,400&display=swap',
        array(),
        null
    );
}
add_action('wp_enqueue_scripts', 'alumni_extra_child_enqueue_styles');

/**
 * Theme setup
 */
function alumni_extra_child_setup() {
    add_theme_support('post-thumbnails');
    add_theme_support('title-tag');
    add_theme_support('html5', array('search-form', 'comment-form', 'comment-list', 'gallery', 'caption'));
    
    // Custom image sizes for article cards
    add_image_size('alumni-card', 400, 250, true);
    add_image_size('alumni-hero', 1200, 600, true);
}
add_action('after_setup_theme', 'alumni_extra_child_setup');

/**
 * Calculate reading time
 */
function alumni_get_reading_time($post_id = null) {
    if (!$post_id) {
        $post_id = get_the_ID();
    }
    
    $content = get_post_field('post_content', $post_id);
    $word_count = str_word_count(strip_tags($content));
    $reading_time = ceil($word_count / 200);
    
    return $reading_time;
}

/**
 * Get section color by category
 */
function alumni_get_section_color($category_name) {
    $colors = array(
        '01 Currently In Karunya' => '#10b981',
        '02 Vox Populi' => '#8b5cf6',
        '03 Business, Entrepreneurship, & Innovation' => '#3b82f6',
        '04 Finance' => '#14b8a6',
        '05 Fitness & Health' => '#ef4444',
        '06 Food' => '#f97316',
        '07 Like Unlike' => '#ec4899',
        '08 A Celebration Of Life' => '#a855f7',
        '09 Light & Colour' => '#06b6d4',
        '10 LOL' => '#eab308',
        '11 Alumni Advertisements' => '#6366f1',
    );
    
    $category_name = html_entity_decode((string) $category_name, ENT_QUOTES, 'UTF-8');
    return isset($colors[$category_name]) ? $colors[$category_name] : '#3b82f6';
}

/**
 * Disable Gutenberg for imported posts
 */
function alumni_disable_gutenberg_for_posts($use_block_editor, $post) {
    if ($post && (get_post_meta($post->ID, '_amai_imported', true) || get_post_meta($post->ID, '_tml_article_id', true))) {
        return false;
    }
    return $use_block_editor;
}
add_filter('use_block_editor_for_post', 'alumni_disable_gutenberg_for_posts', 10, 2);
