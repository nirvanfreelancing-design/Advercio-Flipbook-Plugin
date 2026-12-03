# Advercio Flipbook – Architecture

## Layout
```
/advercio-flipbook/            ← the installable plugin (zipped by bin/build-zip.sh)
  advercio-flipbook.php        bootstrap, constants, autoloader
  uninstall.php                optional full data removal
  includes/                    PHP classes, namespace Advercio\Flipbook (WP file naming: class-*.php)
    admin/                     Advercio\Flipbook\Admin  – menus, screens, admin assets
    integrations/              Advercio\Flipbook\Integrations – Gutenberg block, Elementor widget
  templates/                   viewer markup, single-flipbook page, admin screens
  assets/js|css                own code (no build step, vanilla ES2018)
  assets/vendor/pdfjs          pdf.js 4.10.38 (Apache-2.0), .mjs renamed .js for MIME safety
  assets/vendor/page-flip      StPageFlip 2.0.7 (MIT)
/tests                         integration tests (real WP + SQLite), browser tests (Playwright)
/bin                           build/vendor scripts
```

## Data model
* CPT `afb_flipbook` (capability_type afb_flipbook, map_meta_cap). Public share URL `/flipbook/{slug}`.
* Post meta: `_afb_settings` (viewer settings, sanitized against `Settings::schema()`),
  `_afb_document` (storage token + filename), `_afb_meta` (pages, page size, pdf info),
  `_afb_status` (uploaded|processing|ready|error), `_afb_thumbs` (generated thumbnail pages).
* Option `advercio_flipbook_settings` – global defaults + plugin options.
* Table `{prefix}afb_stats` – daily aggregated counters (flipbook_id, stat_date, metric, value).

## Storage
`uploads/advercio-flipbook/private/{token}/` – PDFs + chunk temp files. Denied via .htaccess/web.config,
random 32-hex token dir names (defence for nginx), optional `ADVERCIO_FLIPBOOK_PRIVATE_DIR` constant to
move it outside the web root. PDFs are only delivered through the REST document endpoint after an
access check (status, visibility, password, capability). Supports HTTP Range so pdf.js loads lazily.
`uploads/advercio-flipbook/public/{id}-{token}/` – re-encoded thumbnails (cover + pages), PHP disabled.

## Processing pipeline
1. Browser uploads in 2 MB chunks (`/uploads` init → chunk → complete) – bypasses upload_max_filesize.
2. Server validates: size, `%PDF-` signature, finfo MIME, EOF marker, encryption, active content
   (/JavaScript, /Launch …, configurable), page-count fallback parse. File moved into private storage.
3. Admin browser runs pdf.js (same engine as the viewer) to extract metadata/outline/page size and
   renders cover + page thumbnails progressively, uploading each via REST. Server re-encodes every
   image (WP image editor) – never stores client bytes as-is. Interrupted processing resumes
   from the missing pages ("Resume processing").
4. Viewer never needs thumbnails; they are an enhancement (library, thumbnail strip).

## Viewer (assets/js/viewer.js)
One adaptive engine, no UA sniffing. ResizeObserver on the root → `Layout.compute()` takes available
width/height, page aspect ratio, fit mode, zoom and layout preference and returns single/double mode +
page size. Double is chosen when each page keeps ≥ 72 % of the single-page size and ≥ 260 px wide.
Height `auto` derives from width (clamped to viewport). Resize work is rAF-debounced, ignores <2px
changes and has an oscillation guard (scrollbar feedback loops). Pages are lazy: only the current
spread ±2 have canvases; far canvases are released. Canvases are re-rendered only if the display size
grows > 20 % past the rendered resolution. StPageFlip runs in "stretch" mode inside a box we size
explicitly; we flip its orientation by mutating its settings – no re-instantiation, no PDF reload.
Full screen width (`width_mode: full`, 1.1.3): the root gets `alignfull` (block themes release it from
constrained layouts) and `breakout()` sets `width: 100vw-equivalent` plus a negative left margin measured
from the parent's content box in document coordinates (`!important`, since themes centre content with
`!important` margins). It reruns on window resize, fullscreen changes and a ResizeObserver on the parent;
it never reads the viewer's own size, so it cannot loop. Container fit becomes width fit unless the
visitor picks a fit.

## Categories (includes/class-categories.php, 1.2.0)
The core `category` taxonomy is attached to the flipbook CPT. `post_type_link` builds `/<category path>/<post_name>/`
from the main category (lowest term ID, `post_link_category` filter — same rule as `%category%`). No rewrite
rules are added: a `request` filter resolves two-or-more-segment paths whose head is a category path and whose
tail is a flipbook in that category, unless WordPress already matched an existing page/post/attachment.
`template_redirect` 301s every other address of a published flipbook to its permalink. `pre_get_posts` adds the
CPT to main category queries (minus logged-in-only flipbooks for visitors). The cover thumbnail is copied into
the Media Library once (hash-checked) and set as featured image unless the user set their own.

## Security
Capabilities on every REST route + `map_meta_cap` per post; nonces for cookie auth (never as
authorization); `sanitize_*`/schema validation server-side; escaping in templates; `$wpdb->prepare`;
realpath containment for every file operation; images re-encoded; PDFs never in public URLs.

## Tooling & tests
- `tests/js` – node:test unit tests for the Layout engine (exported via `module.exports` when `document` is undefined).
- `tests/integration/run.php` – security/integration suite run with `wp eval-file` against a live site (uses real HTTP for delivery, nonce and multipart tests).
- `tests/browser` – Playwright: responsive matrix and admin end-to-end.
- `bin/vendor.sh` copies pdf.js/StPageFlip from node_modules; `bin/build-zip.sh` stages `advercio-flipbook/` (no tests/dev files), lints PHP and writes `dist/advercio-flipbook.zip`.
- `includes/class-updater.php` – answers WordPress' `update_plugins_github.com` filter from the latest GitHub release (asset URL pinned to this repo, 6 h cache); `.github/workflows/release.yml` builds and publishes releases from `main`.
