# Test Report

Updated for 1.2.0. All results below were produced by actually running the listed commands in the build environment on 2026-12-03. Nothing is reported as passed without execution.

**Environment:** WordPress 6.8.3, PHP 8.3.6, SQLite Database Integration 3.1.3 (MySQL 8.0 emulation), PHP built-in web server, Chromium via Playwright 1.63, Node 22.

| Check | Command | Result |
|---|---|---|
| PHP syntax | `php -l` on all 27 PHP files | ✅ 0 errors |
| WordPress Coding Standards | `phpcs` (WPCS 3.1: WordPress-Extra + WordPress-Docs, `phpcs.xml.dist`) | ✅ 0 errors, 0 warnings |
| Static analysis | `phpstan analyse` level 5 + WordPress stubs (`phpstan.neon.dist`) | ✅ No errors |
| JavaScript lint | `eslint` (`eslint.config.js`) on admin/viewer/block JS and tests | ✅ 0 problems |
| JS unit tests | `npm run test:unit` (layout engine) | ✅ 11 / 11 passed |
| Integration + security | `wp eval-file tests/integration/run.php <url> tests/fixtures` | ✅ 76 / 76 passed |
| Responsive matrix | `node tests/browser/responsive.test.js <matrix-page>` | ✅ 385 / 385 passed |
| ZIP install (clean site) | `wp plugin install dist/advercio-flipbook.zip --activate` | ✅ installed and activated, table/caps/CPT/cron/storage created |
| End-to-end on clean install | `node tests/browser/admin-e2e.test.js <url> tests/fixtures/landscape.pdf` | ✅ 10 / 10 passed |
| Elementor widget (stubbed Elementor API) | `wp eval-file tests/integration/elementor.php <id>` | ✅ 19 / 19 passed |
| Editor re-render clean-up | `node tests/browser/rerender.test.js <page>` | ✅ 2 / 2 passed (5 re-renders → 1 live viewer) |
| Updater checks | `wp eval-file tests/integration/updater.php` | ✅ 12 / 12 passed |
| Real update via WordPress updater | 1.1.0 installed from ZIP, mocked GitHub release 1.1.1 (`tests/integration/updater-mock.php`), `wp plugin update` | ✅ updated to 1.1.1, still active, flipbooks kept, upgrade routine ran; E2E 10 / 10 afterwards |
| Plugins screen | Playwright | ✅ "Check for updates" link and auto-update toggle shown; link without nonce → 403 |
| 1.1.1 layout fixes | `node tests/browser/layout-fixes.test.js <share-url> <post-url>` with `tests/integration/theme-overlay-mock.php` (a fake theme header + floating buttons) | ✅ 15 / 15 passed; the same test on 1.1.0 fails 6 checks (share page covered, fit-width embed scrolling/cut off, cover off-centre) |
| Original file name on download | E2E upload of `अवध प्रहरी 01-15 दिसम्बर 2026 (1).pdf` | ✅ 12 / 12; title and downloaded file name match the upload (browser run with a UTF-8 locale, as on any real device) |
| 1.1.2 phones and sharpness | `node tests/browser/mobile.test.js <url>` (360×740 @3x, 412×915 @2.6x, landscape; flipbook set to Two-page spread + Fit height) | ✅ 17 / 17; the same test on 1.1.1 fails 8 checks (page 534 px past the screen edge, text below screen density) |
| 1.1.3 full screen width | `node tests/browser/fullwidth.test.js <post-url>` (post with `[advercio_flipbook id="18" width="full"]` in Twenty Twenty-Five; 1440, 820 and 390 px windows, window resize, fullscreen and back, plus a narrow centred column) | ✅ 26 / 26: edge to edge, pages fill ≥ 90 % of the width, no sideways page scroll, no inner scrollbars, stable layout, no JS errors. All suites above re-run on 1.1.3 with the same results (responsive 385, layout fixes 15, mobile 17 ×2, E2E 12, re-render 2, integration 76, Elementor 19, updater 12) |
| 1.2.0 categories (server) | `wp eval-file tests/integration/categories.php <url> <flipbook-with-cover>` under `/%postname%/` | ✅ 38 / 38: anonymous 401, subscriber 403, flipbook editor without "assign categories" 403, unknown/tag/malformed IDs 400; cover becomes a media-library featured image once (user-chosen image kept); `/category/name/` link opens (Hindi category too); old `/flipbook/` and `?afb_flipbook=` links 301 (query args kept); other ticked category 301; wrong/unknown category or flipbook 404; listed on its category page with cover, not on others; logged-in-only and draft flipbooks hidden; settings off/`/flipbook/` mode honoured; generated image deleted with the flipbook |
| 1.2.0 permalink styles | curl against `/%category%/%postname%/`, `/%year%/%monthnum%/%postname%/`, `/archives/%post_id%`, `/%postname%/` | ✅ category link opens the flipbook, old link redirects, normal posts, pages and category pages unchanged in all four |
| 1.2.0 categories (admin) | `node tests/browser/categories-admin.test.js <url> <id>` | ✅ 9 / 9: picker lists categories (incl. Hindi, hierarchy), save changes the share link, link opens, selection persists, untick → `/flipbook/`, settings defaults, no JS errors. All earlier suites re-run on 1.2.0 with pretty permalinks: responsive 385, re-render 2, layout fixes 15, mobile 17 ×2, full width 26, E2E 12, integration 76, Elementor 19, updater 12, unit 11 |
| Uninstall with "delete data" | `wp plugin deactivate advercio-flipbook --uninstall` | ✅ storage, option, table and capabilities removed; site pages kept |

## Integration & security suite (76 assertions)
- **Authorization** – anonymous requests to `/flipbooks`, `/uploads`, `/settings`, `/stats` → 401; subscriber and author without granted access → 403; editor can list flipbooks but cannot read or change plugin settings (403).
- **Upload validation** – valid PDF accepted; PDF with `/JavaScript` rejected; HTML/PDF polyglot rejected at first chunk; PHP renamed `.pdf` rejected; truncated PDF rejected; non-`.pdf` name, oversize declaration, out-of-order chunk (409) and over-length chunk rejected; another user's upload session is 404; aborted and rejected uploads leave no temp files.
- **Object-level authorization** – author with "own" access can create, cannot edit or delete an editor's flipbook, lists only own flipbooks, cannot read stats of others' flipbooks; unknown ID 404.
- **Input sanitisation / XSS** – invalid enum rejected; malicious colour replaced; `javascript:` URL stripped; numbers clamped; `<script>` and `onload=` never reach the markup; private storage token never in HTML or REST payloads.
- **Storage containment** – files stored with random names under private storage; `../` rejected; recursive delete refuses outside paths and the storage root.
- **Document delivery (HTTP)** – real PDF bytes with `nosniff`; Range → 206 with exact length; unsatisfiable range → 416; unknown → 404; drafts, password-protected and logged-in-only PDFs hidden from visitors (404) and served to authorised users; download URL refused when download is disabled; protection files contain `Require all denied` and `php_flag engine off`.
- **CSRF / nonce** – logged-in cookie without nonce is unauthenticated; cookie + nonce authenticated; a valid nonce does **not** grant missing capabilities (403).
- **Thumbnails** – PHP disguised as JPEG rejected; valid image accepted, re-encoded (no `<?php` survives) and resized; page beyond count rejected; author cannot upload to others' flipbooks.
- **Analytics** – view tracked once then throttled; unknown event rejected; drafts not trackable.
- **Replace & delete** – new document stored, old PDF deleted, thumbnails reset; delete removes post, PDF and thumbnails.
- **Large files** – the 155 MB `big.pdf` fixture validates with < 16 MB memory growth (streaming scan). This fixture is generated with `python3 tests/fixtures/generate.py --big` and is not committed; without it these 2 assertions are skipped.

## Responsive matrix (385 assertions)
Page with 9 embeds: full-width portrait A4, landscape and square PDFs; Gutenberg 50/50 column; Elementor-style 25 % flex column; fixed 240 px column; fixed 500 px height; `height="400px" fit="width"`; Gutenberg block at 60vh.
Viewports: 1440×900, 1280×720, 820×1180, 1180×820, 390×844, 844×390, 320×640.
Per viewport and embed: loads; stays inside its container; page aspect ratio preserved (< 2 % error); pages rendered; book fits the stage in Container fit; auto height ≤ viewport height. Per viewport: no horizontal page overflow; layout unchanged over 1.5 s (no ResizeObserver loop); rotate/resize keeps the **same loaded PDF object** (no reload); fullscreen fills the viewport with the book inside; no JS errors.
Observed layout choice (D = double, S = single, width in px) e.g. desktop `D645 S645 S645 S298 S161 S240 D645 D645 D645`, mobile portrait all single, mobile landscape portrait PDFs double.

## Manual / exploratory checks performed (screenshots reviewed)
- Admin: dashboard, library, create (upload + processing), editor (light/dark, desktop/tablet/mobile frames), analytics, settings.
- Viewer: navigation, internal and external PDF links, search (term on pages 6–7 found and highlighted), thumbnails, table of contents, zoom/pan, "More" overflow menu, fullscreen.
- 300-page PDF: 300 thumbnails generated. 155 MB / 120-page image PDF: uploaded in chunks past a 2 MB `upload_max_filesize`, processed in ~11 s using HTTP range requests (34 requests, no full download).

## Not tested here
- Live Elementor editor (WordPress.org downloads blocked in the build environment; widget tested against a stub of Elementor's API).
- Downloading a real release from GitHub (the sandbox cannot reach github.com release downloads; the download step was mocked, the install/upgrade step was real).
- Real nginx / Apache servers (tested with PHP's built-in server; protection files content verified).
- Real iOS/Android devices (tested with Chromium device emulation and touch-size viewports); Firefox/Safari engines.

## Re-running
```
npm ci && npm run vendor
node --test tests/js/*.test.js
composer install && vendor/bin/phpcs && vendor/bin/phpstan analyse
npx eslint advercio-flipbook/assets/js
wp eval-file tests/integration/run.php http://your-site tests/fixtures   # needs users admin/editor/author/sub (see file header)
node tests/browser/responsive.test.js "http://your-site/?page_id=N"
node tests/browser/admin-e2e.test.js http://your-site tests/fixtures/portrait-a4.pdf
```
