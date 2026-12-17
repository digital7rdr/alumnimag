<?php $e = [Site::class, 'e']; ?>
<section class="wrap hero ed-hero"><div class="hero-txt"><span class="kick">Back issues</span><h1>The archive</h1><p class="lede">Every edition of The Missing Link, newest first.</p></div></section>
<?php foreach ($years as $year => $eds): ?>
<section class="wrap block"><div class="block-h"><h2><?= (int) $year ?></h2></div><div class="covers">
  <?php foreach ($eds as $ed): $c = Db::one("SELECT id FROM files WHERE edition_id = ? AND article_id IS NULL AND kind = 'image' ORDER BY id DESC LIMIT 1", [$ed['id']]); ?><a class="cover" href="/edition/<?= $e($ed['slug']) ?>"><?php if ($c): ?><img src="/img/<?= (int) $c['id'] ?>/full" alt=""><?php endif; ?><span><?= $e($ed['name']) ?><br><small><?= (int) $ed['n'] ?> articles</small></span></a><?php endforeach; ?>
</div></section>
<?php endforeach; ?>
