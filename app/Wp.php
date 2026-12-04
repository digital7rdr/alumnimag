<?php
declare(strict_types=1);

final class Wp
{
    private static function cfg(): array
    {
        $s = Settings::all();
        if (!$s['wp_url'] || !$s['wp_user'] || !$s['wp_app_password']) throw new AppError('WordPress URL, user and application password must be set in Settings');
        return [
            'base' => rtrim($s['wp_url'], '/') . '/wp-json/wp/v2',
            'auth' => 'Authorization: Basic ' . base64_encode($s['wp_user'] . ':' . preg_replace('/\s+/', '', $s['wp_app_password'])),
            'layout' => $s['wp_layout'],
            'crop' => $s['crop_featured'] === '1',
            'site' => rtrim($s['wp_url'], '/'),
        ];
    }

    private static function call(array $cfg, string $method, string $path, $json = null, ?string $raw = null, array $headers = [])
    {
        $h = array_merge([$cfg['auth'], 'Accept: application/json'], $headers);
        $body = null;
        if ($json !== null) { $h[] = 'Content-Type: application/json'; $body = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
        if ($raw !== null) $body = $raw;
        [$status, $resp] = Http::request($method, $cfg['base'] . $path, $h, $body, 120);
        $data = json_decode($resp, true);
        if ($status < 200 || $status >= 300) {
            $msg = is_array($data) && isset($data['message']) ? $data['message'] : substr($resp, 0, 200);
            $e = new WpError("WordPress $status: " . strip_tags((string) $msg), $status ?: 502);
            $e->wpCode = is_array($data) ? ($data['code'] ?? null) : null;
            $e->wpData = is_array($data) ? ($data['data'] ?? null) : null;
            throw $e;
        }
        return $data;
    }

    private static function decode(?string $s): string
    {
        return trim(html_entity_decode((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function term(array $cfg, string $taxonomy, string $name): int
    {
        // WordPress stores "&" as "&amp;", so search with a plain keyword and compare decoded names.
        $words = array_slice(array_values(array_filter(preg_split('/[\s,&]+/', $name))), 0, 2);
        $found = self::call($cfg, 'GET', "/$taxonomy?per_page=100&search=" . rawurlencode(implode(' ', $words)));
        $norm = fn ($s) => preg_replace('/\s+/', ' ', mb_strtolower(self::decode($s)));
        foreach ((array) $found as $t) if ($norm($t['name'] ?? '') === $norm($name)) return (int) $t['id'];
        try {
            return (int) self::call($cfg, 'POST', "/$taxonomy", ['name' => $name])['id'];
        } catch (WpError $e) {
            if ($e->wpCode === 'term_exists' && !empty($e->wpData['term_id'])) return (int) $e->wpData['term_id'];
            throw $e;
        }
    }

    private static function upload(array $cfg, string $data, string $filename, string $mime, string $title): array
    {
        $media = self::call($cfg, 'POST', '/media', null, $data, [
            "Content-Type: $mime",
            'Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $filename) . '"',
        ]);
        try { self::call($cfg, 'POST', '/media/' . $media['id'], ['alt_text' => $title, 'title' => $title]); } catch (Throwable $e) { /* not important */ }
        return $media;
    }

    /** Centre-crop to exactly $w x $h (like CSS object-fit: cover), JPEG output. */
    public static function cropTo(string $data, int $w, int $h): string
    {
        $src = @imagecreatefromstring($data);
        if (!$src) throw new AppError('The featured photo could not be read for cropping');
        if (function_exists('exif_read_data') && str_starts_with($data, "\xFF\xD8")) {
            $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($data));
            $rot = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
            if ($rot) $src = imagerotate($src, $rot, 0);
        }
        $sw = imagesx($src);
        $sh = imagesy($src);
        $scale = max($w / $sw, $h / $sh);
        $cw = (int) round($w / $scale);
        $ch = (int) round($h / $scale);
        $dst = imagecreatetruecolor($w, $h);
        imagecopyresampled($dst, $src, 0, 0, (int) (($sw - $cw) / 2), (int) (($sh - $ch) / 2), $w, $h, $cw, $ch);
        ob_start();
        imagejpeg($dst, null, 88);
        return (string) ob_get_clean();
    }

    /**
     * Turns an article into what the WordPress templates expect: a clean body plus separate fields.
     * - "TITLE:", "SUBTITLE:" and "By ..." lines typed at the top of the document become fields (not body text);
     * - a heading that repeats the title is dropped (the template prints the title);
     * - leftover Markdown (**bold**, "* " bullets, "# " headings) becomes real formatting;
     * - editor-only classes and empty paragraphs are removed; H1 in the body becomes H2.
     * Pure function (no database / network) so it can be previewed and tested.
     */
    public static function prepare(array $art): array
    {
        $html = Html::fixMarkdown((string) ($art['edited_html'] ?: ($art['raw_html'] ?: '')));
        $subtitle = trim((string) ($art['subtitle'] ?? ''));
        $author = trim((string) ($art['author_name'] ?? ''));
        $role = '';
        $title = trim((string) ($art['title'] ?? ''));
        $norm = fn ($t) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(html_entity_decode(strip_tags((string) $t), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $text = fn ($t) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['**', '__'], '', (string) $t)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        // Look at the first few blocks only: labels and bylines live at the top of a submission.
        $html = trim($html);
        for ($i = 0; $i < 6; $i++) {
            if (!preg_match('/^\s*<(p|h[1-6])\b[^>]*>([\s\S]*?)<\/\1>\s*/u', $html, $m)) break;
            $t = $text($m[2]);
            if ($t === '') { $html = substr($html, strlen($m[0])); continue; }
            if (preg_match('/^(?:title|headline|heading)\s*[:\-–]\s*(.+)$/iu', $t, $x)) {
                if ($title === '') $title = $x[1];
            } elseif (preg_match('/^(?:sub[\s-]?title|sub[\s-]?heading|tagline|strapline)\s*[:\-–]\s*(.+)$/iu', $t, $x)) {
                if ($subtitle === '') $subtitle = $x[1];
            } elseif (preg_match('/^(?:by|written by|author|authored by)\s*[:\-–]?\s+(.{2,200})$/iu', $t, $x) && mb_strlen($t) < 220) {
                $parts = array_map('trim', preg_split('/\s*[,|–—]\s*|\s+-\s+/u', $x[1], 2));
                if ($author === '' || People::sameName($author, $parts[0]) || str_contains($norm($parts[0]), $norm($author)) || str_contains($norm($author), $norm($parts[0]))) {
                    if ($author === '' || mb_strlen($parts[0]) > mb_strlen($author)) $author = $parts[0];
                    $role = $parts[1] ?? '';
                } else {
                    break; // a "By ..." line about someone else: keep it in the text
                }
            } elseif ($title !== '' && self::sameText($norm($t), $norm($title))) {
                // the title (or most of it) repeated as the first line
            } elseif ($i === 0 && ($m[1] === 'h1' || ($m[1] === 'h2' && $title !== '' && min(mb_strlen($norm($t)), mb_strlen($norm($title))) >= 6
                    && (str_contains($norm($title), $norm($t)) || str_contains($norm($t), $norm($title))))) && mb_strlen($t) < 200) {
                // a document heading at the very top (the template already prints the article title)
            } elseif ($subtitle !== '' && $norm($t) === $norm($subtitle)) {
                // the subtitle repeated
            } else {
                break;
            }
            $html = substr($html, strlen($m[0]));
        }

        // Body clean-up for the theme.
        $html = preg_replace('/<h1(\b[^>]*)>([\s\S]*?)<\/h1>/u', '<h2$1>$2</h2>', $html);
        $html = preg_replace_callback('/<(h[2-6])(\b[^>]*)>([\s\S]*?)<\/\1>/u', fn ($m) => "<{$m[1]}{$m[2]}>" . preg_replace('/^\s*<(strong|b)>([\s\S]*)<\/\1>\s*$/u', '$2', str_replace(['**', '__'], '', $m[3])) . "</{$m[1]}>", $html);
        $html = preg_replace('/\sclass="([^"]*)"/u', ' class="$1"', $html);
        $html = preg_replace_callback('/\sclass="([^"]*)"/u', function ($m) {
            $keep = [];
            foreach (preg_split('/\s+/', trim($m[1])) as $c) {
                if (preg_match('/^ql-align-(center|right|justify)$/', $c, $a)) $keep[] = 'has-text-align-' . $a[1];
                elseif (!str_starts_with($c, 'ql-') && $c !== '') $keep[] = $c;
            }
            return $keep ? ' class="' . implode(' ', $keep) . '"' : '';
        }, $html);
        $html = preg_replace('/\s(?:spellcheck|contenteditable|data-(?!file-id)[\w-]+)="[^"]*"/u', '', $html);
        $html = preg_replace('/<p\b[^>]*>(?:\s|&nbsp;|<br\s*\/?>)*<\/p>/u', '', $html);
        $html = preg_replace('/\n{3,}/', "\n\n", trim($html));

        $words = str_word_count(Html::plainText($html));
        $excerpt = trim((string) ($art['summary'] ?? ''));
        if ($excerpt === '' && preg_match('/<p\b[^>]*>([\s\S]*?)<\/p>/u', $html, $m)) {
            $w = preg_split('/\s+/u', $text($m[1]));
            $excerpt = implode(' ', array_slice($w, 0, 40)) . (count($w) > 40 ? '…' : '');
        }
        return [
            'title' => $text($title), 'subtitle' => $text($subtitle), 'author' => $text($author), 'author_role' => $text($role),
            'html' => $html, 'excerpt' => $excerpt, 'words' => $words, 'reading_minutes' => max(1, (int) round($words / 200)),
        ];
    }

    /** Same text, or one contains the other and they are of similar length (an edited/shortened title). */
    private static function sameText(string $a, string $b): bool
    {
        if ($a === $b) return true;
        $la = mb_strlen($a);
        $lb = mb_strlen($b);
        if (min($la, $lb) < 6 || min($la, $lb) / max($la, $lb) < 0.6) return false;
        return str_contains($a, $b) || str_contains($b, $a);
    }

    /** What would be sent, without sending it: used by the dashboard's "Preview for WordPress". */
    public static function preview(int $articleId): array
    {
        $art = self::article($articleId);
        $p = self::prepare($art);
        $p['html'] = preg_replace_callback('/<img\b[^>]*\bdata-file-id="(\d+)"[^>]*>/', fn ($m) => '<img src="/files/' . (int) $m[1] . '" alt="">', $p['html']);
        $p['category'] = $art['wp_category'];
        $p['edition'] = $art['edition_name'];
        $p['batch'] = self::authorBatch($p['author']);
        $p['template'] = $art['section_num'] ? sprintf('single-section-%02d.php (if your theme has it), otherwise single.php', $art['section_num']) : 'single.php';
        $p['changedSinceSent'] = self::changedSinceSent($art);
        return $p;
    }

    private static function article(int $articleId): array
    {
        $art = Db::one('SELECT a.*, ' . self::HASH_SQL . ' AS wp_hash_now, s.wp_category, s.num AS section_num, s.name AS section_name, e.name AS edition_name, e.year AS edition_year FROM articles a
            LEFT JOIN sections s ON s.id = a.section_id JOIN editions e ON e.id = a.edition_id WHERE a.id = ?', [$articleId]);
        if (!$art) throw new AppError('Article not found', 404);
        return $art;
    }

    private static function authorBatch(string $author): string
    {
        if ($author === '') return '';
        try { $p = People::matchName($author); } catch (Throwable $e) { return ''; }
        if (!$p) return '';
        $a = People::norm($author);
        $n = People::norm($p['name']);
        return People::sameName($p['name'], $author) || str_contains($a, $n) || str_contains($n, $a) ? (string) ($p['batch'] ?? '') : '';
    }

    /** SQL for a fingerprint of everything that goes to WordPress (alias "a" = articles). */
    public const HASH_SQL = "SHA1(CONCAT_WS('|', a.title, IFNULL(a.subtitle, ''), IFNULL(a.author_name, ''), IFNULL(a.section_id, ''), IFNULL(a.edited_html, ''), IFNULL(a.raw_html, ''), IFNULL(a.summary, ''), IFNULL(a.featured_file_id, '')))";

    /** True when the article was edited after it was last sent to WordPress (needs "wp_hash_now" from HASH_SQL). */
    public static function changedSinceSent(array $art): bool
    {
        return !empty($art['wp_post_id']) && !empty($art['wp_synced_hash']) && isset($art['wp_hash_now']) && $art['wp_hash_now'] !== $art['wp_synced_hash'];
    }

    /** Drops the link to the WordPress post and uploaded media, so the next send creates a new post. */
    public static function forget(int $articleId): void
    {
        Db::exec('UPDATE articles SET wp_post_id = NULL, wp_link = NULL, wp_site = NULL, wp_synced_hash = NULL, wp_featured_media = NULL, wp_featured_file = NULL WHERE id = ?', [$articleId]);
        Db::exec('UPDATE files SET wp_media_id = NULL, wp_url = NULL WHERE article_id = ?', [$articleId]);
    }

    /** Admin only, Compiled articles only. Always creates or updates a DRAFT. */
    public static function publishDraft(int $articleId, ?int $userId): array
    {
        $art = self::article($articleId);
        if (!in_array($art['status'], ['compiled', 'published'], true)) throw new AppError('Only Compiled articles can be sent to WordPress');
        $cfg = self::cfg();
        @set_time_limit(300);
        // Sent to a different WordPress site before (e.g. staging, now production): start fresh there.
        if ($art['wp_post_id'] && ($art['wp_site'] ?? null) !== null && rtrim((string) $art['wp_site'], '/') !== rtrim($cfg['site'], '/')) {
            self::forget($articleId);
            $art = self::article($articleId);
        }
        $prep = self::prepare($art);
        $content = $prep['html'];

        // 1) Upload every inline image (re-using media already uploaded for this article).
        $ids = array_values(array_unique(Html::imageIdsIn($content)));
        $urls = [];
        foreach ($ids as $id) {
            $f = Db::one('SELECT * FROM files WHERE id = ? AND article_id = ?', [$id, $articleId]);
            if (!$f) continue;
            if ($f['wp_media_id'] && $f['wp_url']) { $urls[$id] = [(int) $f['wp_media_id'], $f['wp_url']]; continue; }
            $media = self::upload($cfg, Storage::read($f['stored_name']), $f['original_name'], $f['mime'], $prep['title']);
            Db::exec('UPDATE files SET wp_media_id = ?, wp_url = ? WHERE id = ?', [$media['id'], $media['source_url'], $id]);
            $urls[$id] = [(int) $media['id'], $media['source_url']];
        }
        $alt = Html::e($prep['title']);
        $body = preg_replace_callback('/<img\b[^>]*\bdata-file-id="(\d+)"[^>]*>/', fn ($m) => isset($urls[(int) $m[1]])
            ? '<img src="' . Html::e($urls[(int) $m[1]][1]) . '" alt="' . $alt . '" class="wp-image-' . $urls[(int) $m[1]][0] . '">' : '', $content);
        // Photos on their own line become WordPress image blocks; a following italic/short line becomes the caption.
        $body = preg_replace('/<p>\s*(<img[^>]+>)\s*<\/p>\s*<p>\s*<em>([^<]{1,200})<\/em>\s*<\/p>/u', '<figure class="wp-block-image aligncenter size-large">$1<figcaption>$2</figcaption></figure>', $body);
        $body = preg_replace('/<p>\s*(<img[^>]+>)\s*<\/p>/u', '<figure class="wp-block-image aligncenter size-large">$1</figure>', $body);
        $body = preg_replace('/<figure[^>]*>\s*<\/figure>/u', '', $body);

        // 2) Featured image: a separate 1200x600 crop so inline photos keep full quality.
        $featured = 0;
        $fid = (int) ($art['featured_file_id'] ?: ($ids[0] ?? 0));
        if ($fid && (int) $art['wp_featured_file'] === $fid && $art['wp_featured_media']) {
            $featured = (int) $art['wp_featured_media'];
        } elseif ($fid) {
            $f = Db::one('SELECT * FROM files WHERE id = ?', [$fid]);
            if ($f) {
                $data = Storage::read($f['stored_name']);
                $name = $f['original_name'];
                $mime = $f['mime'];
                if ($cfg['crop']) {
                    $data = self::cropTo($data, 1200, 600);
                    $name = preg_replace('/\.[^.]+$/', '', $name) . '-1200x600.jpg';
                    $mime = 'image/jpeg';
                }
                $featured = (int) self::upload($cfg, $data, $name, $mime, $prep['title'])['id'];
                Db::exec('UPDATE articles SET wp_featured_media = ?, wp_featured_file = ? WHERE id = ?', [$featured, $fid, $articleId]);
            }
        }

        // 3) Category from the section, edition as tag, the rest as fields the templates read (tml-bridge plugin).
        $meta = [
            '_et_pb_use_builder' => 'off', '_et_pb_page_layout' => $cfg['layout'], '_tml_article_id' => (string) $art['id'],
            '_tml_subtitle' => $prep['subtitle'], '_tml_author' => $prep['author'], '_tml_author_role' => $prep['author_role'],
            '_tml_author_batch' => self::authorBatch($prep['author']), '_tml_edition' => (string) $art['edition_name'],
            '_tml_section' => (string) ($art['section_name'] ?? ''), '_tml_section_num' => $art['section_num'] ? sprintf('%02d', $art['section_num']) : '',
            '_tml_reading_time' => (string) $prep['reading_minutes'],
        ];
        $payload = [
            'title' => $prep['title'] ?: $art['title'],
            'content' => $body,
            'excerpt' => $prep['excerpt'],
            'status' => 'draft',
            'categories' => $art['wp_category'] ? [self::term($cfg, 'categories', $art['wp_category'])] : [],
            'tags' => $art['edition_name'] ? [self::term($cfg, 'tags', $art['edition_name'])] : [],
            'meta' => $meta,
        ];
        if ($featured) $payload['featured_media'] = $featured;

        // 4) Update the existing draft if it still exists; otherwise create a new one.
        $post = null;
        $bridge = true;
        $send = function (string $path, array $data) use ($cfg, &$bridge) {
            try {
                return self::call($cfg, 'POST', $path, $data);
            } catch (WpError $e) {
                if ($e->getCode() !== 400 || stripos($e->getMessage(), 'meta') === false) throw $e;
                $bridge = false; // bridge plugin not installed: send without the extra fields
                unset($data['meta']);
                return self::call($cfg, 'POST', $path, $data);
            }
        };
        if ($art['wp_post_id']) {
            try {
                $existing = self::call($cfg, 'GET', '/posts/' . $art['wp_post_id'] . '?context=edit');
                if ($existing && ($existing['status'] ?? '') !== 'trash') {
                    $post = $send('/posts/' . $art['wp_post_id'], ['status' => in_array($existing['status'], ['publish', 'future', 'pending'], true) ? $existing['status'] : 'draft'] + $payload);
                }
            } catch (WpError $e) {
                if (!in_array($e->getCode(), [404, 410], true)) throw $e;
            }
        }
        if (!$post) $post = $send('/posts', $payload);

        Db::exec("UPDATE articles a SET a.status = 'published', a.wp_post_id = ?, a.wp_link = ?, a.published_at = NOW(), a.wp_synced_at = NOW(), a.wp_synced_hash = ?, a.wp_site = ? WHERE a.id = ?", [$post['id'], $post['link'] ?? null, $art['wp_hash_now'], $cfg['site'], $articleId]);
        Folders::afterStageChange($articleId);
        Activity::log($articleId, (int) $art['edition_id'], $userId, 'wp_draft', "Post {$post['id']} (" . count($ids) . ' images)' . ($bridge ? '' : ' - bridge plugin missing, fields not saved'));
        return ['postId' => $post['id'], 'editUrl' => $cfg['site'] . '/wp-admin/post.php?post=' . $post['id'] . '&action=edit',
            'images' => count($ids), 'bridge' => $bridge, 'author' => $prep['author'], 'subtitle' => $prep['subtitle']];
    }

    /** Sends every Compiled article of an issue, and re-sends drafts changed since they were last sent. */
    public static function publishEdition(int $editionId, ?int $userId): array
    {
        @set_time_limit(900);
        $rows = Db::q('SELECT a.*, ' . self::HASH_SQL . " AS wp_hash_now FROM articles a WHERE a.edition_id = ? AND a.status IN ('compiled', 'published') ORDER BY a.section_id, a.title", [$editionId]);
        $done = []; $failed = []; $skipped = 0;
        foreach ($rows as $a) {
            if ($a['status'] === 'published' && $a['wp_post_id'] && !self::changedSinceSent($a)) { $skipped++; continue; }
            try { $r = self::publishDraft((int) $a['id'], $userId); $done[] = ['title' => $a['title'], 'postId' => $r['postId']]; }
            catch (Throwable $e) { $failed[] = ['title' => $a['title'], 'error' => $e->getMessage()]; }
        }
        return ['sent' => $done, 'failed' => $failed, 'unchanged' => $skipped];
    }

    public static function test(): array
    {
        $me = self::call(self::cfg(), 'GET', '/users/me?context=edit');
        return ['name' => $me['name'] ?? '', 'roles' => $me['roles'] ?? []];
    }
}

final class WpError extends AppError
{
    public ?string $wpCode = null;
    public $wpData = null;
}
