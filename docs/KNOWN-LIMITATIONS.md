# Known Limitations

1. **No DRM.** A browser must receive the PDF to display it. Disabling download/print hides the buttons and refuses the download URL, but a determined viewer can still save the file. Use access restrictions (private, password, logged-in only) for confidential documents.
2. **nginx and `.htaccess`.** nginx ignores `.htaccess`. Private files are protected by unguessable 128-bit folder tokens; add the deny rule from INSTALLATION.md or set `ADVERCIO_FLIPBOOK_PRIVATE_DIR` outside the web root.
3. **Processing runs in the uploader's browser** (no server-side PDF tools required). Keep the tab open while thumbnails are generated; interrupted processing resumes when the flipbook is opened again. The viewer works even before all thumbnails exist (pages render live from the PDF).
4. **Encrypted PDFs.** PDFs with an *owner* password (permissions only) work. PDFs requiring a *user* password to open are not supported.
5. **Active-content detection** inspects PDF object syntax. Keys inside compressed object streams (PDF 1.5+ `/ObjStm`) are not decompressed, so a small class of PDFs with hidden JavaScript may pass validation. PDF.js does not execute PDF JavaScript or XFA in this plugin, so this affects stored files only, not viewers.
6. **Print** opens the browser's built-in PDF viewer and printing dialog; output quality and page fitting depend on the browser.
7. **Cross-origin asset hosting.** PDF.js loads as an ES module; if plugin assets are rewritten to a CDN on another domain, that CDN must send CORS headers (`Access-Control-Allow-Origin`).
8. **Search** needs a PDF with a text layer; scanned (image-only) PDFs are not searchable (no OCR).
9. **Very large PDFs** (hundreds of MB) are supported through chunked upload and range requests, but limited by disk space and the device memory of the viewer; the viewer caps canvas resolution on low-memory devices.
10. **Elementor** was not run as a live installation in the build environment (WordPress.org downloads are blocked there and Elementor's source needs a build). The widget is tested against a stub of Elementor's widget API (registration, controls, rendering, cache exclusion), and the viewer is tested in Elementor-style flex columns and with editor-style re-rendering. It wraps the same renderer as the shortcode and block, which were tested end-to-end.
13. **Updates** come from public GitHub Releases. If the repository becomes private or a release lacks the `advercio-flipbook.zip` asset, sites simply see no update. WordPress skips automatic updates on sites that are themselves Git checkouts.
11. **Rich media** (video/audio/form fields/annotations other than links) inside PDFs is not rendered interactively.
12. **Multisite**: works per site; network-wide activation creates storage/capabilities on the main site at activation time and on other sites on first use (not separately tested).
