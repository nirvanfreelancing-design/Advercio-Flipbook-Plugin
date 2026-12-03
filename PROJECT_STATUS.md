# Project Status
**Version 1.0.0 — feature complete, all phases (0–10) done.** Branch: `claude/busy-franklin-3sf2o9`.

- Installable package: `dist/advercio-flipbook.zip` (+ `.sha256`), built by `bin/build-zip.sh`; verified install/activate/uninstall on a clean WordPress 6.8.3.
- Verified (executed 2026-12-03): php -l, PHPCS/WPCS 0 issues, PHPStan L5 0 errors, ESLint 0, JS unit 10/10, integration+security 76/76, responsive 385/385, clean-install E2E 10/10. Details: docs/TEST-REPORT.md.
- Docs: docs/INSTALLATION.md, USER-GUIDE.md, SECURITY.md, TEST-REPORT.md, KNOWN-LIMITATIONS.md.
- Resume notes: tooling configs at repo root (phpcs.xml.dist, phpstan.neon.dist, eslint.config.js, composer.json, package.json). Vendor libs committed in advercio-flipbook/assets/vendor (regenerate with `npm run vendor`).
