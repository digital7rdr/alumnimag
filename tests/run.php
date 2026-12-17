<?php
// Unit tests that need no database:  php tests/run.php
declare(strict_types=1);

putenv('ALUMNIMAG_ENV=/dev/null');
require dirname(__DIR__) . '/app/bootstrap.php';

$fails = 0;
function t(string $name, bool $ok): void
{
    global $fails;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) $fails++;
}

// .env parsing
$env = Config::parse("A=1\nB=\"two words\"\nC='x#y'\nD=val # comment\n# skip\nexport E=5\nF=\"a#b\"\n");
t('.env values, quotes and comments', $env === ['A' => '1', 'B' => 'two words', 'C' => 'x#y', 'D' => 'val', 'E' => '5', 'F' => 'a#b']);

// Markdown clean-up
t('bold paragraph becomes a heading', Html::fixMarkdown('<p>**Big idea**</p>') === '<h3>Big idea</h3>');
t('bullet paragraphs become a list', Html::fixMarkdown('<p>* one</p><p>* two</p>') === '<ul><li>one</li><li>two</li></ul>');
t('bullet lines become a list', Html::fixMarkdown('<p>* one<br>* two</p>') === '<ul><li>one</li><li>two</li></ul>');
t('inline bold and italic', Html::fixMarkdown('<p>a **b** and *c*</p>') === '<p>a <strong>b</strong> and <em>c</em></p>');

// WordPress preparation (fields pulled out of the text, clean body)
$p = Wp::prepare(['title' => 'Kilimanjaro', 'subtitle' => '', 'author_name' => '', 'summary' => '', 'raw_html' => '', 'edited_html' =>
    '<p><strong>Kilimanjaro</strong></p><p>Sub-title – Seven days to the roof of Africa</p><p>Author: Regi Thomas</p><p>We started at dawn.</p>']);
t('WP: repeated title, sub-title and Author: lines become fields', $p['subtitle'] === 'Seven days to the roof of Africa' && $p['author'] === 'Regi Thomas' && $p['html'] === '<p>We started at dawn.</p>');
$p = Wp::prepare(['title' => 'Food notes', 'subtitle' => 'Set by editor', 'author_name' => 'Asha', 'summary' => 'S', 'raw_html' => '', 'edited_html' =>
    '<p>By the river we cooked fish.</p><p>More.</p>']);
t('WP: ordinary first sentence starting with "By" is kept', str_starts_with($p['html'], '<p>By the river') && $p['author'] === 'Asha' && $p['subtitle'] === 'Set by editor' && $p['excerpt'] === 'S');
$p = Wp::prepare(['title' => 'The A.S.K. Model of Leadership', 'subtitle' => '', 'author_name' => '', 'summary' => '', 'raw_html' => '', 'edited_html' => '<h2>The A.S.K. Model</h2><p>SUBTITLE: People</p><p>Text</p>']);
t('WP: top heading kept from an older title is dropped after the title is edited', $p['html'] === '<p>Text</p>' && $p['subtitle'] === 'People');
$p = Wp::prepare(['title' => 'X', 'subtitle' => '', 'author_name' => '', 'summary' => '', 'raw_html' => '', 'edited_html' => '<p>SUBTITLE: S</p><p><img data-file-id="3"></p><p><img data-file-id="4"></p>']);
t('WP: photos at the very top are kept', substr_count($p['html'], 'data-file-id') === 2 && $p['subtitle'] === 'S');
$p = Wp::prepare(['title' => 'X', 'subtitle' => '', 'author_name' => 'Asha Paul', 'summary' => '', 'raw_html' => '', 'edited_html' => '<p>By John Mathew</p><p>Text</p>']);
t('WP: byline naming a different person is left in the text', str_starts_with($p['html'], '<p>By John Mathew</p>') && $p['author'] === 'Asha Paul');
$p = Wp::prepare(['title' => 'X', 'subtitle' => '', 'author_name' => '', 'summary' => '', 'raw_html' => '<p>Just text with **bold**.</p>', 'edited_html' => '']);
t('WP: raw text used when there is no edited text; excerpt from first paragraph', $p['html'] === '<p>Just text with <strong>bold</strong>.</p>' && $p['excerpt'] === 'Just text with bold.');

// WordPress layout: photos, galleries, lead, interview, verse
$img = fn ($id) => ["https://x.test/$id.jpg", 100 + $id];
[$h, $l] = Wp::layout('<p><img src="/files/5" data-file-id="5"></p><p>' . str_repeat('Long opening sentence here. ', 8) . '</p><p><img src="/files/6" data-file-id="6"></p><p><em>The team</em></p><p>Next.</p><p><img data-file-id="7"><img data-file-id="8"></p>', $img, 'T', 5);
t('WP layout: featured photo not repeated at the top', !str_contains($h, '5.jpg'));
t('WP layout: photo + italic line becomes figure with caption', str_contains($h, '<figure class="wp-block-image size-large"><img src="https://x.test/6.jpg" alt="T" class="wp-image-106" loading="lazy"><figcaption class="wp-element-caption">The team</figcaption></figure>'));
t('WP layout: two photos together become a 2-column gallery', str_contains($h, '<figure class="tml-gallery columns-2"><figure class="wp-block-image size-large"><img src="https://x.test/7.jpg"'));
t('WP layout: first long paragraph is the lead', str_contains($h, '<p class="tml-lead">Long opening') && substr_count($h, 'tml-lead') === 1 && $l === 'article');
[$h, $l] = Wp::layout('<p>Q: How did it start?</p><p>A: By chance.</p><p><strong>Q:</strong> And then?</p><p>A: We grew.</p>', $img, 'T');
t('WP layout: Q/A paragraphs give the interview layout', $l === 'interview' && substr_count($h, 'class="tml-q"') === 2 && substr_count($h, 'class="tml-a"') === 2);
[$h, $l] = Wp::layout('<p>The rain falls soft<br>on the old chapel roof<br>we sang there once<br>and the hills replied</p><p>Morning comes<br>the bells again<br>and we are home</p>', $img, 'T');
t('WP layout: short lines become verse', $l === 'verse' && substr_count($h, 'tml-verse') === 2 && !str_contains($h, 'tml-lead'));
[$h, $l] = Wp::layout(str_repeat('<p><img data-file-id="9"></p>', 5) . '<p>A few words.</p>', $img, 'T');
t('WP layout: many photos and little text give the photo layout; 5 photos = 1 wide + 2 x 2', $l === 'photo' && str_contains($h, 'columns-2') && substr_count($h, 'tml-span') === 1);
$c = Wp::cropTo((function () { $i = imagecreatetruecolor(500, 900); ob_start(); imagejpeg($i); return ob_get_clean(); })(), 1200, 600);
$sz = getimagesizefromstring($c);
t('WP featured image is exactly 1200 x 600 (even from a small portrait photo)', $sz[0] === 1200 && $sz[1] === 600);

// Classic (Divi) markup: photos at their own size, never stretched; captions classic; galleries a wrapping row
$img = fn ($id) => ["https://x.test/$id.jpg", 100 + $id, 640, 480];
[$h] = Wp::layout('<p>Intro text that is long enough to be the lead paragraph of this article, really.</p><p><img data-file-id="6"></p><p><em>Cap</em></p><p>Between.</p><p><img data-file-id="7"></p><p>More.</p><p><img data-file-id="8"><img data-file-id="9"></p>', $img, 'T');
$c = Wp::classicMarkup($h);
t('WP classic: lone photo is a centred paragraph at natural width', str_contains($c, '<p style="text-align:center"><img class="aligncenter size-large wp-image-107" style="max-width:100%;height:auto;width:640px;" src="https://x.test/7.jpg" alt="T" width="640" height="480"></p>'));
t('WP classic: caption becomes a classic WordPress caption', str_contains($c, '<div class="wp-caption aligncenter" style="max-width:640px;') && str_contains($c, '<p class="wp-caption-text">Cap</p>'));
t('WP classic: two photos together become a wrapping row, not a cropped grid', str_contains($c, 'class="tml-row"') && !str_contains($c, 'tml-gallery') && substr_count($c, 'flex:1 1 280px') === 2);
t('WP classic: no lead class, no block figures left', !str_contains($c, 'tml-lead') && !str_contains($c, '<figure'));

// Photo tokens: the AI can never lose a photo
$tok = Html::imagesToTokens('<p>x</p><p>' . Html::imgTag(5) . '</p><figure>' . Html::imgTag(7) . '<figcaption>c</figcaption></figure>');
t('photos become tokens', count(array_intersect($tok['ids'], [5, 7])) === 2 && str_contains($tok['html'], '[[IMG:5]]') && str_contains($tok['html'], '<p>[[IMG:7]]</p>'));
$back = Html::tokensToImages('<p>edited</p><p>[[IMG:5]]</p>', [5, 7]);
t('dropped photo is re-attached', $back['restored'] === [7] && substr_count($back['html'], 'data-file-id') === 2);
t('editor img links restored', Html::normalizeImgs('<img src="https://drive.x/files/12">') === Html::imgTag(12));

// Sanitiser
t('scripts and handlers removed', Html::clean('<p onclick="x()">Hi<script>alert(1)</script></p>') === '<p>Hi</p>');
t('b/i renamed, unknown tags unwrapped', Html::clean('<div><b>B</b> <i>I</i> <font>F</font></div>') === '<strong>B</strong> <em>I</em> F');
t('javascript: links removed', Html::clean('<a href="javascript:alert(1)">x</a>') === '<a>x</a>');
t('photo kept with data-file-id', Html::clean(Html::imgTag(3)) === Html::imgTag(3));
t('unicode kept', Html::clean('<p>Café – “quotes” ₹</p>') === '<p>Café – “quotes” ₹</p>');
t('plain text', Html::textToHtml("a\nb\n\nc <d>") === "<p>a<br>b</p>\n<p>c &lt;d&gt;</p>");

// Folder template and names
t('folder template', Folders::parseTemplate("01. Raw = raw\n# c\n05. Final = final\nAdverts") === [
    ['name' => '01. Raw', 'stage' => 'raw'], ['name' => '05. Final', 'stage' => 'published'], ['name' => 'Adverts', 'stage' => null]]);
try { Folders::parseTemplate('X = rough'); t('unknown stage refused', false); } catch (AppError $e) { t('unknown stage refused', true); }
t('safe folder names', Storage::fsName('../../etc/passwd') === 'etc-passwd' && Storage::fsName('a/b:c*d?') === 'a-b-c-d' && Storage::fsName('  ') === 'untitled');
t('section folder name keeps &', Storage::fsName('Section 9 - Light & Colour') === 'Section 9 - Light & Colour');

// Word conversion (built in memory)
$zipFile = tempnam(sys_get_temp_dir(), 'tst');
$z = new ZipArchive();
$z->open($zipFile, ZipArchive::OVERWRITE);
$W = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"';
$z->addFromString('word/document.xml', "<w:document $W><w:body>"
    . '<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Title here</w:t></w:r></w:p>'
    . '<w:p><w:r><w:rPr><w:b/></w:rPr><w:t xml:space="preserve">Bold </w:t></w:r><w:r><w:t>text</w:t></w:r></w:p>'
    . '<w:p><w:r><w:t>Anchored photo:</w:t></w:r><w:r><w:drawing><wp:anchor><a:graphic><a:graphicData><a:blip r:embed="rId5"/></a:graphicData></a:graphic></wp:anchor></w:drawing></w:r></w:p>'
    . '</w:body></w:document>');
$z->addFromString('word/_rels/document.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId5" Type="image" Target="media/image1.png"/></Relationships>');
$z->addFromString('word/media/image1.png', 'PNG1');
$z->addFromString('word/media/image2.jpeg', 'JPG2');
$z->addFromString('word/media/image3.emf', 'EMF3');
$z->close();
$saved = [];
$r = Docx::convert((string) file_get_contents($zipFile), function ($bytes, $name) use (&$saved) {
    if (str_ends_with($name, '.emf')) return null;
    $saved[] = $name;
    return 100 + count($saved);
});
@unlink($zipFile);
t("Word: heading and bold", str_contains($r['html'], '<h2>Title here</h2>') && str_contains($r['html'], '<p><strong>Bold </strong>text</p>'));
t('Word: anchored photo stays after its paragraph', str_contains($r['html'], "<p>Anchored photo:</p>\n<p>" . Html::imgTag(101) . '</p>'));
t('Word: unreferenced photo added at end, EMF kept aside', $r['extra'] === 1 && $r['skipped'] === 1 && str_ends_with($r['html'], Html::imgTag(102) . '</p>'));

echo $fails ? "\n$fails test(s) failed\n" : "\nAll tests passed\n";
exit($fails ? 1 : 0);
