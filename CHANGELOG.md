# Changelog

All notable changes to Synaptik CMS are documented here.  

## [1.4.9] — 2026-11-TBD

### Added

- **Thumbnails In Cards** - Article and project cards now load the small thumbnail generated at upload instead of the full-size image, so list pages load faster; themes can use `get_thumb_src()` too.
- **Thumbnail Regeneration** - The image optimizer has a new "Only regenerate thumbnails" option that creates thumbnails for existing images without touching the originals.
- **Image Optimizer Settings** - The image optimizer page now has an editable settings panel (size, quality, WebP, thumbnails) that saves to the same settings as the Images tab.
- **Default Display Options** - Settings → Writing now lets you choose which display options are checked by default on new content (featured image, date, title, homepage, related items).
- **Back Up And Restore Themes, Plugins And Private Data** - Full backups can now include optionally installed themes, plugins and their data, and private data, and restoring them is limited to administrators with an explicit confirmation that you created the backup yourself.
- **Do Not Index Option** - Each item's SEO panel now has a "Do not index" checkbox that adds a `noindex` tag and removes the item from the sitemap.
- **Automatic Redirects When A URL Changes** - Changing the URL of a published item now creates a permanent (301) redirect from the old address, so existing links and search results keep working; you can turn it off in Settings and remove stored redirects from the Sitemap Generator page.
- **Custom Content Types In Category And Tag Pages** - Category and tag pages now list items of custom content types, and themes receive them grouped by type.
- **Post-Login Redirect** - Being sent to the login page, for instance after your session expires, now brings you back to the admin page you asked for instead of the dashboard.

### Changed

- **File Manager** - Redesigned interface to be more ergonomic. Improved folders: double-clicking a folder opens it, and the folder icon animates as you hover over the Open button; the upload area is larger and cleaner, and new folders are created from the toolbar. The breadcrumb bar, toolbar and list view are now fully responsive, and the breadcrumb drop hint is clearer.
- **Menu Builder interface** - Redesigned as a single card with an on/off switch, compact rows with icon buttons and type badges, and arrow buttons to nest items under the previous one or move them out of a submenu.
- **Translation Editor** - Improved ergonomics: the translation editor now paginates large language files (25 to 250 per page), can show only missing or unsaved texts or a single key prefix, no longer wastes a column on keys, and uses multi-line fields.
- **PHPMailer 7.2.0** - The mail library bundled with the Booking, Newsletter and Purchase plugins is updated to its latest version.

### Fixed

- **Indented Markdown Tables** - Markdown tables indented under a list item now render with the right number of columns.
- **Upload Limit In The File Manager** - Uploading more than 20 files at once failed with a server response error; uploads are now sent in batches with no limit on the number of files.
- **Unprocessed Uploads in File Manager** - Large uploads could leave files unoptimized and without thumbnails; files are now processed a few at a time and the page waits for all of them.
- **File Manager Move And Rename** - Moving, renaming and deleting now validate item names (path traversal), and renamed files are sanitized like uploads.
- **Site Search And Tabs XSS** - Search results and tab group labels now escape titles and excerpts.
- **Admin File Names XSS** - File names are now escaped in the file manager, media picker and gallery builder.
- **Page Template Validation** - The page template value is now checked when saving and when loading a template.
- **Content Save Race Condition** - Two overlapping saves by different users could delete a newly created item; saves are now serialized.
- **Upload File Names** - Uploaded file names with inner extensions such as `.php.jpg` are now neutralized, featured and file manager images are checked to be real images, and the unused `file-upload.php` is removed.
- **Uploads Folder Protection** - The `.htaccess` and nginx example for `files/` now block script execution for any extension position.
- **Gallery Alt Text CSRF** - Saving an image alt text from the admin index now requires a CSRF token.
- **Password Reset Host** - Password reset emails are no longer sent while no canonical host is set; plugin emails now use it too.

### New Themes

- **Meridian Theme** - New serious corporate theme with 18 Visual Page Builder sections, 7 starter layouts, 6 page templates and full styling of shortcodes, columns, tabs and related items.
- **Presence Theme** - New corporate theme for therapists, coaches and consultants, with a slate-blue and terracotta palette, a configurable home page, Approach, Sessions and Contact templates, and EN, FR and ES translations.
- **Theme Demo Content** - Themes can now ship demo pages, articles, projects, images and menu that you install from Appearance → Themes in one click, and remove just as easily without touching your own content.

---

## [1.4.8] — 2026-11-11

### Added

- **Plugin Filter On Empty Content** - Plugins can now supply the content of a page, article or project that has no text of its own.
- **Twitter/X Cards** - Pages now include Twitter/X card tags, so shared links show a large image preview when one is set.
- **Theme Strings In The Translation Editor** - The translation editor now has an "Active theme" scope, so you can edit and translate your theme's own texts next to the site and admin ones.
- **Translation Search By Text** - The translation editor search now looks in the displayed texts instead of the keys, and sorts the results by relevance.
- **Translations Tool** - If your theme contains JSON locales, you can now translate the strings from your active theme directly from the Translation interface.
- **File Manager Plugin Hooks** - Plugins can now add scripts and AJAX actions to the file manager.
- **Admin Tab Bars** - All tab bars now include chevrons to scroll laterally on tab bars that exceed the width of the screen.
- **Theme And Plugin Search** - The themes and plugins pages have a search bar that filters what you have installed by name, author or description, with a live result count.
- **Image Viewer In The File Manager** - The eye icon on an image now opens a full-screen viewer with previous/next, zoom and keyboard navigation instead of a new tab.
- **Starter Theme** - Added columns styles in CSS.
- **Update Progress Indicator** - Theme, plugin and CMS updates now show a live progress bar with the current step and a "do not close this window" message.

### New plugins

- **Image Editor Plugin** - A new plugin to edit images straight from the file manager: crop, rotate, resize, adjustments, filters, annotations and watermark, saved over the original or as a copy.
- **Visual Page Builder Plugin** - A new plugin to build and edit pages, articles and projects visually on any theme, with 24 ready-made blocks, a live preview, per-section styling, undo/redo and version history.
- **Definitions Plugin** - A new plugin that underlines glossary terms and their variants in your content and shows the definition on hover, tap or focus, with occurrence limits and an option to skip headings.

### Fixed

- **CSRF On The CMS Update** - Applying a CMS update from the admin could be triggered by a forged request; it now requires a valid CSRF token.
- **Second Social Icon Replaced The First In Settings** - Adding a second footer social link and saving overwrote the first one.

---

## [1.4.7] — 2026-10-20

### Changed

- **Chart.js Self-Hosted** - The Analytics plugin now ships Chart.js instead of loading it from a CDN, so the admin no longer allows any external script source.

### Fixed

- **Stale Menu Links After Renaming Tags And Categories** - Menu entries kept pointing to the old URL (404) when a slug was edited by hand, on sites with translated tag/category URLs, and after a merge or deletion; category entries were never updated at all.
- **Menu Sync Race Condition** - Updating menu links after a rename or edit wrote the settings file non-atomically, so a simultaneous save could drop one of the two changes.
- **Menu Builder "No Parent" Option** - The edit dialog showed the raw translation code text instead of the label.
- **Custom .htaccess Rules** - `php_value` and `php_flag` are now blocked. Rules that make the site or admin return 403/404 or become unreachable are now rolled back automatically, the admin login is checked too.
- **Sitemap Not Updated After Category, Tag And Content Type Changes** - Editing, merging or deleting a category or tag, or changing a content type's URLs, now regenerates it.
- **Scheduled Publication Write Race** - Promoting a scheduled item rewrote its file and the index non-atomically; both now go through a temporary file.
- **Anchor And Footnote Links Trusted The Raw Request URI** - A protocol-relative request path could end up in cached links if the canonical redirect were ever relaxed; the path is now normalized.
- **Public CSP Allowed Unused Script CDNs** - jsDelivr and cdnjs are no longer allowed in the front-end `script-src`.
- **Custom Content Type Named `drafts`** - It swallowed every user's autosaved drafts on rename; reserved names and identifiers matching an existing data folder are now refused.
- **Content Type URLs Colliding With Real Folders** - A URL such as `files`, `theme` or the admin folder name was accepted and made the type's pages unreachable; they are now refused.
- **Sitemap Not Updated On Unpublish Or Scheduled Publication** - An unpublished item stayed in the sitemap and returned 404, and a scheduled item that went live was missing until the next manual update.
- **Menu Builder** - Content titles and menu labels were inserted into the page unescaped, letting a crafted title inject markup (XSS) into the admin.

### Security

- **Remote Code Execution Through File Manager Rename** - An author could rename an uploaded .txt file to .php by sending the wrong item type; the real type is now checked server-side.
- **Uploads Folder PHP Block Widened** - `.phtml`, `.phar`, `.pht` and numbered `.php` variants are now denied in the uploads folder too.

---

## [1.4.6] — 2026-10-03

### Added

- **Sitemap Generator** - Added manual URL exclusion list from sitemap.
- **IndexNow** - Regenerating the sitemap now tells Bing, Yandex, Seznam and Naver which pages changed.
- **Self-hosted Scripts** - Gallery, code highlighting and editor scripts are now bundled with the CMS, so visitor IP addresses are no longer sent to outside CDNs.
- **Force HTTPS** - New setting (also offered by the installer) redirects visitors to HTTPS and enables HSTS.
- **WYSIWYG Editor** - New Parapraph button in the WYSIWYG toolbar; clicking an active heading level again reverts it to a paragraph.
- **Custom Content Types** - New admin screen under Content Types lets you register content types beyond Article/Page/Project; each one gets its own URLs, admin listing and a generic front-end template automatically. Each custom content type has its own editable labels and URL segments (single item and list, so plurals work in any language), independent of its internal identifier and validated for conflicts; the identifier itself can also be renamed, with its content, menus and custom fields following.
- **Conditional Shortcode/Gallery/Lightbox Assets** - The shortcode, gallery/collapsible and lightbox stylesheets and scripts now load only on pages that actually use them, instead of on every single page.
- **Sitemap Auto-update** - Publishing, unpublishing, deleting or restoring content now regenerates it automatically, and the `Sitemap:` line is added to `robots.txt` if it is not already there.

### Changed

- **Data Layer Split Into Modules** - `data-layer.php` and `admin-data-layer.php` (large files) are now thin loaders over focused modules (cache, storage, trash, revisions, content types, etc.).
- **Category-Path Routing Simplified** - The router's category-chain matching for articles and pages collapsed four near-identical live/preview lookup loops into one shared pass, with identical matching priority.
- **Admin Functions Split Into Modules** - `admin-functions.php` (1300 lines, a mix of users, theming, formatting and progress helpers) is now a thin loader over focused modules.
- **Admin Content Handlers Separated From Routing** - The functions that save and update content were mixed into the same file that dispatches admin actions to templates; they now live in their own file.
- **Explicit Admin Template Variables** - Admin templates received their data by inheriting whatever variables happened to be in scope where they were included, with no visible contract of what each one actually needs. Every template invoked from the content admin now receives its variables explicitly through a single render helper.
- **CSS Token Naming Consolidated** - Niche search/gallery CSS custom properties (`--search-accent`, `--search-radius`, `--color-background-secondary`, etc.) now fall back to the equivalent general-purpose token (`--color-primary`, `--border-radius-sm`, `--bg-accent`...) before their own hardcoded default, so a theme only needs to define the general tokens to get search and gallery styling right too.
- **Output Escaping Unified** - Over a thousand scattered HTML-escaping calls across the core, admin and plugins now go through one shared helper, so escaping behaves the same everywhere; rendered output is unchanged.

### Fixed

- **Bing Sitemap Ping Did Nothing** - Bing shut that endpoint down in 2022 but the CMS still reported success; IndexNow replaces it.
- **Menu Builder Category Links** - Now use localized category URL.
- **Search Overlay CSS** - checkboxes now display centered check signs.
- **Admin Editor Formatting** - Emptying a heading line now reverts it to a paragraph instead of leaving an empty heading tag; triple-click replace and heading merges no longer carry heading styles over.
- **Admin Content List Cards View** - Status badge no longer stretches full width; date, category and tag chips share one height with consistent spacing.
- **Admin Content List Categories** - List view now shows categories as badges, matching the card view.
- **Duplicate Content URLs** - A categorized article, page or project was reachable at two different URLs (its type-prefixed URL and its category-path URL) with no redirect between them, hurting SEO. The non-canonical URL now 301-redirects to the canonical one.
- **Canonical Tag Category Mismatch** - The `<link rel="canonical">` tag for a categorized article or project was built from the requested URL's category instead of the item's own, so it could point back at the non-canonical URL the 301 redirect above had just eliminated.
- **`og:url` Could Disagree With The Canonical URL** - It was built separately from the raw request instead of reusing the canonical URL, so a subdirectory install got it doubled and a category or tag archive could get the wrong page's address; it now always reuses the same canonical URL.
- **In-Page Anchor Links Broken By `<base href>`** - Since every page sets a site-root `<base href>`, a content link such as `href="#section"` resolved to the homepage instead of scrolling down the current page. Such links are now prefixed with the current page's URL, the same fix the `[toc]` shortcode already applied to its own links.
- **Translation Payload On Every Page** - Now only needed the keys are sent, cutting roughly 12 KB from every page load.
- **Contact Form Rate Limit Race Condition** - The submission counter was read and written in two separate steps, so near-simultaneous submissions from the same IP could both slip through under the limit. The check and the counter update are now a single atomic operation.
- **llms.txt Routing Fragility** - `/llms.txt` and `/llms-full.txt` depended on specific `.htaccess`/nginx rewrite rules. Routing now happens in `index.php` itself from the request path, so it survives a server config rewrite.
- **`llms.txt` Site Description** - The Agent Instructions block always introduced the site as "a flat-file PHP CMS" and linked to SynaptikCMS's own docs/themes/plugins/GitHub, regardless of what the site was actually about. It now describes the site's own title and description.
- **llms-full.txt Raw Markdown** - Full-text export now rendered the same way a real page is before being converted to plain text.
- **JSON Write Race Condition** - Every JSON write used two near-simultaneous writes to the same file could interleave and silently drop one of them. Each write now uses a unique temporary file.
- **Lightbox CSS On Every Page** - Every bundled theme hardcoded a direct `<link>` to the lightbox stylesheet in its own header, regardless of whether the page had a gallery. Removed from all themes; the CMS now injects it only when needed.
- **Broken Search/Gallery Styling On Themes Missing CSS Variables** - `search.css` and `gallery-layout.css` read their colors and spacing entirely from CSS custom properties with no fallback value. Custom properties now has a real fallback value.
- **`version.json` Publicly Readable** - Anyone could fetch it over HTTP and read the exact installed version, making known-vulnerability targeting trivial. Now blocked in both `.htaccess` and `nginx.conf.example`; the updater already read it from disk, never over HTTP.
- **`og:type` Always "website"** - Article and project pages declared `og:type=website` like any other page, with no publish/update dates, weakening link previews on social networks and AI tools. They now declare `og:type=article` with `article:published_time` and `article:modified_time`.
- **URLs Without A Trailing Slash Served 200** - `/some-page` and `/some-page/` both rendered the same content instead of one redirecting to the other, splitting SEO link equity between two URLs for the same page. The slash-less URL now 301-redirects to the canonical one.
- **Sitemap Dates Were The Generation Date** - Every URL now shows when its content last changed; categories and tags use their most recent item.
- **Content Images Missing Dimensions, First One Lazy-Loaded** - Markdown images with no explicit size hint had no `width`/`height`, letting the browser reflow the page as each one loaded; every image was also `loading="lazy"`, including the first one above the fold, delaying it instead of prioritizing it. Images without an explicit size now get their real dimensions read from the file; the first image in the content is now `loading="eager"` with `fetchpriority="high"`.
- **Articles/Pages/Projects Without A Chosen Schema Type Had No Structured Data** - The editor's schema type field defaults to "None", so any item left untouched had zero structured data. It now falls back to a sensible type per content type (Article, CreativeWork, WebPage) instead of emitting nothing.
- **No Site-Wide WebSite/Organization Structured Data** - Only individual articles/pages/projects could carry structured data; the site itself never described itself to search engines and AI tools. Every page now also emits `WebSite` (and `Organization`/`Person`, when a site logo is set) JSON-LD.
- **No `og:image` On Listing, Category Or Tag Pages** - Only single items and the homepage had a social preview image; archive-style pages shared none. They now fall back to the site-wide default social image when one is configured.
- **Galleries Always Loaded jQuery, Render-Blocking** - Every gallery layout loaded jQuery from a CDN even though only the "justified" layout actually uses it (masonry/imagesLoaded and the carousel are jQuery-free standalone builds). jQuery now loads only for a "justified" gallery.
- **JSON-LD Author Could Be The Site Name Typed As A Person** - When an article or page had no author set and no default schema author configured, the site title was used as a fallback author name, emitted as `"@type": "Person"`. The `author` field is now omitted entirely when no real author name is available.
- **Deleted Or Renamed Content Never 404'd** - A category-path URL whose last segment didn't match any article or page (e.g. an old link to a renamed or deleted article) served the parent category page with a 200 instead of a 404. The router now only falls back to a category page when the full requested path is itself a real category.
- **Autosave on published or scheduled items ignored most fields**, so edits to tags, SEO, image, schedule date, custom fields and more were silently dropped while still showing "Saved" — every field is now compared and kept in the pending draft.
- **Autosave said "Saved" even when nothing was saved** — it now shows "No changes to save" when there is nothing new to keep.
- **Saving an item could delete the unsaved autosave of a different item with the same title** — only that item's own pending autosave is removed now.
- **Duplicate Batch-Progress Helpers** - Two unused, conflicting copies of the batch-progress functions could silently shadow the real ones; removed.

### Security

- **Direct-Access Guard On Admin-Only Files** - Admin function libraries and plugin admin templates now refuse to run when requested directly by URL, protecting servers that lack the bundled deny rules (for example a custom nginx setup).
- **Admin Content-Security-Policy Tightened** - Admin pages no longer allow scripts from jsDelivr or jQuery's CDN.

---

## [1.4.5] — 2026-09-08

### Added

- **Manual slug editing for categories and tags**,instead of always deriving the URL from the name.
- **Menu builder can now link directly to a category archive**, picked from a dropdown the same way tags already work.
- **Template editor now saves to child themes instead of the theme itself** — edits are written to a child theme override (`theme/child_theme/{theme}/`) so customizations survive theme updates instead of being overwritten.
- **Revert to Theme Default button** in the template editor — discards a file's customization and falls back to the theme's original version; overrides that end up byte-identical to the theme file are now cleaned up automatically instead of silently freezing that file against future updates.

### Changed

- **New "Advanced" settings tab** groups the robots.txt editor and .htaccess rules manager — previously scattered across the SEO and Contact tabs.
- **Full backup ZIP filename now starts with the site name** (e.g. `mysite-snk-fullbkp-date.zip`) instead of a generic `synaptik-full-backup-...` name, so backups from different sites are easy to tell apart.

### Removed

- **Read-only page templates listing in Settings > Advanced** — purely informational, duplicated the template picker already in the page editor.

### Fixed

- **CSP hash for the pre-paint theme-preference script was out of sync with the actual snippet** in Atrium, Ink, Prism, and Vitae, blocking the script and causing a dark/light-mode flash — flagged by PageSpeed Insights as a Content-Security-Policy violation. Re-synced `.htaccess` and `nginx.conf.example` to the snippet's real hash and added a regression test so the two can't drift apart again unnoticed.
- **Restoring a backup could carry over a stale admin folder name**, breaking plugins (Analytics) that build admin URLs from it directly. The restored value is now re-verified against the actual folder right after restore.
- **A manually renamed admin folder, or any other cause of a stale admin folder name in the settings file, now self-corrects the next time settings are saved** — every save now goes through a single, centralized function instead of each screen writing the settings file on its own.
- **Scheduled and draft articles, pages, or projects could silently disappear from the admin content list** — the moment any other item of the same type became due for publishing during an ordinary front-end visit, its index got rewritten from a copy that had already dropped every draft and still-future-scheduled item, permanently deleting their rows. The item itself was never touched, only its listing — this is why it could still be found inside a backup ZIP. Fixed.
- **A fresh draft's file could stay named "Untitled draft" forever**, even after filling in a real title and publishing or scheduling it, because autosave already synced the new title into the listing without renaming the underlying file — so the later save/schedule action never detected a change to act on. It now gets renamed to match on the next save.
- **File Manager Rename Modal** - CSS fix, now displays centered.

### Security

- **Missing CSRF checks on saving the menu and on activating or deleting a theme** — fixed.
- **Missing CSRF checks on adding, editing, merging, purging, or deleting categories and tags** — fixed.
- **Custom .htaccess rules** — `Header`, `RequestHeader`, and the `[P]` flag are now blocked alongside the existing handler and `php_admin_*` restrictions.

---

# 
