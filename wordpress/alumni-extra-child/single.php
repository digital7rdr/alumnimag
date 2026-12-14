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
    $layout = $tml('layout') !== '' ? $tml('layout') : 'article'; // article | photo | interview | verse (set by the dashboard)
?>

<style>
/* ===== The Missing Link: article page ===== */
.tml-article {
    --accent: <?php echo esc_attr($accent_color); ?>;
    --ink: #14181f; --text: #2b3240; --muted: #6b7280; --line: #e6e8ec; --paper: #ffffff; --bg: #f6f5f2;
    --serif: 'Source Serif 4', Georgia, 'Times New Roman', serif;
    --sans: 'Inter', -apple-system, 'Segoe UI', Roboto, sans-serif;
    --text-w: 680px; --wide-w: 960px;
}
#page-container, #main-content, body.single-post { background: #f6f5f2 !important; }
.tml-article-wrap { padding: 40px 20px 60px 80px; }
.tml-article { max-width: var(--wide-w); margin: 0 auto; color: var(--text); font-family: var(--sans); }

/* Hero: the 1200 x 600 featured image, shown at exactly 2:1 */
.tml-hero { margin: 0 0 -70px; position: relative; z-index: 1; }
.tml-hero img { display: block; width: 100%; height: auto; aspect-ratio: 2 / 1; object-fit: cover; border-radius: 14px; box-shadow: 0 18px 40px -18px rgba(20,24,31,.45); }

/* Header card */
.tml-head { position: relative; z-index: 2; background: var(--paper); margin: 0 48px; border-radius: 14px; padding: 34px 44px 30px; box-shadow: 0 10px 30px -12px rgba(20,24,31,.18); border-top: 4px solid var(--accent); }
.tml-article.no-hero .tml-head { margin: 0; }
.tml-kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; margin-bottom: 16px; font-size: .78rem; letter-spacing: .08em; text-transform: uppercase; font-weight: 600; }
.tml-kicker a.tml-section { color: var(--accent); text-decoration: none; }
.tml-kicker a.tml-section:hover { text-decoration: underline; }
.tml-kicker .tml-dot { width: 4px; height: 4px; border-radius: 50%; background: var(--line); }
.tml-kicker .tml-edition, .tml-kicker .tml-date { color: var(--muted); }
.tml-title { font-family: var(--serif); font-weight: 700; font-size: clamp(1.9rem, 1.2rem + 2.4vw, 2.9rem); line-height: 1.15; letter-spacing: -.01em; color: var(--ink); margin: 0 0 12px; }
.tml-subtitle { font-family: var(--serif); font-style: italic; font-size: 1.25rem; line-height: 1.5; color: #4b5563; margin: 0 0 22px; }
.tml-byline { display: flex; align-items: center; gap: 14px; padding-top: 20px; border-top: 1px solid var(--line); }
.tml-avatar { width: 46px; height: 46px; border-radius: 50%; flex: none; background: var(--accent); color: #fff; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: 1.15rem; overflow: hidden; }
.tml-avatar img { width: 100%; height: 100%; object-fit: cover; }
.tml-byline .tml-who { display: flex; flex-direction: column; line-height: 1.35; }
.tml-byline .tml-name { font-weight: 600; color: var(--ink); }
.tml-byline .tml-role { font-size: .86rem; color: var(--muted); }
.tml-byline .tml-read { margin-left: auto; font-size: .82rem; color: var(--muted); white-space: nowrap; }

/* Body: a comfortable reading column; photos and galleries run wider */
.tml-body { background: var(--paper); border-radius: 14px; margin-top: 28px; padding: 56px 40px 48px; box-shadow: 0 4px 20px rgba(20,24,31,.05); }
.tml-body > * { max-width: var(--text-w); margin-left: auto; margin-right: auto; }
.tml-body p, .tml-body li { font-family: var(--serif); font-size: 1.16rem; line-height: 1.8; color: var(--text); }
.tml-body p { margin: 0 auto 1.35em; }
.tml-body a { color: var(--accent); text-decoration: underline; text-underline-offset: 3px; }
.tml-body p.tml-lead { font-size: 1.32rem; line-height: 1.7; color: var(--ink); }
.tml-body p.tml-lead::first-letter { float: left; font-family: var(--serif); font-weight: 700; font-size: 4.1em; line-height: .82; margin: .06em .1em 0 0; color: var(--accent); }
.tml-body h2 { font-family: var(--serif); font-weight: 700; font-size: 1.7rem; line-height: 1.3; color: var(--ink); margin: 2.1em auto .7em; }
.tml-body h2::before { content: ""; display: block; width: 44px; height: 3px; background: var(--accent); margin-bottom: 14px; border-radius: 2px; }
.tml-body h3 { font-family: var(--sans); font-weight: 700; font-size: 1.12rem; letter-spacing: .01em; color: var(--ink); margin: 1.8em auto .6em; }
.tml-body h4 { font-family: var(--sans); font-weight: 600; font-size: .95rem; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); margin: 1.6em auto .5em; }
.tml-body ul, .tml-body ol { padding-left: 1.4em; margin-bottom: 1.4em; }
.tml-body li { margin-bottom: .45em; }
.tml-body ul li::marker { color: var(--accent); }
.tml-body strong { color: var(--ink); }
.tml-body hr { border: 0; text-align: center; margin: 2.4em auto; max-width: var(--text-w); }
.tml-body hr::after { content: "\2022\2002\2022\2002\2022"; color: var(--accent); letter-spacing: .3em; }
.tml-body blockquote, .tml-body .wp-block-quote { margin: 2em auto; padding: 4px 0 4px 26px; border-left: 4px solid var(--accent); }
.tml-body blockquote p { font-family: var(--serif); font-style: italic; font-size: 1.4rem; line-height: 1.55; color: var(--ink); margin-bottom: .5em; }
.tml-body blockquote cite { font-family: var(--sans); font-style: normal; font-size: .85rem; color: var(--muted); }
.tml-body table { width: 100%; border-collapse: collapse; font-size: .98rem; margin: 1.5em auto; }
.tml-body th, .tml-body td { border-bottom: 1px solid var(--line); padding: 10px 8px; text-align: left; }
.tml-body th { font-weight: 600; color: var(--ink); background: #fafafa; }
.tml-body .has-text-align-center { text-align: center; }
.tml-body .has-text-align-right { text-align: right; }
.tml-body .has-text-align-justify { text-align: justify; }

/* Photos */
.tml-body figure { margin: 2.4em auto; }
.tml-body figure.wp-block-image, .tml-body figure.tml-gallery { max-width: var(--wide-w); margin-left: -40px; margin-right: -40px; }
.tml-body figure.wp-block-image img { display: block; width: 100%; height: auto; border-radius: 10px; }
.tml-body figcaption, .tml-body .wp-element-caption { font-family: var(--sans); font-size: .86rem; line-height: 1.5; color: var(--muted); margin: 10px auto 0; max-width: var(--text-w); text-align: left; padding-left: 12px; border-left: 2px solid var(--accent); }
.tml-body figure.tml-gallery { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
.tml-body figure.tml-gallery.columns-2 { grid-template-columns: repeat(2, 1fr); }
.tml-body figure.tml-gallery > figure { margin: 0 !important; max-width: none; width: auto !important; flex: none !important; }
.tml-body figure.tml-gallery > figure img { width: 100% !important; }
.tml-body figure.tml-gallery > figure.tml-span { grid-column: 1 / -1; }
.tml-body figure.tml-gallery > figure.tml-span img { aspect-ratio: 2 / 1 !important; }
.tml-body > :first-child { margin-top: 0 !important; }
.tml-body > :last-child { margin-bottom: 0 !important; }
.tml-body figure.tml-gallery > figure img { aspect-ratio: 4 / 3; object-fit: cover; height: auto; border-radius: 8px; }
.tml-body figure.tml-gallery > figure figcaption { border: 0; padding: 6px 2px 0; font-size: .8rem; }

/* Layouts chosen by the dashboard from the content */
.tml-article.layout-photo .tml-body { padding-top: 40px; }
.tml-article.layout-photo .tml-body figure.wp-block-image img { border-radius: 4px; }
.tml-article.layout-photo .tml-body figure.tml-gallery { gap: 6px; }
.tml-article.layout-photo .tml-body figure.tml-gallery > figure img { aspect-ratio: 1 / 1; border-radius: 4px; }
.tml-article.layout-photo .tml-body p.tml-lead::first-letter { float: none; font-size: inherit; color: inherit; margin: 0; font-weight: inherit; }
.tml-body p.tml-q { font-family: var(--sans); font-size: 1.04rem; font-weight: 600; color: var(--ink); margin: 2em auto .6em; }
.tml-body p.tml-q strong, .tml-body p.tml-a strong { color: var(--accent); margin-right: 4px; }
.tml-body p.tml-a { padding-left: 18px; border-left: 2px solid var(--line); }
.tml-article.layout-interview p.tml-lead::first-letter { float: none; font-size: inherit; color: inherit; margin: 0; font-weight: inherit; }
.tml-body p.tml-verse { font-style: italic; line-height: 2; text-align: center; font-size: 1.2rem; color: var(--ink); margin-bottom: 2em; }
.tml-article.layout-verse .tml-body { padding-top: 64px; padding-bottom: 64px; }

/* Share, navigation, related */
.tml-share { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; background: var(--paper); border-radius: 14px; padding: 20px 28px; margin-top: 24px; box-shadow: 0 4px 20px rgba(20,24,31,.05); }
.tml-share h3 { margin: 0; font-size: .82rem; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); font-weight: 600; }
.tml-share-buttons { display: flex; gap: 10px; }
.tml-share-buttons a { width: 40px; height: 40px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; text-decoration: none; transition: transform .15s; }
.tml-share-buttons a:hover { transform: translateY(-2px); color: #fff; }
.tml-share-buttons .share-facebook { background: #1877f2; } .tml-share-buttons .share-twitter { background: #000; }
.tml-share-buttons .share-linkedin { background: #0a66c2; } .tml-share-buttons .share-whatsapp { background: #25d366; }
.tml-nav { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 24px; }
.tml-nav a { display: block; background: var(--paper); border-radius: 14px; padding: 20px 24px; text-decoration: none; box-shadow: 0 4px 20px rgba(20,24,31,.05); border: 1px solid transparent; transition: border-color .15s; }
.tml-nav a:hover { border-color: var(--accent); }
.tml-nav .nav-label { font-size: .75rem; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; }
.tml-nav .nav-title { font-family: var(--serif); font-weight: 600; font-size: 1.05rem; color: var(--ink); line-height: 1.35; }
.tml-nav .nav-next { text-align: right; }
.tml-related { margin-top: 36px; }
.tml-related h3 { font-family: var(--serif); font-size: 1.4rem; color: var(--ink); margin: 0 0 16px; }
.tml-related-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; }
.tml-related-item { background: var(--paper); border-radius: 12px; overflow: hidden; box-shadow: 0 4px 20px rgba(20,24,31,.05); text-decoration: none; display: block; }
.tml-related-item .thumb { aspect-ratio: 2 / 1; background: color-mix(in srgb, var(--accent) 15%, #fff); }
.tml-related-item .thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.tml-related-item .txt { padding: 12px 14px 14px; }
.tml-related-item .related-title { font-family: var(--serif); font-weight: 600; font-size: .98rem; line-height: 1.35; color: var(--ink); }
.tml-related-item .related-date { font-size: .78rem; color: var(--muted); margin-top: 6px; }

@media (max-width: 980px) {
    .tml-article-wrap { padding: 24px 16px 48px; }
    .tml-related-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 700px) {
    .tml-hero { margin-bottom: -24px; }
    .tml-hero img { border-radius: 0; }
    .tml-article-wrap { padding: 0 0 40px; }
    .tml-head { margin: 0 12px; padding: 24px 20px 20px; }
    .tml-byline { flex-wrap: wrap; }
    .tml-byline .tml-read { margin-left: 60px; }
    .tml-body { border-radius: 0; padding: 32px 20px; margin-top: 16px; }
    .tml-body p, .tml-body li { font-size: 1.08rem; }
    .tml-body p.tml-lead { font-size: 1.18rem; }
    .tml-body figure.wp-block-image, .tml-body figure.tml-gallery { margin-left: -20px; margin-right: -20px; }
    .tml-body figure.wp-block-image img { border-radius: 0; }
    .tml-body figure.tml-gallery { grid-template-columns: repeat(2, 1fr) !important; gap: 4px; }
    .tml-body figure.tml-gallery > figure.tml-span { grid-column: 1 / -1; }
    .tml-share, .tml-nav, .tml-related { margin-left: 12px; margin-right: 12px; }
    .tml-nav { grid-template-columns: 1fr; }
    .tml-nav .nav-next { text-align: left; }
}
</style>


<div id="main-content">
<div class="tml-article-wrap">
<article class="tml-article layout-<?php echo esc_attr($layout); ?><?php echo has_post_thumbnail() ? '' : ' no-hero'; ?>">

    <?php if (has_post_thumbnail()) : ?>
    <div class="tml-hero"><?php the_post_thumbnail('full', array('loading' => 'eager', 'fetchpriority' => 'high')); ?></div>
    <?php endif; ?>

    <header class="tml-head">
        <div class="tml-kicker">
            <?php if ($category_name) : ?>
            <a class="tml-section" href="<?php echo esc_url($category_link); ?>"><?php echo esc_html(preg_replace('/^\d+\s+/', '', $category_name)); ?></a>
            <?php endif; ?>
            <?php if ($edition) : ?><span class="tml-dot"></span><span class="tml-edition"><?php echo esc_html($edition); ?></span><?php endif; ?>
            <span class="tml-dot"></span><span class="tml-date"><?php echo esc_html(get_the_date('F j, Y')); ?></span>
        </div>
        <h1 class="tml-title"><?php the_title(); ?></h1>
        <?php if ($subtitle !== '') : ?>
        <p class="tml-subtitle"><?php echo esc_html($subtitle); ?></p>
        <?php endif; ?>
        <div class="tml-byline">
            <span class="tml-avatar"><?php
                if ($tml('author') !== '') echo esc_html(mb_strtoupper(mb_substr(preg_replace('/^(dr|mr|mrs|ms|prof|rev|fr)\.?\s+/i', '', $tml('author')), 0, 1)));
                else echo get_avatar(get_the_author_meta('ID'), 46);
            ?></span>
            <span class="tml-who">
                <span class="tml-name">By <?php the_author(); ?></span>
                <?php if ($author_role !== '' || $author_batch !== '') : ?>
                <span class="tml-role"><?php echo esc_html(trim($author_role . ($author_role !== '' && $author_batch !== '' ? ' · ' : '') . ($author_batch !== '' ? 'Batch ' . $author_batch : ''))); ?></span>
                <?php endif; ?>
            </span>
            <span class="tml-read"><?php echo (int) $reading_time; ?> min read</span>
        </div>
    </header>

    <div class="tml-body">
        <?php the_content(); ?>
    </div>

    <div class="tml-share">
        <h3>Share this article</h3>
        <div class="tml-share-buttons">
            <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo urlencode(get_permalink()); ?>" target="_blank" rel="noopener" class="share-facebook" title="Share on Facebook">f</a>
            <a href="https://twitter.com/intent/tweet?url=<?php echo urlencode(get_permalink()); ?>&text=<?php echo urlencode(get_the_title()); ?>" target="_blank" rel="noopener" class="share-twitter" title="Share on X">𝕏</a>
            <a href="https://www.linkedin.com/shareArticle?mini=true&url=<?php echo urlencode(get_permalink()); ?>" target="_blank" rel="noopener" class="share-linkedin" title="Share on LinkedIn">in</a>
            <a href="https://wa.me/?text=<?php echo urlencode(get_the_title() . ' ' . get_permalink()); ?>" target="_blank" rel="noopener" class="share-whatsapp" title="Share on WhatsApp">W</a>
        </div>
    </div>

    <?php
    $prev_post = get_previous_post(true);
    $next_post = get_next_post(true);
    if ($prev_post || $next_post) :
    ?>
    <nav class="tml-nav">
        <?php if ($prev_post) : ?>
        <a href="<?php echo esc_url(get_permalink($prev_post)); ?>" class="nav-prev"><div class="nav-label">← Previous in this section</div><div class="nav-title"><?php echo esc_html($prev_post->post_title); ?></div></a>
        <?php else : ?><span></span><?php endif; ?>
        <?php if ($next_post) : ?>
        <a href="<?php echo esc_url(get_permalink($next_post)); ?>" class="nav-next"><div class="nav-label">Next in this section →</div><div class="nav-title"><?php echo esc_html($next_post->post_title); ?></div></a>
        <?php endif; ?>
    </nav>
    <?php endif; ?>

    <?php
    $related_posts = get_posts(array(
        'category__in'   => wp_get_post_categories(get_the_ID()),
        'post__not_in'   => array(get_the_ID()),
        'posts_per_page' => 4,
        'orderby'        => 'rand',
    ));
    if ($related_posts) :
    ?>
    <section class="tml-related">
        <h3>More from <?php echo esc_html($category_name ? preg_replace('/^\d+\s+/', '', $category_name) : 'the magazine'); ?></h3>
        <div class="tml-related-grid">
            <?php foreach ($related_posts as $rp) : ?>
            <a class="tml-related-item" href="<?php echo esc_url(get_permalink($rp)); ?>">
                <div class="thumb"><?php if (has_post_thumbnail($rp)) echo get_the_post_thumbnail($rp, 'medium_large'); ?></div>
                <div class="txt">
                    <div class="related-title"><?php echo esc_html(get_the_title($rp)); ?></div>
                    <div class="related-date"><?php echo esc_html(get_the_date('M j, Y', $rp)); ?></div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

</article>
</div>
</div>

<?php
endwhile; endif;
get_footer();
