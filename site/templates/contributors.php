<?php $e = [Site::class, 'e']; ?>
<section class="wrap hero ed-hero"><div class="hero-txt"><span class="kick">Contributors</span><h1>The people behind the pages</h1><p class="lede"><?= count($people) ?> alumni have written for The Missing Link.</p></div></section>
<section class="wrap block"><div class="people">
  <?php foreach ($people as $p): ?><a class="person" href="<?= $e($p['url']) ?>"><span class="av" style="background:<?= $e(Site::COLORS[(ord($p['name']) % 9) + 1]) ?>"><?= $e(mb_strtoupper(mb_substr(preg_replace('/^(dr|mr|mrs|ms|prof|rev|fr)\.?\s+/i', '', $p['name']), 0, 1))) ?></span><span><span class="t"><?= $e($p['name']) ?></span><span class="by"><?= $p['batch'] ? 'Batch ' . $e($p['batch']) . ' · ' : '' ?><?= $p['n'] ?> article<?= $p['n'] === 1 ? '' : 's' ?></span></span></a><?php endforeach; ?>
</div></section>
