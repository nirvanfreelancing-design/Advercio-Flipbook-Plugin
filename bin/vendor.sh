#!/usr/bin/env bash
# Copies third-party browser libraries from node_modules into the plugin.
# pdf.js ES modules are renamed .mjs -> .js so every web server sends a JavaScript MIME type.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
NM="$ROOT/node_modules"
V="$ROOT/advercio-flipbook/assets/vendor"
rm -rf "$V/pdfjs" "$V/page-flip"
mkdir -p "$V/pdfjs" "$V/page-flip"
cp "$NM/pdfjs-dist/legacy/build/pdf.min.mjs" "$V/pdfjs/pdf.min.js"
cp "$NM/pdfjs-dist/legacy/build/pdf.worker.min.mjs" "$V/pdfjs/pdf.worker.min.js"
cp -r "$NM/pdfjs-dist/cmaps" "$V/pdfjs/cmaps"
cp -r "$NM/pdfjs-dist/standard_fonts" "$V/pdfjs/standard_fonts"
cp "$NM/pdfjs-dist/LICENSE" "$V/pdfjs/LICENSE"
# Source-map comments point to files we do not ship.
sed -i '/^\/\/# sourceMappingURL=/d' "$V/pdfjs/pdf.min.js" "$V/pdfjs/pdf.worker.min.js"
cp "$NM/page-flip/dist/js/page-flip.browser.js" "$V/page-flip/page-flip.browser.js"
cp "$NM/page-flip/LICENSE" "$V/page-flip/LICENSE"
echo "pdfjs-dist $(node -p "require('$NM/pdfjs-dist/package.json').version"), page-flip $(node -p "require('$NM/page-flip/package.json').version")" > "$V/VERSIONS.txt"
echo "Vendor libraries copied."
