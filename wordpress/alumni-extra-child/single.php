<?php
/**
 * Single Post Template - Alumni Magazine Extra Child
 * Professional magazine-style article layout.
 * Subtitle, the real author (name, role, batch), edition and reading time come from the TML dashboard
 * through the TML bridge plugin (wp-content/mu-plugins/tml-bridge.php); without it the template still works.
 */

get_header();

if (have_posts()) : while (have_posts()) : the_post();
    
    $categories = get_the_category();
    $category_name = !empty($categories) ? html_entity_decode($categories[0]->name, ENT_QUOTES, 'UTF-8') : ''; // "&" is stored as "&amp;"
    $category_link = !empty($categories) ? get_category_link($categories[0]->term_id) : '';
    
    $tags = get_the_tags();
    $edition = $tags ? html_entity_decode($tags[0]->name, ENT_QUOTES, 'UTF-8') : '';

    // Fields sent by the dashboard.
    $tml = function ($k) { return function_exists('tml_field') ? tml_field($k) : ''; };
    if ($tml('edition') !== '') $edition = $tml('edition');
    $subtitle     = $tml('subtitle');
    $author_role  = $tml('author_role');
    $author_batch = $tml('author_batch');
    $reading_time = $tml('reading_time') !== '' ? (int) $tml('reading_time') : max(1, (int) ceil(str_word_count(wp_strip_all_tags(get_the_content())) / 200));
    $GLOBALS['tml_header_done'][get_the_ID()] = true; // subtitle and byline are printed here, not added by the plugin
    
    // Section colors
    $section_colors = array(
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
    
    $accent_color = isset($section_colors[$category_name]) ? $section_colors[$category_name] : '#3b82f6';
?>

<style>
/* Dashboard fields */
.alumni-article-hero .article-subtitle { font-size: 1.25rem; font-style: italic; color: #475569; margin: -6px 0 18px; line-height: 1.5; }
.alumni-article-hero .author-role { display: block; font-size: .85rem; color: #64748b; }
.alumni-article-hero .author-initials { width: 45px; height: 45px; border-radius: 50%; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: 1.1rem; }
.alumni-article-content figure.wp-block-image { margin: 2em 0; text-align: center; }
.alumni-article-content figure.wp-block-image img { max-width: 100%; height: auto; border-radius: 8px; }
.alumni-article-content figcaption { font-size: .9rem; color: #64748b; margin-top: 6px; }
.alumni-article-content .has-text-align-center { text-align: center; }
.alumni-article-content .has-text-align-right { text-align: right; }
.alumni-article-content .has-text-align-justify { text-align: justify; }

/* Article Layout */
#page-container, #main-content, body.single-post {
    background: #f8fafc !important;
}

.alumni-article-wrapper {
    margin-left: 60px;
    margin-right: 20px;
}

.alumni-article {
    max-width: 800px;
    margin: 0 auto;
    padding: 40px 0;
}

/* Hero Section */
.alumni-article-hero {
    background: #fff;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08);
    margin-bottom: 30px;
}

.alumni-article-hero .hero-image {
    width: 100%;
    height: 400px;
    overflow: hidden;
}

.alumni-article-hero .hero-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.alumni-article-hero .hero-content {
    padding: 30px 40px;
}

.alumni-article-hero .article-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
}

.alumni-article-hero .category-badge {
    background: <?php echo $accent_color; ?>;
    color: #fff;
    padding: 6px 16px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 600;
    text-decoration: none;
    transition: opacity 0.3s;
}

.alumni-article-hero .category-badge:hover {
    opacity: 0.9;
    color: #fff;
}

.alumni-article-hero .edition-badge {
    background: #fef3c7;
    color: #92400e;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 0.85rem;
    font-weight: 500;
}

.alumni-article-hero .meta-date {
    color: #666;
    font-size: 0.9rem;
}

.alumni-article-hero .article-title {
    font-size: 2.2rem;
    font-weight: 700;
    color: #1a1a1a;
    line-height: 1.3;
    margin: 0 0 20px 0;
}

.alumni-article-hero .author-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.alumni-article-hero .author-avatar {
    width: 45px;
    height: 45px;
    border-radius: 50%;
    object-fit: cover;
}

.alumni-article-hero .author-details {
    display: flex;
    flex-direction: column;
}

.alumni-article-hero .author-name {
    font-weight: 600;
    color: #1a1a1a;
}

.alumni-article-hero .read-time {
    font-size: 0.85rem;
    color: #666;
}

/* Article Content */
.alumni-article-content {
    background: #fff;
    border-radius: 16px;
    padding: 40px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08);
    margin-bottom: 30px;
}

.alumni-article-content p {
    font-size: 1.1rem;
    line-height: 1.9;
    color: #374151;
    margin-bottom: 1.5em;
}

.alumni-article-content h2 {
    font-size: 1.6rem;
    font-weight: 700;
    color: #1a1a1a;
    margin: 2em 0 1em;
}

.alumni-article-content h3 {
    font-size: 1.3rem;
    font-weight: 600;
    color: #1a1a1a;
    margin: 1.5em 0 0.8em;
}

.alumni-article-content img {
    max-width: 100%;
    height: auto;
    border-radius: 12px;
    margin: 30px 0;
}

.alumni-article-content figure {
    margin: 30px 0;
    text-align: center;
}

.alumni-article-content blockquote {
    border-left: 4px solid <?php echo $accent_color; ?>;
    padding: 20px 25px;
    margin: 30px 0;
    background: #f8fafc;
    border-radius: 0 8px 8px 0;
    font-style: italic;
    color: #4b5563;
}

.alumni-article-content ul,
.alumni-article-content ol {
    margin: 1.5em 0;
    padding-left: 1.5em;
}

.alumni-article-content li {
    margin-bottom: 0.5em;
    line-height: 1.7;
}

/* Share Section */
.alumni-share-section {
    background: #fff;
    border-radius: 16px;
    padding: 30px 40px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08);
    margin-bottom: 30px;
    text-align: center;
}

.alumni-share-section h3 {
    font-size: 1.1rem;
    font-weight: 600;
    color: #1a1a1a;
    margin: 0 0 20px 0;
}

.alumni-share-buttons {
    display: flex;
    justify-content: center;
    gap: 12px;
}

.alumni-share-buttons a {
    width: 45px;
    height: 45px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    text-decoration: none;
    font-weight: 600;
    font-size: 1.1rem;
    transition: transform 0.3s, opacity 0.3s;
}

.alumni-share-buttons a:hover {
    transform: scale(1.1);
    opacity: 0.9;
}

.alumni-share-buttons .share-facebook { background: #1877f2; }
.alumni-share-buttons .share-twitter { background: #000; }
.alumni-share-buttons .share-linkedin { background: #0a66c2; }
.alumni-share-buttons .share-whatsapp { background: #25d366; }

/* Navigation */
.alumni-post-nav {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 30px;
}

.alumni-post-nav a {
    background: #fff;
    border-radius: 12px;
    padding: 20px;
    text-decoration: none;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    transition: transform 0.3s, box-shadow 0.3s;
}

.alumni-post-nav a:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 20px rgba(0,0,0,0.12);
}

.alumni-post-nav .nav-label {
    font-size: 0.85rem;
    color: #666;
    margin-bottom: 5px;
}

.alumni-post-nav .nav-title {
    font-weight: 600;
    color: #1a1a1a;
    font-size: 1rem;
}

.alumni-post-nav .nav-prev { text-align: left; }
.alumni-post-nav .nav-next { text-align: right; }

/* Related Articles */
.alumni-related {
    background: #fff;
    border-radius: 16px;
    padding: 30px 40px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08);
}

.alumni-related h3 {
    font-size: 1.3rem;
    font-weight: 700;
    color: #1a1a1a;
    margin: 0 0 25px 0;
    padding-bottom: 15px;
    border-bottom: 2px solid #f0f0f0;
}

.alumni-related-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.alumni-related-item {
    display: flex;
    gap: 15px;
}

.alumni-related-item img {
    width: 80px;
    height: 60px;
    object-fit: cover;
    border-radius: 8px;
}

.alumni-related-item .related-title {
    font-weight: 600;
    color: #1a1a1a;
    font-size: 0.95rem;
    text-decoration: none;
    line-height: 1.4;
    transition: color 0.3s;
}

.alumni-related-item .related-title:hover {
    color: <?php echo $accent_color; ?>;
}

.alumni-related-item .related-date {
    font-size: 0.8rem;
    color: #666;
    margin-top: 5px;
}

/* Responsive */
@media (max-width: 768px) {
    .alumni-article-wrapper {
        margin-left: 50px;
        margin-right: 10px;
    }
    
    .alumni-article-hero .hero-image {
        height: 250px;
    }
    
    .alumni-article-hero .hero-content {
        padding: 20px;
    }
    
    .alumni-article-hero .article-title {
        font-size: 1.6rem;
    }
    
    .alumni-article-content {
        padding: 25px;
    }
    
    .alumni-post-nav {
        grid-template-columns: 1fr;
    }
    
    .alumni-related-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div id="main-content">
<div class="alumni-article-wrapper">
<article class="alumni-article">
    
    <!-- Hero Section -->
    <div class="alumni-article-hero">
        <?php if (has_post_thumbnail()) : ?>
        <div class="hero-image">
            <?php the_post_thumbnail('full'); ?>
        </div>
        <?php endif; ?>
        
        <div class="hero-content">
            <div class="article-meta">
                <?php if ($category_name) : ?>
                <a href="<?php echo esc_url($category_link); ?>" class="category-badge">
                    <?php echo esc_html($category_name); ?>
                </a>
                <?php endif; ?>
                
                <?php if ($edition) : ?>
                <span class="edition-badge">📅 <?php echo esc_html($edition); ?></span>
                <?php endif; ?>
                
                <span class="meta-date"><?php echo get_the_date('F j, Y'); ?></span>
            </div>
            
            <h1 class="article-title"><?php the_title(); ?></h1>
            <?php if ($subtitle !== '') : ?>
            <p class="article-subtitle"><?php echo esc_html($subtitle); ?></p>
            <?php endif; ?>
            
            <div class="author-info">
                <?php if ($tml('author') !== '') : ?>
                <span class="author-avatar author-initials" style="background: <?php echo esc_attr($accent_color); ?>;"><?php echo esc_html(mb_strtoupper(mb_substr(preg_replace('/^(dr|mr|mrs|ms|prof|rev|fr)\.?\s+/i', '', $tml('author')), 0, 1))); ?></span>
                <?php else : ?>
                <?php echo get_avatar(get_the_author_meta('ID'), 45, '', '', array('class' => 'author-avatar')); ?>
                <?php endif; ?>
                <div class="author-details">
                    <span class="author-name"><?php the_author(); ?></span>
                    <?php if ($author_role !== '' || $author_batch !== '') : ?>
                    <span class="author-role"><?php echo esc_html(trim($author_role . ($author_role !== '' && $author_batch !== '' ? ' · ' : '') . ($author_batch !== '' ? 'Batch ' . $author_batch : ''))); ?></span>
                    <?php endif; ?>
                    <span class="read-time"><?php echo (int) $reading_time; ?> min read</span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Article Content -->
    <div class="alumni-article-content">
        <?php the_content(); ?>
    </div>
    
    <!-- Share Section -->
    <div class="alumni-share-section">
        <h3>Share this article</h3>
        <div class="alumni-share-buttons">
            <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo urlencode(get_permalink()); ?>" target="_blank" class="share-facebook" title="Share on Facebook">f</a>
            <a href="https://twitter.com/intent/tweet?url=<?php echo urlencode(get_permalink()); ?>&text=<?php echo urlencode(get_the_title()); ?>" target="_blank" class="share-twitter" title="Share on X">𝕏</a>
            <a href="https://www.linkedin.com/shareArticle?mini=true&url=<?php echo urlencode(get_permalink()); ?>" target="_blank" class="share-linkedin" title="Share on LinkedIn">in</a>
            <a href="https://wa.me/?text=<?php echo urlencode(get_the_title() . ' ' . get_permalink()); ?>" target="_blank" class="share-whatsapp" title="Share on WhatsApp">W</a>
        </div>
    </div>
    
    <!-- Post Navigation -->
    <?php
    $prev_post = get_previous_post();
    $next_post = get_next_post();
    if ($prev_post || $next_post) :
    ?>
    <div class="alumni-post-nav">
        <?php if ($prev_post) : ?>
        <a href="<?php echo get_permalink($prev_post); ?>" class="nav-prev">
            <div class="nav-label">← Previous Article</div>
            <div class="nav-title"><?php echo esc_html($prev_post->post_title); ?></div>
        </a>
        <?php else : ?>
        <div></div>
        <?php endif; ?>
        
        <?php if ($next_post) : ?>
        <a href="<?php echo get_permalink($next_post); ?>" class="nav-next">
            <div class="nav-label">Next Article →</div>
            <div class="nav-title"><?php echo esc_html($next_post->post_title); ?></div>
        </a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    
    <!-- Related Articles -->
    <?php
    $related_posts = get_posts(array(
        'category__in' => wp_get_post_categories(get_the_ID()),
        'post__not_in' => array(get_the_ID()),
        'posts_per_page' => 4,
        'orderby' => 'rand',
    ));
    
    if ($related_posts) :
    ?>
    <div class="alumni-related">
        <h3>Related Articles</h3>
        <div class="alumni-related-grid">
            <?php foreach ($related_posts as $post) : setup_postdata($post); ?>
            <div class="alumni-related-item">
                <?php if (has_post_thumbnail()) : ?>
                    <?php the_post_thumbnail('thumbnail'); ?>
                <?php endif; ?>
                <div>
                    <a href="<?php the_permalink(); ?>" class="related-title"><?php the_title(); ?></a>
                    <div class="related-date"><?php echo get_the_date('M j, Y'); ?></div>
                </div>
            </div>
            <?php endforeach; wp_reset_postdata(); ?>
        </div>
    </div>
    <?php endif; ?>
    
</article>
</div>
</div>

<?php
endwhile; endif;
get_footer();
?>
