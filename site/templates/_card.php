<?php /* $a: article card; $mode: hero | row | card | mini */ $e = [Site::class, 'e']; $mode = $mode ?? 'card'; ?>
<?php if ($mode === 'hero'): ?>
<a class="hero-art" href="<?= $e($a['url']) ?>" style="--c:<?= $e($a['color']) ?>">
  <span class="hero-art-img"><?php if ($a['featured']): ?><img src="/img/<?= $a['featured'] ?>/featured" alt="" width="1200" height="600" loading="eager"><?php else: ?><span class="img-ph"></span><?php endif; ?></span>
  <span class="hero-art-txt">
    <span class="kick"><?= $e($a['section_name']) ?></span>
    <h3><?= $e($a['title']) ?></h3>
    <?php if ($a['subtitle'] ?: $a['excerpt']): ?><p><?= $e($a['subtitle'] ?: $a['excerpt']) ?></p><?php endif; ?>
    <span class="by">By <?= $e($a['author'] ?: 'The editors') ?><?= $a['batch'] ? ' (' . $e($a['batch']) . ')' : '' ?> · <?= (int) $a['minutes'] ?> min read</span>
  </span>
</a>
<?php elseif ($mode === 'row'): ?>
<a class="row-art" href="<?= $e($a['url']) ?>">
  <span class="row-img" style="--c:<?= $e($a['color']) ?>"><?php if ($a['featured']): ?><img src="/img/<?= $a['featured'] ?>/thumb" alt="" width="400" height="300" loading="lazy"><?php else: ?><span class="img-ph"><?= $e(mb_strtoupper(mb_substr($a['title'], 0, 1))) ?></span><?php endif; ?></span>
  <span class="row-txt"><span class="kick" style="color:<?= $e($a['color']) ?>"><?= $e($a['section_name']) ?></span><span class="t"><?= $e($a['title']) ?></span><span class="by"><?= $e($a['author'] ?: 'The editors') ?><?= $a['batch'] ? ' (' . $e($a['batch']) . ')' : '' ?></span></span>
</a>
<?php elseif ($mode === 'mini'): ?>
<a class="mini-art" href="<?= $e($a['url']) ?>"><span class="t"><?= $e($a['title']) ?></span><span class="by"><?= $e($a['author'] ?: 'The editors') ?><?= $a['section_name'] ? ' · ' . $e($a['section_name']) : '' ?><?= !empty($showEdition) ? ' · ' . $e($a['edition']) : '' ?></span></a>
<?php else: ?>
<a class="card-art" href="<?= $e($a['url']) ?>" style="--c:<?= $e($a['color']) ?>">
  <span class="card-img"><?php if ($a['featured']): ?><img src="/img/<?= $a['featured'] ?>/card" alt="" width="800" height="400" loading="lazy"><?php else: ?><span class="img-ph"><?= $e(mb_strtoupper(mb_substr($a['title'], 0, 1))) ?></span><?php endif; ?></span>
  <span class="card-txt"><span class="kick" style="color:<?= $e($a['color']) ?>"><?= $e($a['section_name']) ?></span><span class="t"><?= $e($a['title']) ?></span><span class="by"><?= $e($a['author'] ?: 'The editors') ?><?= $a['batch'] ? ' (' . $e($a['batch']) . ')' : '' ?> · <?= (int) $a['minutes'] ?> min</span></span>
</a>
<?php endif; ?>
