# User Guide

## 1. Create a flipbook
**Flipbooks → Create Flipbook** — drag a PDF onto the drop zone (or click to browse, or pick an existing PDF from the Media Library).

1. **Upload** — sent in resumable chunks with a progress bar. If the connection drops it resumes from the last chunk.
2. **Validation** — the server checks the PDF signature, MIME type and structure and rejects non-PDFs, truncated files and (optionally) PDFs with active content such as JavaScript.
3. **Processing** — your browser reads metadata, page size and the outline, and renders the cover and page thumbnails, uploading them progressively. Keep the tab open until it completes; if it is interrupted, open the flipbook again and processing resumes where it stopped.
4. **Done** — you get the shortcode and links to customise or preview.

## 2. Library and dashboard
- **Dashboard**: totals, recent flipbooks, views over time and quick actions.
- **Flipbook Library**: search, filter by status, grid of covers with page count, size and date. Per item: Edit, Preview, Copy shortcode and Delete; **Replace PDF** is in the flipbook editor.

## 3. Customise (visual editor)
Open a flipbook to get a live preview with **Desktop / Tablet / Mobile** frames (and rotate). Changes apply instantly; **Save** (or Ctrl/Cmd+S) stores them.

| Section | Options |
|---|---|
| Appearance | Light/dark theme, accent colour, background (solid, gradient, image) |
| Layout | Auto / single / double page, fit mode (Container, Width, Height, Actual size), height (auto, fixed px, % of viewport), width (content column or full screen width), max width, cover shown alone |
| Pages | Page shadows and strength, flip speed, page-corner hints, start page |
| Toolbar | Position (top/bottom), style (floating/bar), each button on/off (thumbnails, contents, search, zoom, fullscreen, download, print, share, sound) |
| Branding | Logo + link, title, "powered by" badge |
| Access | Public or logged-in users only, WordPress status (draft/private/published) and optional password |

Only values that differ from the global defaults are stored per flipbook, so changing **Settings → Viewer defaults** updates every flipbook that has not overridden that value.

## 4. Embed
- **Shortcode**: `[advercio_flipbook id="123"]`
  Optional: `height="auto|600px|80vh"`, `layout="auto|single|double"`, `fit="container|width|height|actual"`, `theme="light|dark"`, `width="full"`, `start="5"`, `max_width="900"`, `class="my-class"`.
- **Gutenberg**: block **Advercio Flipbook** (choose flipbook, height, width, layout, fit, theme).
- **Elementor**: search the widget panel for **Advercio Flipbook** (also under the *Advercio* category), drag it into any section/column/container, pick the flipbook, and optionally set height, width, layout, fit and theme (leave *Flipbook default* to use the flipbook's own settings). The viewer adapts to the column width, works in Elementor popups, tabs and accordions, and previews live in the editor. Tip: in narrow columns leave the height on *Automatic*. Elementor is optional.
- **Share page**: with *Settings → Enable share pages* on, every published flipbook gets its own full-screen page. Its address is `/<category>/<flipbook-name>/` when the flipbook has a category (e.g. `/e-paper/my-magazine/`), otherwise `/flipbook/<flipbook-name>/`.

**Categories**: in the flipbook editor, *Publishing → Categories* lists your WordPress categories (create them in *Posts → Categories*). Tick one or more and save:
- the share link becomes `/<category>/<flipbook-name>/` (with several categories, the one with the lowest ID is used, as WordPress does for posts; sub-categories appear as `parent/child`); old `/flipbook/…` links and links through another ticked category redirect to it;
- the flipbook is listed on those category pages together with your posts, with its cover as image (the cover is saved as the flipbook's featured image in the Media Library; a featured image you set yourself is kept). Drafts and *Logged-in users only* flipbooks are not listed for visitors.
Settings → *Sharing & privacy*: **Share page address** (`/category/flipbook-name/` or always `/flipbook/flipbook-name/`) and **List flipbooks on category pages**. Category addresses need pretty permalinks (*Settings → Permalinks* not set to "Plain").

**Download file name**: downloads use the PDF's original file name (any language). Flipbooks uploaded before version 1.1.1 use the flipbook title instead; rename the flipbook or use *Replace PDF* to change it.

**Phones**: on screens or columns narrower than 560 px the reader always shows one whole page that fits the width, even if the flipbook is set to *Two-page spread*, *Fit height* or *Actual size* (visitors can still zoom, or pick a fit mode in the toolbar).

**Full screen width**: set *Width → Full screen width* (in Flipbooks → Settings for all flipbooks, in a flipbook's Customize tab, in the block or Elementor widget) or add `width="full"` to the shortcode, e.g. `[advercio_flipbook id="123" width="full"]`. The flipbook then breaks out of the post column and spans the whole browser window, and its pages are sized to fill that width (with automatic height the viewer grows to the page height). Themes that clip their content area (`overflow: hidden`) can cut it off; in that case use a full-width page template or an Elementor full-width section.

**Fit mode tip**: *Fit container* shows whole pages inside the viewer. *Fit width* makes pages as wide as the column; with automatic height the viewer grows to the page height and visitors scroll the page.

## 5. The reader
- Adapts to its container (not the device): double-page spreads where they fit, single pages otherwise. Works in narrow columns, sidebars, tabs and pop-ups.
- Navigation: arrows, page slider, page number box, thumbnails, table of contents, search (highlights matching pages), zoom with pinch/pan, fullscreen, keyboard (←/→ or PageUp/PageDown/Space, Home/End, + / − / 0 for zoom, F for fullscreen, Esc), swipe.
- Clickable PDF links (internal page links and external URLs).
- Optional page-flip sound, download and print buttons.
- Toolbar buttons that do not fit move into a **More** menu automatically.

## 6. Analytics
**Flipbooks → Analytics**: views, page turns, downloads, prints, shares, fullscreen and searches per day and per flipbook. Views by editors of the flipbook are not counted; repeated events are throttled. No personal data or cookies are stored (counters only). Can be disabled in Settings.

## 7. Settings
Upload limit, reject PDFs with active content, thumbnail width, generate thumbnails for every page, analytics on/off, public share pages, share page address, list flipbooks on category pages, which roles may create flipbooks (none / own only / all), viewer defaults, delete data on uninstall.

## 8. Replace or delete
**Replace PDF** (in the editor) keeps the ID, shortcode, settings and statistics, and regenerates thumbnails. **Delete** removes the flipbook, its PDF, thumbnails and statistics.
