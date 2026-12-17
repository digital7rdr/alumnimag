<?php $e = [Site::class, 'e']; ?>
<section class="wrap hero ed-hero">
  <div class="hero-txt"><nav class="crumbs" aria-label="Breadcrumb"><a href="/archive">Back issues</a><span>/</span><span><?= $e($edition['name']) ?></span></nav><h1><?= $e($edition['name']) ?></h1><p class="lede"><?= (int) $total ?> articles in <?= count($sections) ?> sections.</p></div>
</section>
<section class="wrap block" id="contents">
  <div class="toc">
    <?php if ($foreword): ?><div class="toc-sec"><h2 class="toc-h"><span class="toc-n" style="background:#15171A">0</span><a href="<?= $e($foreword['url']) ?>">Foreword</a></h2><ol><li><span class="no">0</span><span><a href="<?= $e($foreword['url']) ?>"><?= $e($foreword['title']) ?></a><?php if ($foreword['author']): ?><span class="by">by <?= $e($foreword['author']) ?><?= $foreword['batch'] ? ' (' . $e($foreword['batch']) . ')' : '' ?></span><?php endif; ?></span></li></ol></div><?php endif; ?>
    <?php foreach ($sections as $s): ?>
    <div class="toc-sec" style="--c:<?= $e($s['color']) ?>"><h2 class="toc-h"><span class="toc-n" style="background:<?= $e($s['color']) ?>"><?= $s['num'] ?></span><a href="<?= $e($s['url']) ?>"><?= $e($s['name']) ?></a></h2><ol>
      <?php foreach ($s['items'] as $i => $a): ?><li><span class="no"><?= $s['num'] ?>.<?= $i + 1 ?></span><span><a href="<?= $e($a['url']) ?>"><?= $e($a['title']) ?></a><?php if ($a['author']): ?><span class="by">by <?= $e($a['author']) ?><?= $a['batch'] ? ' (' . $e($a['batch']) . ')' : '' ?></span><?php endif; ?></span></li><?php endforeach; ?>
    </ol></div>
    <?php endforeach; ?>
  </div>
</section>
