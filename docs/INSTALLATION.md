# Installation

## Requirements
- WordPress 6.2 or newer (tested on the current WordPress trunk)
- PHP 7.4 or newer (8.1+ recommended; tested on PHP 8.3)
- A modern browser for the admin (PDF processing runs in the browser with PDF.js)
- PHP `fileinfo` extension recommended (used for MIME sniffing); GD or Imagick for thumbnails (WebP used when available, JPEG otherwise)

## Install from the ZIP (recommended)
1. Download `dist/advercio-flipbook.zip` from the repository branch (GitHub → the file → **Download raw file**).
2. In WordPress go to **Plugins → Add New Plugin → Upload Plugin**, choose the ZIP, click **Install Now**, then **Activate**.
3. A new **Flipbooks** menu appears in the admin sidebar.

The ZIP contains a single top-level folder `advercio-flipbook/`, including the bundled PDF.js and StPageFlip libraries — nothing is downloaded at runtime and no external service is used.

## After activation
- Activation creates the analytics table `{prefix}afb_stats`, a protected storage folder `wp-content/uploads/advercio-flipbook/`, the custom capabilities (granted to Administrators and Editors) and a daily clean-up task.
- Upload size is **not** limited by `upload_max_filesize`: files are sent in 1–8 MB chunks. The plugin limit defaults to 256 MB (**Flipbooks → Settings**).

## Web server notes
- **Apache / LiteSpeed / IIS**: the private folder is protected automatically (`.htaccess` / `web.config` deny rules).
- **nginx** ignores `.htaccess`. Folder names contain random 128-bit tokens so files cannot be guessed, but for defence in depth add:
  ```
  location ^~ /wp-content/uploads/advercio-flipbook/private/ { deny all; return 404; }
  ```
  or define the storage outside the web root in `wp-config.php`:
  ```php
  define( 'ADVERCIO_FLIPBOOK_PRIVATE_DIR', '/var/private/advercio-flipbook' );
  ```
- Serve plugin assets from the same origin as the site, or add CORS headers if assets are rewritten to a CDN (PDF.js loads as an ES module).

## Updates (no more re-uploading)
From version 1.1.0 the plugin updates itself from this repository's **GitHub Releases**, like a plugin from WordPress.org:
- New versions appear under **Dashboard → Updates** and on the **Plugins** screen with an **Update now** button.
- Click **Enable auto-updates** on the Plugins screen to install new versions automatically (WordPress checks twice a day).
- **Check for updates** (link under the plugin name) checks immediately.
- Settings, flipbooks, PDFs and statistics are kept; the plugin's upgrade routine runs automatically.

You need to upload the ZIP manually **once** to get version 1.1.0 (older versions don't contain the updater). Plugins → Add New → Upload Plugin → choose the ZIP → **Replace current with uploaded**.

How a new version is published: change the code, raise `Version:` and `ADVERCIO_FLIPBOOK_VERSION` in `advercio-flipbook.php`, add a changelog entry in `readme.txt`, and merge into `main`. The **Release** GitHub Action builds `advercio-flipbook.zip` and publishes release `vX.Y.Z`; sites see it within 12 hours (or immediately with **Check for updates**).

Security: only HTTPS downloads from `github.com/<this repository>/releases/download/…` are accepted; drafts and pre-releases are ignored. The site only *reads* public release data — no token is stored on your site. Add `define( 'ADVERCIO_FLIPBOOK_DISABLE_UPDATES', true );` to `wp-config.php` to turn update checks off. (If the repository is made private, sites can no longer download updates.)

## Uninstall
Deleting the plugin keeps all flipbooks and files unless **Settings → Delete all data on uninstall** is enabled. With it enabled, uninstall removes flipbooks, PDFs, thumbnails, statistics, options and capabilities.

## Developer setup (optional)
```
npm ci && npm run vendor      # copy PDF.js / StPageFlip into assets/vendor
composer install              # PHPCS (WPCS) + PHPStan
npm run build                 # dist/advercio-flipbook.zip
```
