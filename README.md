<div align="center">

# If you like Synaptik CMS, please give it a Star! ⭐

# Synaptik CMS

**A full-featured flat-file PHP CMS built for speed and simplicity. JSON storage, no database, no dependencies — just upload to any server and start creating!**
<br><br>

<img src="https://img.shields.io/badge/PHP-8.0%2B-777bb4?style=flat&logo=php&logoColor=white" height="32">
<img src="https://img.shields.io/github/v/release/synaptikcms/synaptik-cms?style=flat&color=f97316&label=latest" height="32">
<img src="https://img.shields.io/badge/license-MIT-22c55e?style=flat" height="32">
<img src="https://img.shields.io/badge/footprint-2MB-14b8a6?style=flat" height="32">
<img src="https://img.shields.io/badge/no-database-e11d48?style=flat" height="32">
<img src="https://img.shields.io/badge/zero-dependencies-0ea5e9?style=flat" height="32">
<img src="https://img.shields.io/github/stars/synaptikcms/synaptik-cms?style=flat&color=f59e0b&label=stars" height="32">

<br><br>

[Live Demo](https://demo.synaptikcms.com/) · [Download Themes](https://synaptikcms.com/themes/) · [Download Plugins](https://synaptikcms.com/plugins/) · [Documentation](https://docs.synaptikcms.com/) · [Changelog](CHANGELOG.md) · [Report a Bug](https://github.com/synaptikcms/synaptik-cms/issues)
<br><br>

<img src=".github/assets/dashboard-light.png" alt="Dashboard" width="49%">
<img src=".github/assets/dashboard-dark.png" alt="Media manager, dark mode" width="49%">
<img src=".github/assets/editor-markdown-sidebar-collapsed.png" alt="Media manager, dark mode" width="49%">
<img src=".github/assets/file-manager-dark.png" alt="Media manager, dark mode" width="49%">

</div>

---

## What is Synaptik CMS?

Synaptik CMS is a flat-file CMS: content lives in JSON files, not a database. No MySQL to configure, no ORM, no build step — extract the ZIP, run the installer, and you have a full admin panel.

Built for developers, designers, artists, writers or anyone who wants a CMS that's fast by default, trivial to deploy on any shared host, and simple enough to theme from scratch.

- **No database** — content stored as individual JSON files, zero setup
- **2MB installed footprint**, zero runtime dependencies, no Composer/npm
- **Full admin panel** — WYSIWYG + Markdown editors, media manager, menu builder, live template editor and much more
- **Themes & plugins** — one-click ZIP install, one-click core/theme/plugin updates, hook/filter API
- **Built-in i18n** — English, French, Spanish out of the box, front-end and admin can be run in different languages.
- **Externally security-audited**

Whether you run portfolio sites, documentation sites, business sites, personal blogs, Synaptik CMS is ideal for any project where simplicity and load speed matter. It is designed to run perfectly on any shared hosting environment.

---

## Installation

No Composer. No npm. No database setup.

1. Download the [latest release ZIP](https://synaptikcms.com/download.php?f=synaptik-cms)
2. Extract and upload the files to your server
3. Visit `yourdomain.com/install.php` (or `yourdomain.com/subfolder/install.php`) and create your account.

**That's it.** You're running.

> ⚠️ Always run `install.php` before using the CMS. See the [Installation Guide](https://docs.synaptikcms.com/getting-started/#toc-installing-your-site) for details.

**Note:** The default install package ships with the default theme (Mono) and a Starter theme as a base to build you own. 
Free, clean, responsive themes are available on the [official themes page](https://synaptikcms.com/themes/), and official plugins on the [plugins page](https://synaptikcms.com/plugins/).

---

## Highlights

**Content** 
- WYSIWYG & Markdown editors 
- Drafts with autosave 
- Scheduled publication 
- Revisions history 
- Hierarchical categories
- Tags 
- Custom fields 
- 3 default content types (Articles, Pages, Projects, can all be renamed) 
- Custom content types
- Image galleries (grid/masonry/justified/carousel) 
- Shortcodes (`[toc]`, `[gallery]`, `[callout]`, `[contact_form]`, ...)

**Admin panel** 
- Drag-and-drop media manager with auto-compression 
- Batch image optimizer 
- Menu builder 
- Live template editor with auto-backup 
- SEO overview tool
- Sitemap generator 
- One-click ZIP backup/restore 
- One-click updates for core, themes and plugins

**Developer** 
- Hook/filter theme API, partials for article & project cards 
- Child themes 
- Self-contained plugin system, zero core edits required 
- Meta tags, Open Graph, LLMS.txt, JSON-LD, RSS out of the box 
- Per-request cache, split-file item pages

→ Full feature reference at [https://docs.synaptikcms.com/](https://docs.synaptikcms.com/)

---

## Requirements

| Requirement | Details |
|---|---|
| **PHP** | 8.3+ |
| **Server** | Apache with `mod_rewrite` (Nginx works, but is not officially supported) |
| **Database** | None |
| **Extensions** | `json`, `mbstring`, `hash`, `session`, `pcre`, `filter`, `fileinfo`, `gd` (with JPEG/PNG) |
| **Recommended** | `ZipArchive` — for theme/plugin uploads and automatic updates |
| **Write access** | `/`, `/data/`, `/files/`, `/bckps/`, `/admin/`, `/theme/`, `/plugins/` |

Full requirements and the filesystem permissions checklist: see the [Installation Guide](https://docs.synaptikcms.com/getting-started/#toc-installation).

An Nginx sample config ships as `nginx.conf.example`, but Nginx is **not officially supported** — it's provided as a starting point and isn't tested against releases. Note that `.htaccess` files have no effect on Nginx, so the directory protections they provide must be ported from the sample config yourself.

---

## Theming

Themes live in `/theme/{theme-name}/`. Customize yours with child theme in `/theme/child_theme/{theme-name}/`.

A minimal theme requires:

```
theme/
└── my-theme/
    ├── css/
    │   └── style.css
    ├── header.php
    ├── footer.php
    └── home.php
```

The Theme API exposes hooks (`add_action`), filters (`add_filter`), and helpers (`render_site_logo`, `render_header_scripts`, `render_navigation`, etc.). Ships with a default theme, `Mono` and a minimal reference theme, `Starter` as a base to develop your own.
More themes at https://synaptikcms.com/themes/. Full [theming guides](https://synaptikcms.com/docs/category/theming/).

---

## Plugins

Plugins live in `/plugins/{plugin-name}/`, self-contained with their own routing, data storage and admin screens — no core file edits required. Install by uploading a `.zip` from **Admin → Plugins**, activate and deactivate with one click. 
Official plugins at [synaptikcms.com/plugins](https://synaptikcms.com/plugins/). 
Full [Plugin developer documentation](https://docs.synaptikcms.com/category/plugins/).

---

## License

MIT — free for personal and commercial use. See [LICENSE.md](LICENSE.md).

---

## Contributing

Issues and pull requests are welcome. Please open an issue before submitting a large PR to discuss the change.

---

<div align="center">
Made with ❤️ by <a href="https://github.com/synaptikcms">@synaptikcms</a>
</div>
