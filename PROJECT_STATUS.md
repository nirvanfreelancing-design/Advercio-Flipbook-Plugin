# Project Status
**Version 1.2.0** — feature complete. Branch: `claude/busy-franklin-3sf2o9`.

- 1.2.0: WordPress categories for flipbooks (`includes/class-categories.php`): `/category/name/` share links with 301s from old links, listing on category pages, cover as featured image; settings `share_url`, `category_archives`.
- 1.1.3: "Full screen width" option (`width_mode` setting, `width="full"` shortcode attribute, block/Elementor controls); viewer breaks out of the post column and pages fill the width.
- 1.1.2: one whole page on narrow screens regardless of layout/fit settings; sharper rendering (2x–3x, zoom-aware).
- 1.1.1: share page isolated from theme overlays, fit-width auto height, centred lone cover, original file names on download.
- 1.1.0: GitHub-release updater (`includes/class-updater.php`, `Update URI` header) + `.github/workflows/release.yml` (publishes a release when the version on `main` changes); Elementor hardening (element-cache exclusion, editor re-render clean-up, `element_ready` hook).
- Installable package: `dist/advercio-flipbook.zip` (+ `.sha256`), built by `bin/build-zip.sh`.
- Verified (executed 2026-12-03): php -l, PHPCS/WPCS 0 issues, PHPStan L5 0 errors, ESLint 0, JS unit 11/11, full width 26/26, integration+security 76/76, Elementor widget 19/19, re-render 2/2, updater 12/12 + real 1.1.0→1.1.1 update, responsive 385/385, clean-install E2E 10/10. Details: docs/TEST-REPORT.md.
- Release flow: bump version (header + constant) and readme changelog → merge to main → Action publishes release → sites update.
