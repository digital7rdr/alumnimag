<?php
/**
 * Category Archive Template - Alumni Magazine Extra Child
 * Professional magazine-style category listing
 */

get_header();

$category = get_queried_object();
$category_name = html_entity_decode($category->name, ENT_QUOTES, 'UTF-8'); // "&" is stored as "&amp;"
$category_description = $category->description;
$post_count = $category->count;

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
/* Category Header */
.alumni-category-header {
    background: linear-gradient(135deg, <?php echo $accent_color; ?> 0%, <?php echo $accent_color; ?>dd 100%);
    padding: 60px 20px;
    text-align: center;
    color: #fff;
    margin-bottom: 40px;
}

.alumni-category-header h1 {
    font-size: 2.5rem;
    font-weight: 700;
    margin: 0 0 15px 0;
    text-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.alumni-category-header .article-count {
    font-size: 1.1rem;
    opacity: 0.9;
    background: rgba(255,255,255,0.2);
    padding: 8px 20px;
    border-radius: 25px;
    display: inline-block;
}

.alumni-category-header .category-description {
    max-width: 600px;
    margin: 20px auto 0;
    font-size: 1.1rem;
    opacity: 0.9;
}

/* Articles Grid */
.alumni-articles-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 20px 60px;
}

.alumni-articles-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 30px;
}

@media (max-width: 992px) {
    .alumni-articles-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 600px) {
    .alumni-articles-grid {
        grid-template-columns: 1fr;
    }
    
    .alumni-category-header h1 {
        font-size: 1.8rem;
    }
}

/* Article Card */
.alumni-article-card {
    background: #fff;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.alumni-article-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.12);
}

.alumni-article-card .card-image {
    position: relative;
    height: 200px;
    overflow: hidden;
}

.alumni-article-card .card-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.3s ease;
}

.alumni-article-card:hover .card-image img {
    transform: scale(1.05);
}

.alumni-article-card .card-image .no-image {
    width: 100%;
    height: 100%;
    background: linear-gradient(135deg, #f0f0f0, #e0e0e0);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #999;
    font-size: 3rem;
}

.alumni-article-card .card-content {
    padding: 20px;
}

.alumni-article-card .card-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
    font-size: 0.85rem;
}

.alumni-article-card .card-date {
    color: #666;
}

.alumni-article-card .card-edition {
    background: #fef3c7;
    color: #92400e;
    padding: 4px 12px;
    border-radius: 15px;
    font-weight: 500;
    font-size: 0.8rem;
}

.alumni-article-card .card-title {
    font-size: 1.2rem;
    font-weight: 600;
    color: #1a1a1a;
    margin: 0 0 15px 0;
    line-height: 1.4;
}

.alumni-article-card .card-title a {
    color: inherit;
    text-decoration: none;
    transition: color 0.3s;
}

.alumni-article-card .card-title a:hover {
    color: <?php echo $accent_color; ?>;
}

.alumni-article-card .card-excerpt {
    font-size: 0.95rem;
    color: #666;
    line-height: 1.6;
    margin-bottom: 15px;
}

.alumni-article-card .card-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding-top: 15px;
    border-top: 1px solid #f0f0f0;
}

.alumni-article-card .card-author {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.85rem;
    color: #666;
}

.alumni-article-card .card-author img {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    object-fit: cover;
}

.alumni-article-card .read-more {
    color: <?php echo $accent_color; ?>;
    font-weight: 600;
    text-decoration: none;
    font-size: 0.9rem;
    transition: opacity 0.3s;
}

.alumni-article-card .read-more:hover {
    opacity: 0.8;
}

/* Pagination */
.alumni-pagination {
    display: flex;
    justify-content: center;
    gap: 10px;
    margin-top: 40px;
}

.alumni-pagination a,
.alumni-pagination span {
    padding: 10px 18px;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 500;
}

.alumni-pagination a {
    background: #f5f5f5;
    color: #333;
    transition: all 0.3s;
}

.alumni-pagination a:hover {
    background: <?php echo $accent_color; ?>;
    color: #fff;
}

.alumni-pagination .current {
    background: <?php echo $accent_color; ?>;
    color: #fff;
}

/* No posts */
.alumni-no-posts {
    text-align: center;
    padding: 60px 20px;
    color: #666;
}
</style>

<div class="alumni-category-header">
    <h1><?php echo esc_html($category_name); ?></h1>
    <span class="article-count"><?php echo $post_count; ?> Article<?php echo $post_count !== 1 ? 's' : ''; ?></span>
    <?php if ($category_description) : ?>
        <p class="category-description"><?php echo esc_html($category_description); ?></p>
    <?php endif; ?>
</div>

<div class="alumni-articles-container">
    <?php if (have_posts()) : ?>
        <div class="alumni-articles-grid">
            <?php while (have_posts()) : the_post(); 
                $tags = get_the_tags();
                $edition = $tags ? html_entity_decode($tags[0]->name, ENT_QUOTES, 'UTF-8') : '';
            ?>
                <article class="alumni-article-card">
                    <div class="card-image">
                        <?php if (has_post_thumbnail()) : ?>
                            <a href="<?php the_permalink(); ?>">
                                <?php the_post_thumbnail('medium_large'); ?>
                            </a>
                        <?php else : ?>
                            <div class="no-image">📄</div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="card-content">
                        <div class="card-meta">
                            <span class="card-date"><?php echo get_the_date('M j, Y'); ?></span>
                            <?php if ($edition) : ?>
                                <span class="card-edition">📅 <?php echo esc_html($edition); ?></span>
                            <?php endif; ?>
                        </div>
                        
                        <h2 class="card-title">
                            <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                        </h2>
                        <?php $card_sub = function_exists('tml_field') ? tml_field('subtitle') : ''; if ($card_sub !== '') : ?>
                        <p class="card-subtitle" style="font-style:italic;color:#64748b;margin:-4px 0 8px;font-size:.95rem;"><?php echo esc_html($card_sub); ?></p>
                        <?php endif; ?>
                        
                        <p class="card-excerpt">
                            <?php echo wp_trim_words(get_the_excerpt(), 20, '...'); ?>
                        </p>
                        
                        <div class="card-footer">
                            <span class="card-author">
                                <?php if (!function_exists('tml_field') || tml_field('author') === '') echo get_avatar(get_the_author_meta('ID'), 28); ?>
                                <?php the_author(); ?>
                            </span>
                            <a href="<?php the_permalink(); ?>" class="read-more">Read Article →</a>
                        </div>
                    </div>
                </article>
            <?php endwhile; ?>
        </div>
        
        <div class="alumni-pagination">
            <?php
            echo paginate_links(array(
                'prev_text' => '← Previous',
                'next_text' => 'Next →',
            ));
            ?>
        </div>
    <?php else : ?>
        <div class="alumni-no-posts">
            <p>No articles found in this section yet.</p>
        </div>
    <?php endif; ?>
</div>

<?php get_footer(); ?>
