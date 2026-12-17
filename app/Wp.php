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
            'divi' => ($s['wp_divi'] ?? '1') === '1',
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

    /**
     * The issue's own category under a section, as the site does it: "02 Vox Populi" -> "Vox Populi November, 2026".
     * Found by name under that parent, created if missing. Returns [id, link].
     */
    private static function issueCategory(array $cfg, string $sectionCategory, string $edition): array
    {
        $parent = self::term($cfg, 'categories', $sectionCategory);
        $name = trim(preg_replace('/^\d+\s+/', '', $sectionCategory)) . ' ' . preg_replace('/\s+(\d{4})$/', ', $1', trim($edition));
        $norm = fn ($x) => preg_replace('/\s+/', ' ', mb_strtolower(self::decode($x)));
        foreach ((array) self::call($cfg, 'GET', '/categories?per_page=100&parent=' . $parent) as $t) {
            if ($norm($t['name'] ?? '') === $norm($name)) return [(int) $t['id'], $t['link'] ?? null];
        }
        try {
            $t = self::call($cfg, 'POST', '/categories', ['name' => $name, 'parent' => $parent]);
            return [(int) $t['id'], $t['link'] ?? null];
        } catch (WpError $e) {
            if ($e->wpCode === 'term_exists' && !empty($e->wpData['term_id'])) {
                $t = self::call($cfg, 'GET', '/categories/' . (int) $e->wpData['term_id']);
                return [(int) $t['id'], $t['link'] ?? null];
            }
            throw $e;
        }
    }

    /** Foreword / Editorial articles have no section; on the site they live under "00 Foreword". */
    public static function isForeword(array $art): bool
    {
        return empty($art['section_id']) && preg_match("/^\s*(foreword|editorial|editor'?s? note|from the editor)/i", (string) $art['title']) === 1;
    }

    /**
     * The WordPress user for an article's author (so the post is theirs, not the admin's), found by name or
     * created as an "author" with the batch as bio and the LinkedIn link from People. Returns 0 when not possible.
     */
    public static function authorUser(array $cfg, string $name, string $batch = '', string $role = ''): int
    {
        $name = trim($name);
        if ($name === '') return 0;
        $person = null;
        try { $person = People::matchName($name); } catch (Throwable $e) { $person = null; }
        if ($person && !People::sameName($person['name'], $name)) $person = null;
        if ($person && !empty($person['wp_user_id']) && ($person['wp_site'] ?? '') === $cfg['site']) return (int) $person['wp_user_id'];
        $norm = fn ($x) => People::norm(self::decode((string) $x));
        try {
            $found = self::call($cfg, 'GET', '/users?context=edit&per_page=50&search=' . rawurlencode($name));
        } catch (WpError $e) {
            return 0; // no permission to see users: keep the admin as author
        }
        $id = 0;
        foreach ((array) $found as $u) {
            if ($norm($u['name'] ?? '') === $norm($name) || People::sameName(self::decode((string) ($u['name'] ?? '')), $name)) { $id = (int) $u['id']; break; }
        }
        $desc = trim($batch . ($role !== '' ? ($batch !== '' ? ' · ' : '') . $role : ''));
        if (!$id) {
            $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name)), '-') ?: 'author';
            $email = $person['email'] ?? '';
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $email = $slug . '@alumni.' . preg_replace('#^https?://(www\.)?#', '', $cfg['site']);
            $parts = preg_split('/\s+/', $name);
            $payload = ['username' => $slug, 'name' => $name, 'first_name' => $parts[0], 'last_name' => implode(' ', array_slice($parts, 1)), 'email' => $email,
                'password' => bin2hex(random_bytes(16)), 'roles' => ['author'], 'description' => $desc, 'url' => (string) ($person['linkedin'] ?? '')];
            try {
                $id = (int) self::call($cfg, 'POST', '/users', $payload)['id'];
            } catch (WpError $e) {
                if ($e->wpCode === 'existing_user_login' || $e->wpCode === 'existing_user_email') {
                    $again = self::call($cfg, 'GET', '/users?context=edit&per_page=50&search=' . rawurlencode($e->wpCode === 'existing_user_email' ? $email : $slug));
                    foreach ((array) $again as $u) if (($u['username'] ?? '') === $slug || strcasecmp((string) ($u['email'] ?? ''), $email) === 0) { $id = (int) $u['id']; break; }
                }
                if (!$id) { Activity::log(null, null, null, 'wp_author', "Could not create WordPress user for $name: " . $e->getMessage()); return 0; }
            }
        } elseif ($desc !== '') {
            try { self::call($cfg, 'POST', '/users/' . $id, ['description' => $desc] + (!empty($person['linkedin']) ? ['url' => $person['linkedin']] : [])); } catch (Throwable $e) { /* fine */ }
        }
        if ($person) Db::exec('UPDATE people SET wp_user_id = ?, wp_site = ? WHERE id = ?', [$id, $cfg['site'], $person['id']]);
        return $id;
    }

    /** 4-byte characters (emoji) as HTML entities, as WordPress does for post content; some postmeta tables reject them. */
    public static function encodeEmoji(string $s): string
    {
        return preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', fn ($m) => '&#x' . dechex(mb_ord($m[0], 'UTF-8')) . ';', $s) ?? $s;
    }

    /**
     * Builds the post as Divi Builder modules, as the earlier issues were made: a text module for each run of
     * text, an image module for each photo (shown at its own size, never stretched), photos that sit together
     * as a row of columns, captions as a small text module. The post then opens with "Edit With Divi".
     */
    public static function divi(string $html, string $title = ''): string
    {
        $v = '4.27.9';
        $a = fn ($extra = '') => $extra . ' _builder_version="' . $v . '" _module_preset="default" global_colors_info="{}"';
        $attr = fn ($x) => str_replace(['"', '[', ']'], ['&quot;', '&#91;', '&#93;'], html_entity_decode((string) $x, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = fn ($h) => trim($h) === '' ? '' : '[et_pb_text' . $a() . ']' . trim($h) . '[/et_pb_text]';
        $image = function (string $tag, string $cap = '') use ($a, $attr, $title) {
            preg_match('/\bsrc="([^"]*)"/', $tag, $src);
            $out = '[et_pb_image src="' . $attr($src[1] ?? '') . '" alt="' . $attr($title) . '" title_text="' . $attr($title) . '" align="center"' . $a() . '][/et_pb_image]';
            if ($cap !== '') $out .= '[et_pb_text' . $a(' text_font_size="14px" text_text_color="#666666" text_orientation="center"') . ']<p>' . $cap . '</p>[/et_pb_text]';
            return $out;
        };
        $column = fn ($type, $inner) => '[et_pb_column type="' . $type . '"' . $a() . ']' . $inner . '[/et_pb_column]';
        $row = fn ($structure, $cols) => '[et_pb_row' . ($structure ? ' column_structure="' . $structure . '"' : '') . $a() . ']' . $cols . '[/et_pb_row]';
        $full = fn ($inner) => $row('', $column('4_4', $inner));

        $html = str_replace('<p class="tml-lead">', '<p>', $html);
        $parts = preg_split('/(<figure class="tml-gallery[^"]*">(?:<figure class="wp-block-image[^"]*">.*?<\/figure>)+<\/figure>|<figure class="wp-block-image[^"]*">.*?<\/figure>)/su', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $rows = [];
        foreach ($parts as $part) {
            if (str_starts_with($part, '<figure class="tml-gallery')) {
                preg_match_all('/<figure class="wp-block-image[^"]*">(<img[^>]*>)(?:<figcaption[^>]*>(.*?)<\/figcaption>)?<\/figure>/su', $part, $f, PREG_SET_ORDER);
                $imgs = array_map(fn ($x) => $image($x[1], $x[2] ?? ''), $f);
                if (str_contains($f[0][0] ?? '', 'tml-span')) { $rows[] = $full(array_shift($imgs)); }
                $per = count($imgs) % 3 === 0 ? 3 : 2;
                foreach (array_chunk($imgs, $per) as $chunk) {
                    $n = count($chunk);
                    if ($n === 1) { $rows[] = $full($chunk[0]); continue; }
                    $type = $n === 3 ? '1_3' : '1_2';
                    $rows[] = $row(implode(',', array_fill(0, $n, $type)), implode('', array_map(fn ($i) => $column($type, $i), $chunk)));
                }
            } elseif (str_starts_with($part, '<figure class="wp-block-image')) {
                preg_match('/(<img[^>]*>)(?:<figcaption[^>]*>(.*?)<\/figcaption>)?/su', $part, $m);
                $rows[] = $full($image($m[1], $m[2] ?? ''));
            } elseif (($t = $text($part)) !== '') {
                $rows[] = $full($t);
            }
        }
        return '[et_pb_section fb_built="1"' . $a() . ']' . implode('', $rows) . '[/et_pb_section]';
    }

    /**
     * Turns the layout() markup into what older issues use in Divi: each photo in the text flow at its own size
     * (never stretched or cropped, so nothing looks pixelated), centred, with captions as classic WordPress
     * captions, and side-by-side photos as a wrapping row. Everything is inline-styled so it needs no plugin.
     */
    public static function classicMarkup(string $html): string
    {
        $img = function (string $tag, string $extraStyle = '') {
            preg_match('/\bwidth="(\d+)"/', $tag, $w); preg_match('/\bheight="(\d+)"/', $tag, $h);
            preg_match('/\bwp-image-(\d+)/', $tag, $id);
            $tag = preg_replace('/\s(?:class|style|loading)="[^"]*"/', '', $tag);
            $cls = 'aligncenter size-large' . (isset($id[1]) ? ' wp-image-' . $id[1] : '');
            $style = 'max-width:100%;height:auto;' . ($w ? 'width:' . (int) $w[1] . 'px;' : '') . $extraStyle;
            return preg_replace('/^<img\b/', '<img class="' . $cls . '" style="' . $style . '"', $tag);
        };
        // Galleries -> a wrapping row of photos at their own sizes.
        $html = preg_replace_callback('/<figure class="tml-gallery[^"]*">((?:<figure class="wp-block-image[^"]*">.*?<\/figure>)+)<\/figure>/su', function ($m) use ($img) {
            preg_match_all('/<figure class="wp-block-image[^"]*">(<img[^>]*>)(?:<figcaption[^>]*>(.*?)<\/figcaption>)?<\/figure>/su', $m[1], $f, PREG_SET_ORDER);
            $out = '<div class="tml-row" style="display:flex;flex-wrap:wrap;gap:12px;justify-content:center;align-items:flex-start;margin:0 0 1.5em">';
            foreach ($f as $x) {
                $out .= '<div style="flex:1 1 280px;max-width:100%;text-align:center">' . $img($x[1], 'margin:0 auto;')
                    . (isset($x[2]) && $x[2] !== '' ? '<p class="wp-caption-text" style="font-size:.9em;color:#666;margin:6px 0 0">' . $x[2] . '</p>' : '') . '</div>';
            }
            return $out . '</div>';
        }, $html);
        // Photos with a caption -> classic WordPress caption; without -> a centred paragraph.
        $html = preg_replace_callback('/<figure class="wp-block-image[^"]*">(<img[^>]*>)<figcaption[^>]*>(.*?)<\/figcaption><\/figure>/su', function ($m) use ($img) {
            preg_match('/\bwidth="(\d+)"/', $m[1], $w);
            return '<div class="wp-caption aligncenter" style="max-width:' . ($w ? (int) $w[1] : 1080) . 'px;width:100%;margin:0 auto 1.5em">' . $img($m[1]) . '<p class="wp-caption-text">' . $m[2] . '</p></div>';
        }, $html);
        $html = preg_replace_callback('/<figure class="wp-block-image[^"]*">(<img[^>]*>)<\/figure>/su', fn ($m) => '<p style="text-align:center">' . $img($m[1]) . '</p>', $html);
        // The lead paragraph is a dashboard/site idea; Divi has its own look.
        return str_replace(['<p class="tml-lead">', ' class="wp-block-quote"'], ['<p>', ''], $html);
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
        $y = $sh > $sw ? (int) (($sh - $ch) * 0.3) : (int) (($sh - $ch) / 2); // tall photos: keep the upper part, where faces usually are
        imagecopyresampled($dst, $src, 0, 0, (int) (($sw - $cw) / 2), $y, $w, $h, $cw, $ch);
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
            if ($t === '') {
                if (stripos($m[2], '<img') !== false) break; // a photo: the text starts here
                $html = substr($html, strlen($m[0]));
                continue;
            }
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

    /**
     * Lays the body out for the theme, based on what the article contains:
     * - a photo that only repeats the featured image at the very top is left out (the template shows it big);
     * - each photo becomes an image block; a short italic line right under it becomes its caption;
     * - two or more photos in a row become a gallery grid;
     * - the first real paragraph becomes the lead (larger, with a drop cap in the theme);
     * - "Q:" / "A:" paragraphs are marked for interview styling, verse (many short lines) for poem styling,
     *   quotations in <blockquote> become quote blocks.
     * Returns [html, layout] where layout is article | photo | interview | verse (saved as _tml_layout).
     * $img(id) returns [src, wpMediaId|null] or null to drop the photo.
     */
    public static function layout(string $html, callable $img, string $title, int $featuredFid = 0): array
    {
        $alt = Html::e($title);
        // Several photos in one paragraph: one paragraph per photo.
        $html = preg_replace_callback('/<p>((?:\s*<img\b[^>]*>\s*){2,})<\/p>/u', fn ($m) => preg_replace('/\s*(<img\b[^>]*>)\s*/u', '<p>$1</p>', $m[1]), $html);
        // The featured photo repeated as the first thing in the text.
        if ($featuredFid && preg_match('/^\s*<p>\s*<img\b[^>]*\bdata-file-id="' . $featuredFid . '"[^>]*>\s*<\/p>\s*(?!<p>\s*<em>)/u', $html, $m)) {
            $html = substr($html, strlen($m[0]));
        }
        $photos = 0;
        $html = preg_replace_callback('/<img\b[^>]*\bdata-file-id="(\d+)"[^>]*>/u', function ($m) use ($img, $alt, &$photos) {
            $r = $img((int) $m[1]);
            if (!$r) return '';
            $photos++;
            $dims = !empty($r[2]) && !empty($r[3]) ? ' width="' . (int) $r[2] . '" height="' . (int) $r[3] . '"' : '';
            return '<img src="' . Html::e($r[0]) . '" alt="' . $alt . '"' . $dims . ($r[1] ? ' class="wp-image-' . (int) $r[1] . '"' : '') . ' loading="lazy">';
        }, $html);
        $fig = fn ($imgTag, $cap = '') => '<figure class="wp-block-image size-large">' . $imgTag . ($cap !== '' ? '<figcaption class="wp-element-caption">' . $cap . '</figcaption>' : '') . '</figure>';
        $html = preg_replace_callback('/<p>\s*(<img[^>]+>)\s*<\/p>\s*<p>\s*<em>([^<]{1,220})<\/em>\s*<\/p>/u', fn ($m) => $fig($m[1], $m[2]), $html);
        $html = preg_replace_callback('/<p>\s*(<img[^>]+>)\s*<\/p>/u', fn ($m) => $fig($m[1]), $html);
        $html = preg_replace('/<figure[^>]*>\s*<\/figure>/u', '', $html);
        // Runs of photos -> gallery.
        $html = preg_replace_callback('/(?:<figure class="wp-block-image size-large">(?:(?!<\/figure>).)*<\/figure>\s*){2,}/su', function ($m) {
            preg_match_all('/<figure class="wp-block-image size-large">(?:(?!<\/figure>).)*<\/figure>/su', $m[0], $f);
            $n = count($f[0]);
            // Fill every row: 3 or 2 across; if neither fits, the first photo runs full width above the rest.
            $first = $n % 3 !== 0 && $n % 2 !== 0;
            $rest = $first ? $n - 1 : $n;
            $cols = $rest % 3 === 0 && $rest !== 0 ? 3 : 2;
            if ($first) $f[0][0] = str_replace('<figure class="wp-block-image size-large">', '<figure class="wp-block-image size-large tml-span">', $f[0][0]);
            return '<figure class="tml-gallery columns-' . $cols . '">' . implode('', $f[0]) . '</figure>';
        }, $html);
        // Quotes, interviews, verse.
        $html = preg_replace('/<blockquote>/u', '<blockquote class="wp-block-quote">', $html);
        $qa = 0;
        $html = preg_replace_callback('/<p>\s*(?:<strong>)?\s*(Q|A|Question|Answer)\s*[:.\-–]\s*(?:<\/strong>)?/u', function ($m) use (&$qa) {
            $qa++;
            return '<p class="' . (in_array($m[1], ['Q', 'Question'], true) ? 'tml-q' : 'tml-a') . '"><strong>' . $m[1] . ':</strong> ';
        }, $html);
        $verse = 0;
        $html = preg_replace_callback('/<p>((?:(?!<\/?p\b).)*?)<\/p>/su', function ($m) use (&$verse) {
            $lines = preg_split('/<br\s*\/?>/u', $m[1]);
            if (count($lines) < 3) return $m[0];
            $avg = array_sum(array_map(fn ($l) => mb_strlen(trim(strip_tags($l))), $lines)) / count($lines);
            if ($avg > 60) return $m[0];
            $verse++;
            return '<p class="tml-verse">' . $m[1] . '</p>';
        }, $html);
        // Lead paragraph: the first ordinary paragraph of a reasonable length.
        $html = preg_replace_callback('/<p>((?:(?!<\/p>).){120,}?)<\/p>/su', fn ($m) => '<p class="tml-lead">' . $m[1] . '</p>', $html, 1);

        $words = str_word_count(Html::plainText($html));
        $layout = $qa >= 4 ? 'interview' : ($verse >= 1 && $words < 600 && $verse * 2 >= substr_count($html, '<p') ? 'verse' : ($photos >= 4 && $words <= 60 * $photos ? 'photo' : 'article'));
        if ($layout === 'verse') $html = str_replace('<p class="tml-lead">', '<p>', $html);
        return [trim($html), $layout];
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
        [$p['html'], $p['layout']] = self::layout($p['html'], fn ($id) => ['/files/' . $id, null], $p['title'], (int) ($art['featured_file_id'] ?: (Html::imageIdsIn($p['html'])[0] ?? 0)));
        $p['featured'] = ($fid = (int) ($art['featured_file_id'] ?: (Html::imageIdsIn((string) ($art['edited_html'] ?: $art['raw_html']))[0] ?? 0))) ? '/files/' . $fid . '/featured' : null;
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
        Db::exec('UPDATE articles SET wp_post_id = NULL, wp_link = NULL, wp_site = NULL, wp_synced_hash = NULL, wp_featured_media = NULL, wp_featured_file = NULL, wp_featured_size = NULL WHERE id = ?', [$articleId]);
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
            if ($f['wp_media_id'] && $f['wp_url']) { $urls[$id] = [(int) $f['wp_media_id'], $f['wp_url'], (int) $f['wp_width'], (int) $f['wp_height']]; continue; }
            $media = self::upload($cfg, Storage::read($f['stored_name']), $f['original_name'], $f['mime'], $prep['title']);
            // Use WordPress's "large" rendition (at most 1024 px wide) when the original is bigger; keep the size with it.
            $d = $media['media_details'] ?? [];
            $src = $media['source_url']; $w = (int) ($d['width'] ?? 0); $h = (int) ($d['height'] ?? 0);
            if (!empty($d['sizes']['large']['source_url']) && $w > 1080) { $src = $d['sizes']['large']['source_url']; $w = (int) $d['sizes']['large']['width']; $h = (int) $d['sizes']['large']['height']; }
            Db::exec('UPDATE files SET wp_media_id = ?, wp_url = ?, wp_width = ?, wp_height = ? WHERE id = ?', [$media['id'], $src, $w ?: null, $h ?: null, $id]);
            $urls[$id] = [(int) $media['id'], $src, $w, $h];
        }
        $fid = (int) ($art['featured_file_id'] ?: ($ids[0] ?? 0));
        [$body, $layout] = self::layout($content, fn ($id) => isset($urls[$id]) ? [$urls[$id][1], $urls[$id][0], $urls[$id][2], $urls[$id][3]] : null, $prep['title'], $fid);
        $classic = self::classicMarkup($body);
        $body = $cfg['divi'] ? self::divi($body, $prep['title']) : $classic;

        // 2) Featured image: always exactly 1200 x 600 (a separate crop, so inline photos keep full quality).
        $featured = 0;
        if ($fid && (int) $art['wp_featured_file'] === $fid && ($art['wp_featured_size'] ?? '') === '1200x600' && $art['wp_featured_media']) {
            $featured = (int) $art['wp_featured_media'];
        } elseif ($fid) {
            $f = Db::one('SELECT * FROM files WHERE id = ?', [$fid]);
            if ($f) {
                $data = self::cropTo(Storage::read($f['stored_name']), 1200, 600);
                $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', preg_replace('/\.[^.]+$/', '', $f['original_name'])) . '-featured-1200x600.jpg';
                $featured = (int) self::upload($cfg, $data, $name, 'image/jpeg', $prep['title'])['id'];
                Db::exec("UPDATE articles SET wp_featured_media = ?, wp_featured_file = ?, wp_featured_size = '1200x600' WHERE id = ?", [$featured, $fid, $articleId]);
            }
        }

        // 3) Category from the section, edition as tag, the rest as fields the templates read (tml-bridge plugin).
        $meta = [
            '_et_pb_use_builder' => $cfg['divi'] ? 'on' : 'off', '_et_pb_page_layout' => $cfg['layout'], '_et_pb_built_for_post_type' => 'post',
            '_et_pb_old_content' => $cfg['divi'] ? self::encodeEmoji($classic) : '', '_tml_article_id' => (string) $art['id'],
            '_tml_subtitle' => $prep['subtitle'], '_tml_author' => $prep['author'], '_tml_author_role' => $prep['author_role'],
            '_tml_author_batch' => self::authorBatch($prep['author']), '_tml_edition' => (string) $art['edition_name'],
            '_tml_section' => (string) ($art['section_name'] ?? ''), '_tml_section_num' => $art['section_num'] ? sprintf('%02d', $art['section_num']) : '',
            '_tml_reading_time' => (string) $prep['reading_minutes'], '_tml_layout' => $layout,
        ];
        $meta = array_map(fn ($v) => self::encodeEmoji((string) $v), $meta);
        // Section category plus the issue's own sub-category ("Vox Populi November, 2026"), as the site files posts.
        $sectionCat = $art['wp_category'] ?: (self::isForeword($art) ? '00 Foreword' : null);
        $cats = [];
        if ($sectionCat) {
            $cats[] = self::term($cfg, 'categories', $sectionCat);
            if ($art['edition_name']) $cats[] = self::issueCategory($cfg, $sectionCat, $art['edition_name'])[0];
        }
        $payload = [
            'title' => $prep['title'] ?: $art['title'],
            'content' => $body,
            'excerpt' => $prep['excerpt'],
            'status' => 'draft',
            'categories' => $cats,
            'tags' => $art['edition_name'] ? [self::term($cfg, 'tags', $art['edition_name'])] : [],
            'meta' => $meta,
        ];
        if ($featured) $payload['featured_media'] = $featured;
        $authorId = self::authorUser($cfg, $prep['author'], self::authorBatch($prep['author']), $prep['author_role']);
        if ($authorId) $payload['author'] = $authorId;

        // 4) Update the existing draft if it still exists; otherwise create a new one.
        $post = null;
        $bridge = true;
        $send = function (string $path, array $data) use ($cfg, &$bridge, $art) {
            try {
                return self::call($cfg, 'POST', $path, $data);
            } catch (WpError $e) {
                if ($e->getCode() === 500 && preg_match('/meta value of (\S+) in database/i', $e->getMessage(), $m)) {
                    // WordPress saved the post but could not store one field (e.g. characters its postmeta table rejects).
                    // The post exists now even when we were creating it, so find it and send the rest without that field.
                    unset($data['meta'][$m[1]]);
                    if ($path === '/posts') {
                        foreach (self::call($cfg, 'GET', '/posts?context=edit&status=draft&per_page=10&search=' . rawurlencode($data['title'])) ?: [] as $cand) {
                            if (($cand['meta']['_tml_article_id'] ?? '') === (string) $art['id']) { $path = '/posts/' . $cand['id']; break; }
                        }
                    }
                    return self::call($cfg, 'POST', $path, $data);
                }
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

        // Read the post back: did WordPress keep the fields and the Divi flag? (Silently dropped when the bridge plugin is missing/old.)
        $warning = '';
        try {
            $back = self::call($cfg, 'GET', '/posts/' . $post['id'] . '?context=edit&_fields=meta');
            $meta = $back['meta'] ?? [];
            if (!$bridge || ($meta['_tml_article_id'] ?? '') !== (string) $art['id']) {
                $warning = 'WordPress did not keep the article fields: the TML Bridge plugin is not active on ' . $cfg['site'] . '.';
            } elseif ($cfg['divi'] && ($meta['_et_pb_use_builder'] ?? '') !== 'on') {
                $warning = 'WordPress did not keep the Divi flag: the TML Bridge plugin on ' . $cfg['site'] . ' is older than 2.4.0 (check for an old copy in wp-content/mu-plugins).';
            }
        } catch (WpError $e) { /* verification only */ }
        Db::exec("UPDATE articles a SET a.status = 'published', a.wp_post_id = ?, a.wp_link = ?, a.published_at = NOW(), a.wp_synced_at = NOW(), a.wp_synced_hash = ?, a.wp_site = ? WHERE a.id = ?", [$post['id'], $post['link'] ?? null, $art['wp_hash_now'], $cfg['site'], $articleId]);
        Folders::afterStageChange($articleId);
        Activity::log($articleId, (int) $art['edition_id'], $userId, 'wp_draft', "Post {$post['id']} (" . count($ids) . ' images' . ($cfg['divi'] ? ', Divi' : '') . ')' . ($warning ? ' - ' . $warning : ''));
        return ['postId' => $post['id'], 'editUrl' => $cfg['site'] . '/wp-admin/post.php?post=' . $post['id'] . '&action=edit',
            'images' => count($ids), 'bridge' => $bridge, 'author' => $prep['author'], 'subtitle' => $prep['subtitle'], 'warning' => $warning];
    }

    /** The articles "Send to WordPress" would send: every Compiled one, plus sent drafts edited since. */
    public static function editionQueue(int $editionId): array
    {
        $rows = Db::q('SELECT a.*, ' . self::HASH_SQL . " AS wp_hash_now FROM articles a WHERE a.edition_id = ? AND a.status IN ('compiled', 'published') ORDER BY a.section_id, a.title", [$editionId]);
        $out = []; $unchanged = 0;
        foreach ($rows as $a) {
            if ($a['status'] === 'published' && $a['wp_post_id'] && !self::changedSinceSent($a)) { $unchanged++; continue; }
            $out[] = ['id' => (int) $a['id'], 'title' => $a['title']];
        }
        return ['articles' => $out, 'unchanged' => $unchanged];
    }

    // ---------------------------------------------------------------- Table of contents page

    /**
     * The issue's table of contents: a Foreword (an article without a section whose title starts with
     * Foreword / Editorial / Editor's note) as 0, then each section with its articles, numbered 1.1, 1.2, ...
     * Only articles that are Compiled or already sent to WordPress are listed; the order can be changed (toc_order).
     */
    public static function tocData(int $editionId): array
    {
        $ed = Db::one('SELECT * FROM editions WHERE id = ?', [$editionId]);
        if (!$ed) throw new AppError('Issue not found', 404);
        $rows = Db::q("SELECT a.*, s.num AS section_num, s.name AS section_name, s.wp_category FROM articles a LEFT JOIN sections s ON s.id = a.section_id
            WHERE a.edition_id = ? AND a.status IN ('compiled', 'published') ORDER BY s.num IS NULL, s.num, a.toc_order IS NULL, a.toc_order, a.id", [$editionId]);
        $sections = [];
        $foreword = null;
        foreach ($rows as $a) {
            $prep = self::prepare($a);
            $item = [
                'id' => (int) $a['id'], 'title' => $prep['title'] ?: $a['title'], 'author' => $prep['author'],
                'batch' => self::authorBatch($prep['author']), 'link' => $a['wp_link'], 'sent' => (bool) $a['wp_post_id'],
                'sentHere' => (bool) $a['wp_post_id'] && rtrim((string) ($a['wp_site'] ?? ''), '/') === rtrim((string) Settings::get('wp_url'), '/'),
            ];
            if (!$a['section_id']) {
                if (!$foreword && self::isForeword($a)) { $foreword = $item; continue; }
                $sections['none']['items'][] = $item;
                $sections['none'] += ['num' => null, 'name' => 'No section yet', 'category' => null];
                continue;
            }
            $k = (int) $a['section_num'];
            // Show the name as WordPress shows it ("02 Vox Populi" -> "Vox Populi"), not the dashboard's spelling.
            $label = $a['wp_category'] ? trim(preg_replace('/^\d+\s+/', '', $a['wp_category'])) : $a['section_name'];
            $sections[$k] ??= ['num' => $k, 'name' => $label ?: $a['section_name'], 'category' => $a['wp_category'], 'items' => []];
            $sections[$k]['items'][] = $item;
        }
        return [
            'edition' => $ed['name'], 'title' => 'Table Of Contents ' . str_replace(' ', '-', trim($ed['name'])),
            'slug' => 'table-of-contents_' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($ed['name'])), '-'),
            'foreword' => $foreword, 'sections' => array_values($sections),
            'page' => $ed['wp_toc_page_id'] && rtrim((string) $ed['wp_toc_site'], '/') === rtrim((string) Settings::get('wp_url'), '/') ? ['id' => (int) $ed['wp_toc_page_id'], 'link' => $ed['wp_toc_link']] : null,
        ];
    }

    /** Saves the order (article ids, top to bottom) chosen in the dashboard. */
    public static function saveTocOrder(int $editionId, array $ids): void
    {
        foreach (array_values($ids) as $i => $id) Db::exec('UPDATE articles SET toc_order = ? WHERE id = ? AND edition_id = ?', [$i + 1, (int) $id, $editionId]);
    }

    /**
     * HTML for the page, in the same shape as the site's earlier TOC pages:
     *   Foreword by Name (batch)
     *   1. Section                      (links to the issue's section page, e.g. "Vox Populi November, 2026")
     *      1.1 Title by Author (batch)  (title links to the post)
     */
    public static function tocHtml(array $toc, array $catLinks = []): string
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $a = fn ($text, $href) => $href ? '<a href="' . $e($href) . '">' . $e($text) . '</a>' : $e($text);
        $by = fn ($it) => $it['author'] !== '' ? ' <span class="tml-toc-by">by ' . $e($it['author']) . ($it['batch'] !== '' ? ' <span class="tml-toc-batch">(' . $e($it['batch']) . ')</span>' : '') . '</span>' : '';
        $out = '<div class="tml-toc">';
        if ($toc['foreword']) {
            $f = $toc['foreword'];
            $out .= '<p class="tml-toc-foreword"><span class="tml-toc-title">' . $a('Foreword', $catLinks['00 Foreword'] ?? $f['link']) . '</span>' . $by($f) . '</p>';
        }
        foreach ($toc['sections'] as $s) {
            if ($s['num'] === null || !$s['items']) continue;
            $out .= '<div class="tml-toc-section" data-section="' . sprintf('%02d', $s['num']) . '">'
                . '<p class="tml-toc-heading"><span class="tml-toc-num">' . (int) $s['num'] . '.</span> ' . $a($s['name'], $catLinks[$s['category']] ?? null) . '</p>';
            foreach (array_values($s['items']) as $i => $it) {
                $out .= '<p class="tml-toc-item"><span class="tml-toc-no">' . (int) $s['num'] . '.' . ($i + 1) . '</span> '
                    . '<span class="tml-toc-title">' . $a($it['title'], $it['link']) . '</span>' . $by($it) . '</p>';
            }
            $out .= '</div>';
        }
        return $out . '</div>';
    }

    /** Creates or updates the issue's table-of-contents PAGE on WordPress, as a draft unless it is already published. */
    public static function publishToc(int $editionId, ?int $userId): array
    {
        $cfg = self::cfg();
        $toc = self::tocData($editionId);
        $catLinks = [];
        $cats = array_filter(array_map(fn ($x) => $x['items'] && $x['num'] !== null ? $x['category'] : null, $toc['sections']));
        if ($toc['foreword']) $cats[] = '00 Foreword';
        foreach ($cats as $c) {
            try { $catLinks[$c] = self::issueCategory($cfg, $c, $toc['edition'])[1]; }
            catch (WpError $e) { /* heading without a link */ }
        }
        $payload = ['title' => $toc['title'], 'slug' => $toc['slug'], 'content' => self::tocHtml($toc, $catLinks)];
        $page = null;
        if ($toc['page']) {
            try {
                $old = self::call($cfg, 'GET', '/pages/' . $toc['page']['id'] . '?context=edit');
                if (($old['status'] ?? '') !== 'trash') $page = self::call($cfg, 'POST', '/pages/' . $toc['page']['id'], $payload);
            } catch (WpError $e) {
                if (!in_array($e->getCode(), [404, 410], true)) throw $e;
            }
        }
        if (!$page) {
            // A page with this address may already exist (made by hand): update it rather than making a second one.
            $same = self::call($cfg, 'GET', '/pages?context=edit&status=publish,draft,pending,private&slug=' . rawurlencode($toc['slug']));
            $page = $same ? self::call($cfg, 'POST', '/pages/' . (int) $same[0]['id'], $payload) : self::call($cfg, 'POST', '/pages', $payload + ['status' => 'draft']);
        }
        Db::exec('UPDATE editions SET wp_toc_page_id = ?, wp_toc_site = ?, wp_toc_link = ? WHERE id = ?', [$page['id'], $cfg['site'], $page['link'] ?? null, $editionId]);
        Activity::log(null, $editionId, $userId, 'wp_toc', "Table of contents page {$page['id']}");
        $missing = [];
        foreach ($toc['sections'] as $s) foreach ($s['items'] as $it) if (!$it['sentHere']) $missing[] = $it['title'];
        return ['pageId' => $page['id'], 'status' => $page['status'] ?? 'draft', 'link' => $page['link'] ?? null,
            'editUrl' => $cfg['site'] . '/wp-admin/post.php?post=' . $page['id'] . '&action=edit', 'notLinked' => $missing];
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
        $cfg = self::cfg();
        $me = self::call($cfg, 'GET', '/users/me?context=edit');
        $info = null;
        try { $info = self::call($cfg + ['base' => $cfg['site'] . '/wp-json/tml/v1'], 'GET', '/info'); } catch (WpError $e) { /* bridge missing or old */ }
        return ['name' => $me['name'] ?? '', 'roles' => $me['roles'] ?? [], 'bridge' => $info['bridge'] ?? null, 'divi' => $info['divi'] ?? null, 'theme' => $info['theme'] ?? null, 'bridgeFile' => $info['file'] ?? null];
    }
}

final class WpError extends AppError
{
    public ?string $wpCode = null;
    public $wpData = null;
}
