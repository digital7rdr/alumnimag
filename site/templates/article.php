<?php $e = [Site::class, 'e']; $initial = mb_strtoupper(mb_substr(preg_replace('/^(dr|mr|mrs|ms|prof|rev|fr)\.?\s+/i', '', $a['author'] ?: 'T'), 0, 1)); ?>
<div class="progress" aria-hidden="true"><div id="prog" style="background:<?= $e($a['color']) ?>"></div></div>
<article class="wrap art layout-<?= $e($a['layout']) ?>" style="--c:<?= $e($a['color']) ?>">
  <header class="art-head">
    <nav class="crumbs" aria-label="Breadcrumb"><a href="/edition/<?= $e($edition['slug']) ?>"><?= $e($edition['name']) ?></a><span>/</span><a href="<?= $e($sectionUrl) ?>" style="color:<?= $e($a['color']) ?>"><?= $a['section_num'] ? sprintf('%02d ', $a['section_num']) : '' ?><?= $e($a['section_name'] ?: 'Edition') ?></a></nav>
    <h1><?= $e($a['title']) ?></h1>
    <?php if ($a['subtitle']): ?><p class="sub"><?= $e($a['subtitle']) ?></p><?php endif; ?>
    <div class="byline">
      <span class="av" style="background:<?= $e($a['color']) ?>"><?= $e($initial) ?></span>
      <span class="who"><?php if ($a['author']): ?><a href="/author/<?= $e(Site::slug($a['author'])) ?>"><?= $e($a['author']) ?></a><?php else: ?><span>The editors</span><?php endif; ?><small><?= $e(implode(' · ', array_filter([$a['batch'] ? 'Batch ' . $a['batch'] : '', $a['author_role']]))) ?></small></span>
      <span class="sep"></span>
      <span class="when"><?= $e(Site::date($a['date'])) ?><br><?= (int) $a['minutes'] ?> min read</span>
    </div>
  </header>
  <?php if ($a['featured']): ?><figure class="art-hero"><img src="/img/<?= $a['featured'] ?>/featured" alt="" width="1200" height="600" fetchpriority="high"></figure><?php endif; ?>
  <div class="art-grid">
    <aside class="rail">
      <div class="share"><span class="kick muted">Share</span><div>
        <a aria-label="Share on WhatsApp" href="https://wa.me/?text=<?= rawurlencode($a['title'] . ' https://' . ($_SERVER['HTTP_HOST'] ?? '') . $a['url']) ?>" target="_blank" rel="noopener">WA</a>
        <a aria-label="Share on LinkedIn" href="https://www.linkedin.com/shareArticle?mini=true&url=<?= rawurlencode('https://' . ($_SERVER['HTTP_HOST'] ?? '') . $a['url']) ?>" target="_blank" rel="noopener">in</a>
        <a aria-label="Share on Facebook" href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode('https://' . ($_SERVER['HTTP_HOST'] ?? '') . $a['url']) ?>" target="_blank" rel="noopener">f</a>
        <button type="button" aria-label="Copy link" onclick="navigator.clipboard.writeText(location.href);this.textContent='✓';">⧉</button>
      </div></div>
      <?php if ($toc): ?><div class="in-art"><span class="kick muted">In this article</span><?php foreach ($toc as $t): ?><a href="#<?= $e($t['id']) ?>"><?= $e($t['text']) ?></a><?php endforeach; ?></div><?php endif; ?>
      <a class="ul" href="javascript:print()">Print / save as PDF</a>
    </aside>
    <div class="body"><?= $a['body'] ?>
      <div class="author-box"><span class="av big" style="background:<?= $e($a['color']) ?>"><?= $e($initial) ?></span><div><span class="kick">About the author</span><span class="n"><?= $e($a['author'] ?: 'The editors') ?></span><?php if ($a['batch'] || $a['author_role']): ?><span class="r"><?= $e(implode(' · ', array_filter([$a['batch'] ? 'Batch ' . $a['batch'] : '', $a['author_role']]))) ?></span><?php endif; ?><?php if ($a['author']): ?><a href="/author/<?= $e(Site::slug($a['author'])) ?>">All articles by <?= $e(explode(' ', $a['author'])[0]) ?> →</a><?php endif; ?></div></div>
    </div>
    <aside class="rail-r">
      <?php if ($next): ?><div class="side-box next"><span class="kick" style="color:<?= $e($next['color']) ?>">Next in <?= $e($next['section_name'] ?: 'this edition') ?></span><a href="<?= $e($next['url']) ?>"><?php if ($next['featured']): ?><img src="/img/<?= $next['featured'] ?>/card" alt="" width="800" height="400" loading="lazy"><?php endif; ?><span class="t"><?= $e($next['title']) ?></span><span class="by"><?= $e($next['author'] ?: 'The editors') ?> · <?= (int) $next['minutes'] ?> min</span></a></div><?php endif; ?>
      <?php if ($byAuthor): ?><div class="side-list"><span class="kick">More by <?= $e($a['author']) ?></span><?php foreach ($byAuthor as $b) { $a2 = $a; $a = $b; $mode = 'mini'; $showEdition = true; include __DIR__ . '/_card.php'; $a = $a2; } ?></div><?php endif; ?>
      <div class="cta dark small"><span class="h">Enjoyed this? Get the next edition by email.</span><a class="btn light" href="/#subscribe">Subscribe</a></div>
    </aside>
  </div>
  <nav class="prevnext" aria-label="Previous and next article">
    <?php if ($prev): ?><a href="<?= $e($prev['url']) ?>"><span class="kick muted">← Previous<?= $prev['section_name'] ? ' · ' . $e($prev['section_name']) : '' ?></span><span class="t"><?= $e($prev['title']) ?></span></a><?php else: ?><span></span><?php endif; ?>
    <?php if ($next): ?><a class="r" href="<?= $e($next['url']) ?>"><span class="kick muted">Next<?= $next['section_name'] ? ' · ' . $e($next['section_name']) : '' ?> →</span><span class="t"><?= $e($next['title']) ?></span></a><?php endif; ?>
  </nav>
  <?php if ($more): ?><section class="block"><div class="block-h"><div><span class="kick">More from <?= $e($edition['name']) ?></span><h2>Keep reading</h2></div></div><div class="cards four"><?php foreach ($more as $m) { $a2 = $a; $a = $m; $mode = 'card'; include __DIR__ . '/_card.php'; $a = $a2; } ?></div></section><?php endif; ?>
</article>
<script>addEventListener('scroll',function(){var d=document.documentElement,p=d.scrollTop/(d.scrollHeight-d.clientHeight)*100;document.getElementById('prog').style.width=p+'%'},{passive:true})</script>
