<?php
declare(strict_types=1);

/**
 * The public magazine website (dev.readthemissinglink.net and, later, the main domain).
 * Reads the dashboard's own database: no WordPress in between. Articles appear once they are
 * Compiled or sent (status compiled/published) and their issue is marked visible (editions.site_visible).
 */
final class Site
{
    public const COLORS = [1 => '#1F6B4A', 2 => '#6D4FA1', 3 => '#2A5DB0', 4 => '#0E7C7B', 5 => '#B83A3A', 6 => '#C9772E', 7 => '#B5306F', 8 => '#7A4FB3', 9 => '#0B7A95', 10 => '#B07A10', 11 => '#4F46E5', 12 => '#0F766E', 13 => '#9F1239'];
    private const SHOWN = "a.status IN ('compiled', 'published')";

    public static function handle(string $method, string $path): void
    {
        if ($method !== 'GET' && $method !== 'HEAD') { http_response_code(405); echo 'Method not allowed'; return; }
        $path = rtrim($path, '/') ?: '/';
        if (preg_match('#^/img/(\d+)/(featured|card|thumb|full)$#', $path, $m)) { self::image((int) $m[1], $m[2]); return; }
        if ($path === '/') { self::home(); return; }
        if ($path === '/archive') { self::archive(); return; }
        if ($path === '/contributors') { self::contributors(); return; }
        if ($path === '/about') { self::about(); return; }
        if ($path === '/search') { self::search(trim((string) ($_GET['q'] ?? ''))); return; }
        if (preg_match('#^/edition/([a-z0-9-]+)$#', $path, $m)) { self::edition($m[1]); return; }
        if (preg_match('#^/edition/([a-z0-9-]+)/section/(\d+)(?:-[a-z0-9-]*)?$#', $path, $m)) { self::section($m[1], (int) $m[2]); return; }
        if (preg_match('#^/article/(\d+)(?:-[a-z0-9-]*)?$#', $path, $m)) { self::article((int) $m[1]); return; }
        if (preg_match('#^/author/([a-z0-9-]+)$#', $path, $m)) { self::author($m[1]); return; }
        self::notFound();
    }

    // ------------------------------------------------------------------ data

    public static function slug(string $s): string
    {
        $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s), '-'));
        return $s !== '' ? mb_substr($s, 0, 80) : 'item';
    }

    public static function editions(): array
    {
        $rows = Db::q("SELECT e.*, (SELECT COUNT(*) FROM articles a WHERE a.edition_id = e.id AND " . self::SHOWN . ") AS n
            FROM editions e WHERE e.site_visible = 1 ORDER BY e.year DESC, e.id DESC");
        foreach ($rows as &$e) $e['slug'] = self::slug($e['name']);
        return array_values(array_filter($rows, fn ($e) => (int) $e['n'] > 0));
    }

    public static function editionBySlug(string $slug): ?array
    {
        foreach (self::editions() as $e) if ($e['slug'] === $slug) return $e;
        return null;
    }

    public static function current(): ?array
    {
        return self::editions()[0] ?? null;
    }

    /** Articles of an issue, in magazine order, each with section, author batch and derived fields. */
    public static function articles(int $editionId, ?int $sectionNum = null, int $limit = 0): array
    {
        $sql = "SELECT a.id, a.title, a.subtitle, a.author_name, a.summary, a.featured_file_id, a.status, a.section_id, a.toc_order, a.created_at, a.published_at,
                       a.edited_html, a.raw_html, s.num AS section_num, s.name AS section_name, e.name AS edition_name
                FROM articles a LEFT JOIN sections s ON s.id = a.section_id JOIN editions e ON e.id = a.edition_id
                WHERE a.edition_id = ? AND " . self::SHOWN . ($sectionNum !== null ? ' AND s.num = ?' : '') . "
                ORDER BY s.num IS NULL, s.num, a.toc_order IS NULL, a.toc_order, a.id" . ($limit ? " LIMIT $limit" : '');
        $rows = Db::q($sql, $sectionNum !== null ? [$editionId, $sectionNum] : [$editionId]);
        return array_map([self::class, 'card'], $rows);
    }

    /** The light form of an article for lists: no body, but prepared title/subtitle/author/excerpt. */
    public static function card(array $a): array
    {
        $p = Wp::prepare($a);
        $fid = (int) ($a['featured_file_id'] ?: (Html::imageIdsIn((string) ($a['edited_html'] ?: $a['raw_html']))[0] ?? 0));
        $isForeword = Wp::isForeword($a);
        return [
            'id' => (int) $a['id'], 'title' => $p['title'] ?: $a['title'], 'subtitle' => $p['subtitle'], 'author' => $p['author'], 'author_role' => $p['author_role'],
            'batch' => self::batch($p['author']), 'excerpt' => $p['excerpt'], 'minutes' => $p['reading_minutes'], 'words' => $p['words'],
            'section_num' => $isForeword ? 0 : ($a['section_num'] !== null ? (int) $a['section_num'] : null),
            'section_name' => $isForeword ? 'Foreword' : ($a['section_name'] ?? null),
            'color' => self::COLORS[(int) ($a['section_num'] ?? 0)] ?? '#15171A',
            'featured' => $fid ?: null, 'edition' => $a['edition_name'], 'edition_slug' => self::slug((string) $a['edition_name']),
            'url' => '/article/' . (int) $a['id'] . '-' . self::slug($p['title'] ?: $a['title']),
            'date' => $a['published_at'] ?: $a['created_at'], 'html' => $p['html'],
        ];
    }

    private static function batch(string $author): string
    {
        if ($author === '') return '';
        try { $p = People::matchName($author); } catch (Throwable $e) { return ''; }
        return $p && People::sameName($p['name'], $author) ? (string) ($p['batch'] ?? '') : '';
    }

    /** Sections of an issue with their article counts, numbered as in the magazine. */
    public static function sections(int $editionId): array
    {
        $out = [];
        foreach (self::articles($editionId) as $a) {
            if ($a['section_num'] === null || $a['section_num'] === 0) continue;
            $k = $a['section_num'];
            $out[$k] ??= ['num' => $k, 'name' => $a['section_name'], 'color' => $a['color'], 'n' => 0, 'url' => '', 'items' => []];
            $out[$k]['n']++;
            $out[$k]['items'][] = $a;
        }
        ksort($out);
        $slug = self::slug((string) Db::val('SELECT name FROM editions WHERE id = ?', [$editionId]));
        foreach ($out as &$s) $s['url'] = '/edition/' . $slug . '/section/' . $s['num'] . '-' . self::slug($s['name']);
        return array_values($out);
    }

    // ------------------------------------------------------------------ pages

    private static function home(): void
    {
        $ed = self::current();
        if (!$ed) { self::render('empty', ['title' => 'The Missing Link']); return; }
        $arts = self::articles((int) $ed['id']);
        $foreword = null;
        foreach ($arts as $a) if ($a['section_num'] === 0) { $foreword = $a; break; }
        $body = array_values(array_filter($arts, fn ($a) => $a['section_num'] !== 0));
        $withPhoto = array_values(array_filter($body, fn ($a) => $a['featured']));
        $featured = $withPhoto[0] ?? ($body[0] ?? null);
        $rest = array_values(array_filter($body, fn ($a) => !$featured || $a['id'] !== $featured['id']));
        $authors = count(array_unique(array_filter(array_map(fn ($a) => $a['author'], $arts))));
        self::render('home', [
            'title' => 'The Missing Link · ' . $ed['name'], 'edition' => $ed, 'sections' => self::sections((int) $ed['id']), 'foreword' => $foreword,
            'featured' => $featured, 'list' => array_slice($rest, 0, 4), 'cards' => array_slice($rest, 4, 6),
            'stats' => ['articles' => count($arts), 'authors' => $authors], 'archive' => array_slice(self::editions(), 1, 6), 'total' => count($arts),
        ]);
    }

    private static function edition(string $slug): void
    {
        $ed = self::editionBySlug($slug);
        if (!$ed) { self::notFound(); return; }
        $arts = self::articles((int) $ed['id']);
        $foreword = null;
        foreach ($arts as $a) if ($a['section_num'] === 0) { $foreword = $a; break; }
        self::render('edition', ['title' => $ed['name'] . ' · The Missing Link', 'edition' => $ed, 'sections' => self::sections((int) $ed['id']), 'foreword' => $foreword, 'total' => count($arts)]);
    }

    private static function section(string $slug, int $num): void
    {
        $ed = self::editionBySlug($slug);
        if (!$ed) { self::notFound(); return; }
        $sections = self::sections((int) $ed['id']);
        $sec = null;
        foreach ($sections as $s) if ($s['num'] === $num) $sec = $s;
        if (!$sec) { self::notFound(); return; }
        $people = Db::q("SELECT p.name, sp.role FROM section_people sp JOIN people p ON p.id = sp.person_id JOIN sections s ON s.id = sp.section_id WHERE s.num = ? ORDER BY sp.role, p.name", [$num]);
        $earlier = Db::q("SELECT a.id, a.title, a.subtitle, a.author_name, a.summary, a.featured_file_id, a.status, a.section_id, a.toc_order, a.created_at, a.published_at, a.edited_html, a.raw_html, s.num AS section_num, s.name AS section_name, e.name AS edition_name
            FROM articles a JOIN sections s ON s.id = a.section_id JOIN editions e ON e.id = a.edition_id
            WHERE s.num = ? AND e.id <> ? AND e.site_visible = 1 AND " . self::SHOWN . " ORDER BY e.year DESC, e.id DESC, a.toc_order LIMIT 4", [$num, $ed['id']]);
        self::render('section', ['title' => $sec['name'] . ' · ' . $ed['name'] . ' · The Missing Link', 'edition' => $ed, 'section' => $sec, 'sections' => $sections,
            'owners' => array_values(array_filter($people, fn ($p) => $p['role'] === 'owner')), 'reviewers' => array_values(array_filter($people, fn ($p) => $p['role'] !== 'owner')),
            'earlier' => array_map([self::class, 'card'], $earlier)]);
    }

    private static function article(int $id): void
    {
        $row = Db::one("SELECT a.*, s.num AS section_num, s.name AS section_name, e.name AS edition_name, e.site_visible FROM articles a LEFT JOIN sections s ON s.id = a.section_id JOIN editions e ON e.id = a.edition_id WHERE a.id = ? AND " . self::SHOWN, [$id]);
        if (!$row || !(int) $row['site_visible']) { self::notFound(); return; }
        $art = self::card($row);
        [$html, $layout] = Wp::layout($art['html'], fn ($fid) => self::fileOk($fid, $id) ? ['/img/' . $fid . '/full', null] : null, $art['title'], (int) ($art['featured'] ?? 0));
        $art['body'] = $html;
        $art['layout'] = $layout;
        // Headings for the "in this article" rail.
        preg_match_all('/<h2[^>]*>(.*?)<\/h2>/su', $html, $hm);
        $toc = [];
        foreach ($hm[1] as $i => $h) { $t = Html::plainText($h); $toc[] = ['id' => 's' . ($i + 1), 'text' => $t]; }
        $n = 0;
        $art['body'] = preg_replace_callback('/<h2([^>]*)>/u', function ($m) use (&$n) { $n++; return '<h2 id="s' . $n . '"' . $m[1] . '>'; }, $html);
        $ed = Db::one('SELECT * FROM editions WHERE id = ?', [$row['edition_id']]);
        $ed['slug'] = self::slug($ed['name']);
        $all = self::articles((int) $row['edition_id']);
        $pos = array_search($id, array_column($all, 'id'), true);
        $prev = $pos !== false && $pos > 0 ? $all[$pos - 1] : null;
        $next = $pos !== false && $pos < count($all) - 1 ? $all[$pos + 1] : null;
        $secUrl = $art['section_num'] ? '/edition/' . $ed['slug'] . '/section/' . $art['section_num'] . '-' . self::slug((string) $art['section_name']) : '/edition/' . $ed['slug'];
        $more = array_values(array_filter($all, fn ($a) => $a['id'] !== $id && $a['section_num'] !== 0));
        shuffle($more);
        $byAuthor = $art['author'] !== '' ? Db::q("SELECT a.id, a.title, a.subtitle, a.author_name, a.summary, a.featured_file_id, a.status, a.section_id, a.toc_order, a.created_at, a.published_at, a.edited_html, a.raw_html, s.num AS section_num, s.name AS section_name, e.name AS edition_name
            FROM articles a LEFT JOIN sections s ON s.id = a.section_id JOIN editions e ON e.id = a.edition_id WHERE a.id <> ? AND e.site_visible = 1 AND a.author_name = ? AND " . self::SHOWN . " ORDER BY e.year DESC, a.id DESC LIMIT 3", [$id, $row['author_name']]) : [];
        self::render('article', ['title' => $art['title'] . ' · The Missing Link', 'a' => $art, 'edition' => $ed, 'toc' => $toc, 'prev' => $prev, 'next' => $next,
            'sectionUrl' => $secUrl, 'more' => array_slice($more, 0, 4), 'byAuthor' => array_map([self::class, 'card'], $byAuthor),
            'description' => $art['subtitle'] ?: $art['excerpt']]);
    }

    private static function archive(): void
    {
        $eds = self::editions();
        $byYear = [];
        foreach ($eds as $e) $byYear[(int) $e['year']][] = $e;
        krsort($byYear);
        self::render('archive', ['title' => 'Back issues · The Missing Link', 'years' => $byYear]);
    }

    private static function contributors(): void
    {
        $rows = Db::q("SELECT a.author_name, COUNT(*) AS n, MAX(e.year) AS last_year FROM articles a JOIN editions e ON e.id = a.edition_id
            WHERE e.site_visible = 1 AND a.author_name IS NOT NULL AND a.author_name <> '' AND " . self::SHOWN . " GROUP BY a.author_name ORDER BY a.author_name");
        $people = [];
        foreach ($rows as $r) {
            $p = Wp::prepare(['title' => '', 'subtitle' => '', 'author_name' => $r['author_name'], 'summary' => '', 'raw_html' => '', 'edited_html' => '']);
            $name = $p['author'] ?: $r['author_name'];
            $people[] = ['name' => $name, 'batch' => self::batch($name), 'n' => (int) $r['n'], 'year' => (int) $r['last_year'], 'url' => '/author/' . self::slug($name)];
        }
        self::render('contributors', ['title' => 'Contributors · The Missing Link', 'people' => $people]);
    }

    private static function author(string $slug): void
    {
        $rows = Db::q("SELECT a.id, a.title, a.subtitle, a.author_name, a.summary, a.featured_file_id, a.status, a.section_id, a.toc_order, a.created_at, a.published_at, a.edited_html, a.raw_html, s.num AS section_num, s.name AS section_name, e.name AS edition_name
            FROM articles a LEFT JOIN sections s ON s.id = a.section_id JOIN editions e ON e.id = a.edition_id WHERE e.site_visible = 1 AND " . self::SHOWN . " ORDER BY e.year DESC, e.id DESC, a.toc_order");
        $arts = [];
        $name = '';
        foreach ($rows as $r) {
            $c = self::card($r);
            if ($c['author'] !== '' && self::slug($c['author']) === $slug) { $arts[] = $c; $name = $c['author']; }
        }
        if (!$arts) { self::notFound(); return; }
        $person = null;
        try { $person = People::matchName($name); } catch (Throwable $e) { $person = null; }
        self::render('author', ['title' => $name . ' · The Missing Link', 'name' => $name, 'batch' => $arts[0]['batch'], 'linkedin' => $person['linkedin'] ?? '', 'articles' => $arts]);
    }

    private static function search(string $q): void
    {
        $hits = [];
        if (mb_strlen($q) >= 2) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
            $rows = Db::q("SELECT a.id, a.title, a.subtitle, a.author_name, a.summary, a.featured_file_id, a.status, a.section_id, a.toc_order, a.created_at, a.published_at, a.edited_html, a.raw_html, s.num AS section_num, s.name AS section_name, e.name AS edition_name
                FROM articles a LEFT JOIN sections s ON s.id = a.section_id JOIN editions e ON e.id = a.edition_id
                WHERE e.site_visible = 1 AND " . self::SHOWN . " AND (a.title LIKE ? OR a.author_name LIKE ? OR a.subtitle LIKE ? OR a.summary LIKE ? OR a.edited_html LIKE ? OR a.raw_html LIKE ?)
                ORDER BY e.year DESC, e.id DESC, a.toc_order LIMIT 40", [$like, $like, $like, $like, $like, $like]);
            $hits = array_map([self::class, 'card'], $rows);
        }
        self::render('search', ['title' => 'Search · The Missing Link', 'q' => $q, 'hits' => $hits]);
    }

    private static function about(): void
    {
        self::render('about', ['title' => 'About · The Missing Link']);
    }

    private static function notFound(): void
    {
        http_response_code(404);
        self::render('404', ['title' => 'Page not found · The Missing Link']);
    }

    // ------------------------------------------------------------------ images

    private static function fileOk(int $fid, int $articleId): bool
    {
        return (bool) Db::val("SELECT COUNT(*) FROM files WHERE id = ? AND kind = 'image' AND (article_id = ? OR article_id IS NULL)", [$fid, $articleId]);
    }

    /** Serves a photo at a fixed size, cached on disk: featured 1200x600, card 800x400, thumb 400x300, full (max 1600 wide). */
    private static function image(int $id, string $variant): void
    {
        $f = Db::one("SELECT f.* FROM files f JOIN articles a ON a.id = f.article_id JOIN editions e ON e.id = a.edition_id WHERE f.id = ? AND f.kind = 'image' AND e.site_visible = 1 AND " . self::SHOWN, [$id]);
        if (!$f) { http_response_code(404); echo 'Not found'; return; }
        $dir = Storage::root() . '/tmp/site-cache';
        if (!is_dir($dir)) @mkdir($dir, 0750, true);
        $path = "$dir/{$id}-{$variant}-" . substr(sha1($f['stored_name'] . $f['size']), 0, 8) . '.jpg';
        if (!is_file($path)) {
            $data = Storage::read($f['stored_name']);
            $out = match ($variant) {
                'featured' => Wp::cropTo($data, 1200, 600),
                'card' => Wp::cropTo($data, 800, 400),
                'thumb' => Wp::cropTo($data, 400, 300),
                default => self::fit($data, 1600),
            };
            if (@file_put_contents($path, $out, LOCK_EX) === false) { header('Content-Type: image/jpeg'); echo $out; return; }
        }
        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=2592000, immutable');
        header('Content-Length: ' . (string) filesize($path));
        readfile($path);
    }

    private static function fit(string $data, int $maxW): string
    {
        $src = @imagecreatefromstring($data);
        if (!$src) throw new AppError('Image could not be read');
        if (function_exists('exif_read_data') && str_starts_with($data, "\xFF\xD8")) {
            $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($data));
            $rot = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
            if ($rot) $src = imagerotate($src, $rot, 0);
        }
        $w = imagesx($src); $h = imagesy($src);
        if ($w > $maxW) {
            $nh = (int) round($h * $maxW / $w);
            $dst = imagecreatetruecolor($maxW, $nh);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $maxW, $nh, $w, $h);
            $src = $dst;
        }
        ob_start();
        imagejpeg($src, null, 86);
        return (string) ob_get_clean();
    }

    // ------------------------------------------------------------------ rendering

    public static function e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

    public static function date(?string $d, string $fmt = 'F j, Y'): string { return $d ? date($fmt, strtotime($d)) : ''; }

    /** The dashboard's contributor link for the newest issue that is open for submissions. */
    public static function submitUrl(): string
    {
        $tok = Db::val('SELECT submission_token FROM editions WHERE submissions_open = 1 ORDER BY year DESC, id DESC LIMIT 1');
        return $tok ? Config::baseUrl() . '/submit/' . $tok : 'mailto:alumnikarunya@gmail.com?subject=Article%20submission';
    }

    public static function isDev(): bool
    {
        $h = (string) ($_SERVER['HTTP_HOST'] ?? '');
        return str_starts_with($h, 'dev.') || str_starts_with($h, 'staging.') || str_contains($h, 'localhost');
    }

    private static function render(string $template, array $vars): void
    {
        $root = dirname(__DIR__) . '/site/templates';
        $vars['nav'] = self::current();
        $vars['editions'] = self::editions();
        $vars['template'] = $template;
        extract($vars, EXTR_SKIP);
        ob_start();
        require "$root/$template.php";
        $content = (string) ob_get_clean();
        require "$root/layout.php";
    }
}
