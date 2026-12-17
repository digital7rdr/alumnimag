<?php /** @var string $content @var string $title @var ?array $nav @var array $editions */ $e = [Site::class, 'e']; ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $e($title) ?></title>
<?php if (!empty($description)): ?><meta name="description" content="<?= $e(mb_substr($description, 0, 160)) ?>"><?php endif; ?>
<?php if (Site::isDev()): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,500;0,9..144,700;1,9..144,500&family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="/site.css?v=<?= $e(substr(md5((string) filemtime(__DIR__ . '/../public/site.css')), 0, 8)) ?>">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
</head>
<body class="tpl-<?= $e($template) ?>">
<div class="accent-line" aria-hidden="true"></div>
<a class="skip" href="#main">Skip to content</a>
<div class="topbar"><div class="wrap"><span>Of, by and for the alumni of Karunya · Inform, Illuminate &amp; Initiate</span><span class="topbar-right"><?php if ($nav): ?><span>Current edition · <?= $e($nav['name']) ?></span><?php endif; ?><a href="/#subscribe">Subscribe</a></span></div></div>
<header class="head"><div class="wrap head-in">
  <a class="brand" href="/"><img src="/logo.svg" alt="" width="46" height="46"><span class="brand-t"><span class="brand-n">The Missing Link</span><span class="brand-s">Karunya alumni magazine</span></span></a>
  <button class="menu-btn" type="button" aria-label="Open menu" aria-expanded="false" onclick="var n=document.getElementById('nav');var o=n.classList.toggle('open');this.setAttribute('aria-expanded',o)"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
  <nav id="nav" class="nav" aria-label="Main">
    <?php if ($nav): ?><a href="/edition/<?= $e($nav['slug']) ?>">Current issue</a><?php endif; ?>
    <a href="/archive">Back issues</a><a href="/contributors">Contributors</a><a href="/about">About</a><a href="<?= $e(Site::submitUrl()) ?>" rel="noopener">Submit an article</a>
    <form class="search" action="/search" method="get" role="search"><label for="q" class="sr">Search the magazine</label><input id="q" name="q" type="search" placeholder="Search articles, authors…" value="<?= $e($q ?? '') ?>"></form>
  </nav>
</div></header>
<main id="main"><?= $content ?></main>
<footer class="foot"><div class="wrap foot-in">
  <div class="foot-brand"><span class="foot-n">The Missing Link</span><p>An online magazine of, by and for the alumni of Karunya Institute of Technology and Sciences. Connecting alumni across three decades, to each other, to business networks and back to campus.</p></div>
  <div class="foot-col"><span>Magazine</span><?php if ($nav): ?><a href="/edition/<?= $e($nav['slug']) ?>">Current issue</a><?php endif; ?><a href="/archive">Back issues</a><a href="/contributors">Contributors</a></div>
  <div class="foot-col"><span>About</span><a href="/about">About us</a><a href="/about#vision">Vision &amp; mission</a><a href="/about#team">Editorial team</a></div>
  <div class="foot-col"><span>Take part</span><a href="<?= $e(Site::submitUrl()) ?>" rel="noopener">Submit an article</a><a href="mailto:alumnikarunya@gmail.com">Share feedback</a><a href="/#subscribe">Subscribe</a></div>
</div><div class="foot-base"><div class="wrap"><span>© <?= date('Y') ?> The Missing Link · Inform, Illuminate &amp; Initiate</span><span><a href="/about#privacy">Privacy</a> <a href="/about#terms">Terms</a> <a href="/about#disclaimer">Disclaimer</a></span></div></div></footer>
<script>(function(){if(!("IntersectionObserver" in window))return;var o=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add("in");o.unobserve(e.target)}})},{rootMargin:"0px 0px -8% 0px"});document.querySelectorAll(".tile,.card-art,.list-art,.cover,.person,.note,.cta,.hero-art,.row-art").forEach(function(el){el.classList.add("rv");o.observe(el)})})();</script>
</body>
</html>
