# The Missing Link — Editorial Desk

Editorial dashboard for the alumni magazine, served at **drive.readthemissinglink.net**.
It replaces the Google Drive pipeline: articles, photos and reviewers live in MySQL and on the
server's disk, the AI review runs on Google Gemini, and finished articles go to WordPress as drafts.

It is plain PHP 8.1+ with MySQL, so it runs on ordinary Hostinger shared hosting (no Node.js needed).
All libraries are included in the repository (PHPMailer, smalot/pdfparser, Quill) — no Composer or npm step.

## Library: Year › Issue › folders

An administrator creates each issue under **Library** (year + issue name). Its folder tree is
created automatically, on the server under `STORAGE_DIR/library/<year>/<issue>/`:

```
2026/
  November 2026/
    01. Raw/                 <- files are gathered here
      Section 1 - Currently in Karunya/
      ...
      Section 7 - Like Unlike/
        Kilimanjaro/         <- optional article folder: everything in it = one article
    02. AI Edited/   (same section folders)
    03. With Reviewers/
    04. Compiled/
    05. Final/               <- WordPress draft stage
```

1. **Gather** — editors upload Word, PDF and photos into the Raw section folders (or an article folder inside them).
2. **Process** — turns the gathered files into articles: one per article folder, one per document in a
   section folder (photos go to the only document, or to the document whose name they start with).
   Unmatched photos wait in the folder until they are attached to an article.
3. The pipeline then continues: AI review → reviewers → Compiled → WordPress draft (admin).

Later stage folders are live views of the articles at that stage, and when an article reaches a stage a copy of
its text, photos and original files is written into that stage folder on the server. Nothing is ever moved or deleted.
Any folder can be downloaded as a ZIP. The folder list is set in *Settings → Issue folder structure*
(`Folder name = stage`, one per line); *Sync* on an issue adds folders that are missing.

## People and reviewers

*People* holds everyone involved — reviewers, section owners, contributors and team — with email, batch, LinkedIn and phone.
Admins add people by hand or **Import from Excel** (.xlsx or CSV): sheets named Editors/Reviewers, Team and
Contributors/Authors are read (or any sheet with Name + Email columns; a *Role* column such as "reviewer, team"
overrides the sheet's default), and a Status sheet with a *Section owners* column (plus optional *Reviewer 1* /
*Reviewer 2* columns) sets each section's owners and default reviewers. Re-importing fills in blanks (emails, batch)
and adds roles instead of duplicating people; the same name with or without an initial in the same batch is one person.

*People → Section reviewers* sets, per section, the **owners** (copied on that section's review emails) and the default
**Reviewer 1** and **Reviewer 2**. After an article's AI review those people are added automatically (the author is
skipped). Review emails go to round 1 first; round 2 is emailed automatically when everyone in round 1 approves.
A reviewer who asks for changes can be sent the updated article again with **Resend**. Articles move to Compiled
only when every reviewer in both rounds has approved.

## Workflow

| Stage | What happens | Who |
|---|---|---|
| **Raw** | Article arrives: uploaded file, written in the editor, or sent through the contributor link | Editors, contributors |
| **AI edited** | Gemini copy-edits the text. Photos are swapped for markers before the AI sees the text and put back afterwards | Editors |
| **With reviewers** | Each reviewer gets an email with a link to read the article and approve or request changes. Deadline is **2 days**, a reminder goes out when it passes, and **alumnikarunya@gmail.com is CC'd** on every review email | Editors |
| **Compiled** | Approved articles, ready for the site | Editors |
| **WP draft** | Sent to WordPress as a **draft** with category, edition tag, all photos and a 1200×600 featured image | **Administrators only** |

Accepted files: `.docx .doc .pdf .jpg .jpeg .png .gif .webp .txt .md .rtf .odt` (text is read from
.docx, .pdf, .txt and .md; other documents are stored and can be pasted into the editor).

## Problems from the old app that this design removes

- **Photos deleted after AI editing** — the AI only produces new text. Stored files are write-once; nothing deletes them.
  If the model drops a photo marker, the photo is re-attached and a note is shown.
- **Photos lost when moving Raw → Compiled → Final** — stages are a status on the article; files never move.
- **Only some pictures imported** — every picture in a Word file is extracted, including floating/anchored ones.
- **Drive storage quota / service-account errors** — no Google Drive any more.
- **`**` Markdown showing on the website** — AI output is HTML, with a Markdown clean-up safety net.
- **"Already imported" after deleting a WordPress post** — the draft is updated if it still exists, otherwise recreated.
- **Duplicate small/large photo** — the featured image is a separate 1200×600 crop; inline photos keep full size.
- **Review date 7 days** — now 2 days (Settings → Review workflow).
- **PM2 restart loops / lock-file CI failures** — no long-running process to crash; PHP runs per request and a cron job does the background work.

## Folders on the server

```
~/alumnimag/                          app code (this repository) + .env      <- private
~/alumnimag-storage/                  uploaded files and the issue folders   <- private, back this up
~/domains/readthemissinglink.net/public_html/drive/   web folder: a copy of public/ made by bin/deploy.sh
```

Only `public/` is web-facing. `bin/deploy.sh` copies it into the subdomain's web folder and writes
`app-root.php`, which tells it where the private code lives.

## Install on Hostinger (shared hosting)

1. **Code** — clone the repository to `~/alumnimag` (see the deploy key steps in the project notes) and
   `cp .env.example .env`, then fill in `.env`. The database tables are created automatically.
2. **PHP version** — hPanel → drive.readthemissinglink.net → *PHP Configuration*: choose PHP 8.2 or newer.
   On the same page raise `upload_max_filesize` (e.g. 64M) and `post_max_size` (e.g. 256M) if large uploads fail.
3. **Deploy**
   ```bash
   cd ~/alumnimag && bash bin/deploy.sh
   ```
   It copies the web files, removes Hostinger's `default.php`, and runs `bin/check.php`
   (PHP extensions, `.env` values, database, storage folder). Every line should say `ok`.
4. **Cron job** (reminders after the 2-day deadline, "AI review all" queue) — hPanel → *Advanced → Cron Jobs*,
   every 5 minutes:
   ```
   /usr/bin/php /home/u604557415/alumnimag/bin/cron.php
   ```
   (Use the PHP path shown by `which php` over SSH if different.) Settings → *Server* shows when it last ran.
5. **AI keys** — set `GEMINI_API_KEY` (https://aistudio.google.com/apikey) and/or `GROQ_API_KEY`
   (https://console.groq.com/keys, free tier) in `.env`. Choose the main provider in *Settings → AI review*;
   when it fails (no credit, rate limit), the other one is used automatically if its key is set.
   Groq is text-only (no image generation); its free tier limits tokens per minute, so very long articles may need Gemini.
6. **AI images (optional)** — the ✨ AI image button on an article writes a picture description from the article and
   generates the picture with Cloudflare Workers AI (free daily allowance, FLUX model). In the Cloudflare dashboard open
   *AI → Workers AI → Use REST API*, create the API token and copy the Account ID, then set `CF_ACCOUNT_ID` and
   `CF_API_TOKEN` in `.env`. Pictures are saved with the article's photos and can be inserted or made the featured image.
7. **Gmail** — on alumnikarunya@gmail.com create an App Password (Google Account → Security → App passwords)
   and put it in `SMTP_PASS`.
8. **WordPress** — on an administrator account go to *Users → Profile → Application Passwords*, create one,
   and enter the username and password in *Settings → WordPress*.
   Copy `wordpress/tml-bridge.php` to `wp-content/mu-plugins/` so drafts get the layout settings and the template fields below.

### What goes to WordPress

*Send to WordPress as draft* (one article) or *Send to WordPress* on the issue page (every Compiled article, plus drafts
edited since they were last sent) creates or updates a **draft** — a post already published stays published.
*Preview for WordPress* on an article shows exactly what will be sent.
*Back to Compiled* (admin, on the article or for the whole issue) takes sent articles back, e.g. after a trial on
staging. Tick *Forget the WordPress draft* to make the next send create a new draft instead of updating the old one.
Each article remembers which site it was sent to: after switching Settings › WordPress from staging to production,
the next send creates a new post on production and never overwrites a post there.

- **Body** – the latest edited text, cleaned for the theme: "TITLE:", "SUBTITLE:" and "By …" lines at the top become fields,
  a heading repeating the title is dropped, leftover `**` / `*` / `#` Markdown becomes real formatting, photos become image
  blocks (an italic line under a photo becomes its caption). The text in the dashboard is not changed.
- **Layout** – photos become image blocks; two or more photos in a row become a gallery grid that fills every row;
  the photo used as the featured image is not repeated at the top of the text; the first paragraph becomes the lead
  (drop cap); "Q:"/"A:" paragraphs get interview styling and verse (short lines) poem styling. The dashboard picks the
  page layout from the content — `article`, `photo` (photo story), `interview` or `verse` — and sends it as `_tml_layout`.
- **Featured image** – always exactly 1200 × 600 px (centre crop; tall photos keep the upper part). *Preview for
  WordPress* shows the crop.
- **Author** – the post belongs to a WordPress user with the author's name (found by name, or created as an
  "author" with the batch as bio and the LinkedIn link from People), so Divi's author box shows them, not admin.
- **Divi Builder** (Settings > WordPress, on by default) – the post is built as Divi modules: a text module per run of
  text, an image module per photo, photos that sit together as a row of columns, captions as a small text module.
  It opens with *Edit With Divi* and shows "— Divi" in the post list, like the earlier issues. The classic HTML is kept
  as the post's "old content" for *Use Default Editor*. With the setting off:
- **Photos (classic)** – each photo sits in the text flow at its own size (WordPress's "large" rendition at most,
  never stretched or cropped), centred, captions as classic WordPress captions, side-by-side photos as a wrapping
  row. They can be moved in the Divi editor like any image. Nothing is added between the featured image and the text.
- **Category** = the section (e.g. `03 Business, Entrepreneurship, & Innovation`), **tag** = the issue, **featured image** =
  the chosen photo, **excerpt** = the summary (or the first sentence).
- **Fields** (post meta, needs the bridge plugin): `_tml_subtitle`, `_tml_author`, `_tml_author_role`, `_tml_author_batch`
  (from People), `_tml_edition`, `_tml_section`, `_tml_section_num`, `_tml_reading_time`, `_tml_article_id`.

### Table of contents page

On the issue page, *Table of contents* (admin) lists the issue's Compiled and sent articles by section, numbered
1.1, 1.2 … in the same shape as the site's earlier TOC pages ("Foreword by …", "1. Section", "1.1 Title by Author
(batch)"). The Foreword is an article without a section whose title starts with "Foreword" or "Editorial"; it is
filed under 00 Foreword. Like the site's earlier issues, each post is also filed in the issue's own sub-category
("Vox Populi November, 2026", created if missing), and the TOC headings link to those. Use ↑ ↓ to set the order within a section, then *Create TOC page on WordPress*: it makes
the page `Table Of Contents November-2026` at `/table-of-contents_november-2026/` as a draft (or updates it, also one
made by hand with that address). Entries link to their posts, headings to the section pages; send articles first so
every entry has a link, and update the TOC page again after adding articles. Styling comes from the bridge plugin.

Templates: `wordpress/alumni-extra-child/` is the Extra child theme (v3) — the article page shows subtitle, the real
author (name, role, batch), edition and reading time; section pages show each article's subtitle and author.
Install by replacing the files of the active child theme (keep a copy of the old ones). The plugin also:
- shows the article's author instead of the WordPress account wherever the theme prints the author;
- adds subtitle and byline above the text on themes that do not print them;
- picks `single-section-09.php` (or `single-<category-slug>.php`) from the theme for a section, when such a file exists —
  copy `single.php` to `single-section-NN.php` to give one section its own layout;
- offers `tml_field('subtitle')`, `tml_subtitle()`, `tml_byline()` and `tml_section_color()` for templates.
9. Open https://drive.readthemissinglink.net, sign in with `ADMIN_EMAIL` / `ADMIN_PASSWORD`, add editors under *Users*.

### Updating

```bash
cd ~/alumnimag && git pull && bash bin/deploy.sh
```

## Development

```bash
php tests/run.php                                   # unit tests (no database needed)
ALUMNIMAG_ENV=/path/to/test.env php -S localhost:8080 -t public public/index.php
```

`MAIL_TRANSPORT=log` writes emails to `STORAGE_DIR/tmp/mail.log` instead of sending them;
`GEMINI_BASE_URL` can point at a mock server.


## The public website (no WordPress)

`site/` is the magazine's own website, served straight from this database: Home (current edition), edition table of
contents, section pages, article pages, back issues, contributors, author pages, search and About. Articles show once
they are **Compiled** or sent to WordPress; an issue can be hidden with `UPDATE editions SET site_visible = 0`.
Photos are served at fixed sizes from the private storage folder (`/img/<id>/featured|card|thumb|full`, cached under
`storage/tmp/site-cache`). The issue cover is any photo uploaded to the issue itself (Library > issue > upload, no
article). Pages on a `dev.` or `staging.` host carry `noindex`.

Publish it to a subdomain:

1. hPanel > Domains > Subdomains: create `dev` (folder `domains/dev.readthemissinglink.net/public_html`).
2. `cd ~/alumnimag && git pull && bash bin/deploy-site.sh` (pass another web folder as the first argument to publish
   elsewhere, e.g. the main domain's `public_html` when WordPress is retired).
3. Re-run `bin/deploy-site.sh` after every `git pull`, like `bin/deploy.sh` for the dashboard.
