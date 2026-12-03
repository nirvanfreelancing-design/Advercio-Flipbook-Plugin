#!/usr/bin/env bash
# Builds dist/advercio-flipbook.zip (installable via Plugins > Add New > Upload Plugin).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SRC="$ROOT/advercio-flipbook"
OUT="$ROOT/dist"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

for f in pdfjs/pdf.min.js pdfjs/pdf.worker.min.js page-flip/page-flip.browser.js; do
	[ -f "$SRC/assets/vendor/$f" ] || { echo "Missing vendor file $f - run: npm ci && npm run vendor" >&2; exit 1; }
done

mkdir -p "$STAGE/advercio-flipbook" "$OUT"
# Copy plugin, excluding development/OS files.
tar -C "$SRC" \
	--exclude='.DS_Store' --exclude='*.map' --exclude='.git*' --exclude='node_modules' \
	--exclude='tests' --exclude='*.log' \
	-cf - . | tar -C "$STAGE/advercio-flipbook" -xf -

# Integrity: every PHP file must lint.
if command -v php >/dev/null; then
	find "$STAGE/advercio-flipbook" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
fi

rm -f "$OUT/advercio-flipbook.zip"
( cd "$STAGE" && zip -qr -X "$OUT/advercio-flipbook.zip" advercio-flipbook )
( cd "$OUT" && sha256sum advercio-flipbook.zip > advercio-flipbook.zip.sha256 )
echo "Built $OUT/advercio-flipbook.zip ($(du -h "$OUT/advercio-flipbook.zip" | cut -f1))"
