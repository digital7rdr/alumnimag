<?php $e = [Site::class, 'e']; $cover = Db::one("SELECT id FROM files WHERE edition_id = ? AND article_id IS NULL AND kind = 'image' ORDER BY id DESC LIMIT 1", [$edition['id']]); ?>
<section class="hero-band">
  <div class="wrap hero">
    <div class="hero-txt">
      <span class="issue-chip"><span class="dot"></span>Current edition</span>
      <h1><?= $e($edition['name']) ?></h1>
      <p class="lede">Stories, ideas and reflections from Karunyans around the world — and somewhere in them, the one missing link you were looking for.</p>
      <?php if ($foreword && $foreword['excerpt']): ?><p class="intro"><?= $e(mb_substr($foreword['excerpt'], 0, 220)) ?></p><?php endif; ?>
      <div class="btns"><a class="btn light" href="/edition/<?= $e($edition['slug']) ?>">Read this edition <span aria-hidden="true">→</span></a><a class="btn ghost-l" href="/edition/<?= $e($edition['slug']) ?>#contents">Table of contents</a></div>
      <div class="stats"><span><strong><?= count($sections) ?></strong>sections</span><span><strong><?= (int) $stats['articles'] ?></strong>articles</span><span><strong><?= (int) $stats['authors'] ?></strong>contributors</span></div>
    </div>
    <div class="hero-cover">
      <?php if ($cover): ?><img src="/img/<?= (int) $cover['id'] ?>/full" alt="<?= $e($edition['name']) ?> cover">
      <?php else: ?><div class="cover-ph"><span class="cp-brand">The Missing Link</span><span class="cp-name"><?= $e(str_replace(' ', "\n", $edition['name'])) ?></span><span class="cp-foot">Of, by and for the alumni of Karunya</span></div><?php endif; ?>
    </div>
  </div>
</section>
<?php if ($foreword): ?>
<section class="wrap"><a class="note" href="<?= $e($foreword['url']) ?>">
  <span class="note-av"><?= $e(mb_strtoupper(mb_substr(preg_replace('/^(dr|mr|mrs|ms|prof|rev|fr)\.?\s+/i', '', $foreword['author'] ?: 'E'), 0, 1))) ?></span>
  <span class="note-txt"><span class="kick">Editor's note</span><span class="note-h"><?= $e($foreword['subtitle'] ?: 'What you will find in this edition') ?></span><span class="note-p"><?= $e(mb_substr($foreword['excerpt'], 0, 260)) ?></span><span class="note-l">Read the foreword<?= $foreword['author'] ? ' by ' . $e($foreword['author']) . ($foreword['batch'] ? ' (' . $e($foreword['batch']) . ')' : '') : '' ?> →</span></span>
</a></section>
<?php endif; ?>

<section class="wrap block">
  <div class="block-h"><div><span class="kick">In this edition</span><h2><?= count($sections) ?> sections, one community</h2></div><a class="more-l" href="/edition/<?= $e($edition['slug']) ?>#contents">Full table of contents</a></div>
  <div class="tiles">
    <?php foreach ($sections as $s): ?><a class="tile" href="<?= $e($s['url']) ?>" style="--c:<?= $e($s['color']) ?>"><span class="tile-w" aria-hidden="true"><?= sprintf('%02d', $s['num']) ?></span><span class="tile-n"><?= sprintf('%02d', $s['num']) ?></span><span class="tile-b"><span class="t"><?= $e($s['name']) ?></span><span class="c"><?= $s['n'] ?> article<?= $s['n'] === 1 ? '' : 's' ?> <span class="arr">→</span></span></span></a><?php endforeach; ?>
  </div>
</section>

<?php if ($featured): ?>
<section class="band"><div class="wrap block">
  <div class="block-h"><div><span class="kick">Latest articles</span><h2>Fresh from the <?= $e($edition['name']) ?> issue</h2></div></div>
  <div class="feat">
    <?php $a = $featured; $mode = 'hero'; include __DIR__ . '/_card.php'; ?>
    <div class="feat-list"><?php foreach ($list as $a) { $mode = 'row'; include __DIR__ . '/_card.php'; } ?></div>
  </div>
  <?php if ($cards): ?><div class="cards"><?php foreach ($cards as $a) { $mode = 'card'; include __DIR__ . '/_card.php'; } ?></div><?php endif; ?>
  <div class="center"><a class="btn ghost" href="/edition/<?= $e($edition['slug']) ?>">See all <?= (int) $total ?> articles in this edition</a></div>
</div></section>
<?php endif; ?>

<?php if ($archive): ?>
<section class="wrap block">
  <div class="block-h"><div><span class="kick">Back issues</span><h2>Explore previous editions</h2></div><a class="more-l" href="/archive">Browse the archive</a></div>
  <div class="covers"><?php foreach ($archive as $ed2): $c2 = Db::one("SELECT id FROM files WHERE edition_id = ? AND article_id IS NULL AND kind = 'image' ORDER BY id DESC LIMIT 1", [$ed2['id']]); ?><a class="cover" href="/edition/<?= $e($ed2['slug']) ?>"><?php if ($c2): ?><img src="/img/<?= (int) $c2['id'] ?>/full" alt=""><?php endif; ?><span><?= $e($ed2['name']) ?><br><small><?= (int) $ed2['n'] ?> articles</small></span></a><?php endforeach; ?></div>
</section>
<?php endif; ?>

<section class="wrap block two" id="subscribe">
  <div class="cta green"><span class="kick">Write for the magazine</span><h2>Your story belongs in the next edition</h2><p>Articles, photo stories, recipes, poems, tributes. Submit a Word document or write online; our editors review every piece within two days.</p><div class="btns"><a class="btn light" href="<?= $e(Site::submitUrl()) ?>" rel="noopener">Submit an article</a><a class="btn ghost-l" href="mailto:alumnikarunya@gmail.com?subject=Advertisement">Advertise</a></div></div>
  <div class="cta paper"><span class="kick">Subscribe</span><h2>One email per edition. Nothing else.</h2><form action="mailto:alumnikarunya@gmail.com" method="get"><label for="em">Your email</label><input id="em" name="subject" type="email" placeholder="name@example.com" required><button class="btn" type="submit">Subscribe</button></form><small>A worldwide alumni community.</small></div>
</section>
