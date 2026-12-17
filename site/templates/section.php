<?php $e = [Site::class, 'e']; ?>
<section class="sec-hero" style="--c:<?= $e($section['color']) ?>"><span class="sec-w" aria-hidden="true"><?= sprintf('%02d', $section['num']) ?></span><div class="wrap sec-hero-in">
  <div><nav class="crumbs light" aria-label="Breadcrumb"><a href="/edition/<?= $e($edition['slug']) ?>"><?= $e($edition['name']) ?></a><span>/</span><span>Section <?= sprintf('%02d', $section['num']) ?></span></nav><h1><?= $e($section['name']) ?></h1></div>
  <div class="sec-meta"><span class="big"><?= $section['n'] ?><small>article<?= $section['n'] === 1 ? '' : 's' ?> in this edition</small></span>
    <?php if ($owners): ?><span>Section owner<?= count($owners) > 1 ? 's' : '' ?> · <?= $e(implode(', ', array_column($owners, 'name'))) ?></span><?php endif; ?>
    <?php if ($reviewers): ?><span>Reviewers · <?= $e(implode(', ', array_unique(array_column($reviewers, 'name')))) ?></span><?php endif; ?></div>
</div></section>
<div class="wrap sec-body">
  <div class="sec-list">
    <?php foreach ($section['items'] as $i => $a): ?>
    <a class="list-art" href="<?= $e($a['url']) ?>">
      <span class="list-img" style="--c:<?= $e($a['color']) ?>"><?php if ($a['featured']): ?><img src="/img/<?= $a['featured'] ?>/card" alt="" width="800" height="400" loading="lazy"><?php else: ?><span class="img-ph"><?= $e(mb_strtoupper(mb_substr($a['title'], 0, 1))) ?></span><?php endif; ?></span>
      <span class="list-txt"><span class="kick" style="color:<?= $e($a['color']) ?>"><?= $section['num'] ?>.<?= $i + 1 ?> · <?= $e($section['name']) ?></span><span class="t"><?= $e($a['title']) ?></span><?php if ($a['subtitle'] ?: $a['excerpt']): ?><span class="p"><?= $e($a['subtitle'] ?: $a['excerpt']) ?></span><?php endif; ?><span class="by"><?= $e($a['author'] ?: 'The editors') ?><?= $a['batch'] ? ' (' . $e($a['batch']) . ')' : '' ?> · <?= (int) $a['minutes'] ?> min read</span></span>
    </a>
    <?php endforeach; ?>
  </div>
  <aside class="side">
    <div class="side-box"><span class="kick">In this edition</span><?php foreach ($sections as $s): ?><a href="<?= $e($s['url']) ?>" <?= $s['num'] === $section['num'] ? 'class="on" style="color:' . $e($s['color']) . '"' : '' ?>><span><?= sprintf('%02d', $s['num']) ?> <?= $e($s['name']) ?></span><span><?= $s['n'] ?></span></a><?php endforeach; ?></div>
    <?php if ($earlier): ?><div class="side-list"><span class="kick"><?= $e($section['name']) ?> in earlier editions</span><?php foreach ($earlier as $a) { $mode = 'mini'; $showEdition = true; include __DIR__ . '/_card.php'; } ?></div><?php endif; ?>
    <div class="cta dark small"><span class="kick">Have a story?</span><span class="h"><?= $e($section['name']) ?> is open for the next edition.</span><a class="btn light" href="<?= $e(Site::submitUrl()) ?>" rel="noopener">Submit an article</a></div>
  </aside>
</div>
