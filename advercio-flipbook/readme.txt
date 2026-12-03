=== Advercio Flipbook ===
Contributors: advercio
Tags: flipbook, pdf, magazine, catalog, page flip
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn PDFs into realistic, responsive page-flip flipbooks. Self-hosted, secure, adaptive on every screen.

== Description ==

Advercio Flipbook converts PDF documents into interactive flipbooks with realistic 3D page turns – entirely on your own server, with no external conversion service.

* **One adaptive viewer** – measures the space it really has (ResizeObserver) and chooses single or two-page layout, page size and toolbar layout automatically. Works in narrow Elementor columns, Gutenberg containers, sidebars and fullscreen.
* **Fit modes** – fit container, fit width, fit height and actual size, plus zoom and pinch-zoom.
* **Reader tools** – page slider with previews, thumbnails, table of contents, full-text search, keyboard navigation, touch swipe, clickable PDF links, fullscreen, share, download, print and optional page-flip sound.
* **Fast with large PDFs** – chunked uploads beyond the PHP upload limit, HTTP range streaming, lazy page rendering and memory-aware canvas budgets.
* **Premium dashboard** – library with covers, drag-and-drop uploads, live customization editor with desktop/tablet/mobile previews, analytics and settings.
* **Secure by design** – private PDF storage, access-checked delivery, file-signature and MIME checks, active-content rejection, capability checks on every REST route, re-encoded thumbnails.
* **Embed anywhere** – `[advercio_flipbook id="123"]` shortcode, Gutenberg block, Elementor widget (optional) and full-screen share pages.

== Installation ==

1. WordPress Admin → Plugins → Add New Plugin → Upload Plugin, choose `advercio-flipbook.zip`, Install, Activate.
2. Open **Flipbooks → Create**, drop a PDF and keep the tab open while pages are processed.
3. Customize it, then embed it with the shortcode, the "Advercio Flipbook" block or the Elementor widget.

== Frequently Asked Questions ==

= Is my PDF protected? =
PDFs are stored outside public URLs and delivered only after an access check (status, password, "logged-in users only"). Anyone who can view a flipbook necessarily receives the PDF data in their browser, so this is access control, not DRM.

= My server uses nginx =
`.htaccess` rules are ignored by nginx. Storage folders use unguessable random names, but for full protection add `location ^~ /wp-content/uploads/advercio-flipbook/private/ { deny all; }` or define `ADVERCIO_FLIPBOOK_PRIVATE_DIR` in wp-config.php to a folder outside the web root.

== Changelog ==

= 1.2.0 =
* New: WordPress categories for flipbooks. Tick categories in the flipbook editor (Publishing section).
* New: share links use the category instead of "flipbook", e.g. /e-paper/flipbook-name/. Old /flipbook/ links redirect automatically. Flipbooks without a category keep /flipbook/flipbook-name/. Choose the address in Settings > Sharing & privacy.
* New: flipbooks are listed on their category pages with your posts (can be turned off in Settings); the cover becomes the flipbook's featured image so themes and Elementor show it.

= 1.1.3 =
* New: "Full screen width" option. The flipbook stretches edge to edge across the browser window, out of the post or page column, and its pages fill that width. Set Width in Flipbooks > Settings or per flipbook, use width="full" in the shortcode, or pick it in the block or Elementor widget.

= 1.1.2 =
* Fix: on phones and narrow columns the page was cut off at both sides when a flipbook was set to "Two-page spread" or "Fit height". Narrow screens now always show one whole page; wider screens keep your settings.
* Sharper text: pages are rendered at full phone screen density (up to 3x), standard screens get 2x detail, and zoomed-in pages are re-rendered at higher resolution.

= 1.1.1 =
* Fix: on the full-screen flipbook page, the theme's header, menu, logo and social buttons no longer cover the flipbook.
* Fix: "Fit width" embeds in posts and pages were cut off with scrollbars inside the viewer; the viewer now grows to the page height instead.
* Fix: a vertical scrollbar no longer also causes a horizontal one.
* Improvement: the cover (and back cover) is centred when shown alone in two-page mode.
* Fix: downloaded PDFs keep the name they were uploaded with, in any language (Hindi names were turned into long codes). New flipbook titles keep the file name as typed.

= 1.1.0 =
* One-click updates from GitHub Releases (Dashboard > Updates, auto-updates supported). No more re-uploading the ZIP.
* Elementor: viewers start instantly in the editor and in popups, are cleaned up when the editor re-renders the widget, and the widget output is excluded from Elementor's element cache.

= 1.0.0 =
* Initial release.

== Third-party libraries ==

* PDF.js 4.10.38 – Apache License 2.0 – https://github.com/mozilla/pdf.js
* StPageFlip (page-flip) 2.0.7 – MIT License – https://github.com/Nodlik/StPageFlip
