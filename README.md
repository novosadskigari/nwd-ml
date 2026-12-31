# NWD ML — Multilingual CMS Suite for WordPress

Lightweight, high-performance multilingual CMS suite for WordPress built for **PHP 7.4–8.5+** and **WordPress 5.8–6.x+**, featuring **automatic one-click migration from WPML** and **zero frontend database writes**.

Designed as a clean, drop-in replacement for bloated legacy WPML installations (WPML Multilingual CMS + String Translation + Translation Management + Media Translation + Sticky Links + CMS Nav).

---

## Why NWD ML?

Legacy WPML creates 20+ database tables and logs hundreds of thousands of rows into `icl_string_pages` on frontend requests, often causing shared hosting database restrictions and memory spikes.

**NWD ML** replaces all of that with:
- **3 compact, indexed database tables** (`nwd_ml_languages`, `nwd_ml_translations`, `nwd_ml_strings`)
- **Per-request in-memory caching** — 0 redundant queries and **0 frontend DB writes**
- **Built-in WPML Auto-Migrator** — preserves every language, `trid` link, menu pair, media link, and translated string automatically on activation
- **Full WPML Compatibility Layer** — provides `global $sitepress`, `ICL_LANGUAGE_CODE`, `wpml_*` filters, `icl_object_id()`, `icl_get_languages()`, `icl_t()`, and `text_icl` widgets so existing themes and plugins (Yoast SEO, Multi Rating, WPBakery, Gravity Forms, etc.) keep working out of the box

---

## Included Modules

| Module | Replaces | Key Features |
| :--- | :--- | :--- |
| **Core CMS & Router** | WPML Multilingual CMS | URL prefix routing (`/sr/`, `/de/`, etc.), locale switching, front page translation, query filtering, translated nav menus & nav widgets, `hreflang` SEO tags, Yoast canonical support, localized WP REST API (`/sr/wp-json/wp/v2/`) |
| **Language Switcher** | WPML Language Switcher | Menu flag dropdown switcher, `[nwd_ml_switcher]` (and `[wpml_language_switcher]`) shortcode, sidebar widget |
| **String Translation** | WPML String Translation | Admin string manager + `gettext` filter (read-only memory cache) + `text_icl` multilingual text widget |
| **Translation Management** | WPML Translation Management | Editor language/translation metabox, 1-click "+ Create Translation" draft generator (copies template, parent translation, featured image), admin list language column & filter tabs, full Pages Translation Matrix |
| **Sticky Links** | WPML Sticky Links | Resolves `/?page_id=` and `/?p=` links dynamically to pretty permalinks + 1-click bulk DB converter |
| **Media Translation** | WPML Media Translation | Language tracking for attachments without duplicating files on disk |
| **CMS Navigation** | WPML CMS Nav | Language-aware breadcrumbs (`[nwd_ml_breadcrumbs]`), hierarchical sidebar page-tree widget & shortcode (`[nwd_ml_sidebar_nav]`), legacy `icl_navigation_*` hooks |
| **WPML Migrator** | — | Automatic migration on activation + manual re-run & optional "Drop Legacy WPML Tables" cleanup tool |

---

## Installation

### Option A: WordPress Admin (ZIP)
1. Download `nwd-ml.zip` from Releases (or zip the `nwd-ml/` directory).
2. In WordPress go to **Plugins → Add New → Upload Plugin** and upload `nwd-ml.zip`.
3. Activate **NWD ML — Multilingual CMS Suite**.

### Option B: Git / Manual Deploy
```bash
cd wp-content/plugins/
git clone <your-repo-url> nwd-ml
```
Then activate **NWD ML — Multilingual CMS Suite** in WordPress Admin.

---

## Migrating from WPML

1. **Create a full database backup** before migrating.
2. Upload **NWD ML** to `wp-content/plugins/nwd-ml/`.
3. Deactivate the legacy WPML plugins (`WPML Multilingual CMS` and add-ons) and activate **NWD ML**.
4. **NWD ML** automatically detects `*_icl_translations`, `*_icl_languages`, `*_icl_locale_map`, and `*_icl_string_translations`, creates the 3 `*_nwd_ml_*` tables, and migrates all languages, translation groups (`trid`), menus, media links, and translated strings.
5. Clear your page cache (LiteSpeed, Swift, etc.) and verify your site pages, language switcher, menus, and `hreflang` tags.
6. Go to **WP-Admin → NWD ML → Overview & Migration** to review migration stats and optionally click **Drop Legacy WPML Tables** to reclaim database space.

---

## Shortcodes

- `[nwd_ml_switcher show_flags="1" show_names="1"]` — Renders a language switcher list.
- `[nwd_ml_breadcrumbs separator=" &raquo; "]` — Renders language-aware page breadcrumbs.
- `[nwd_ml_sidebar_nav]` — Renders hierarchical sibling/child page navigation for the current section.

---

## Directory Structure

```text
nwd-ml/
├── nwd-ml.php                           # Main plugin bootstrap & lifecycle hooks
├── assets/
│   ├── css/nwd-ml.css                   # Switcher & CMS Nav styles
│   └── flags/                           # Country flag icons (en.png, sr.png, ...)
└── includes/
    ├── class-nwd-ml-db.php              # 3-table schema & in-memory cache layer
    ├── class-nwd-ml-router.php          # URL prefix routing, query filters, REST API, hreflang
    ├── class-nwd-ml-switcher.php        # Menu switcher, shortcode & widget
    ├── class-nwd-ml-strings.php         # String Translation & text_icl widget
    ├── class-nwd-ml-sticky-links.php    # Sticky link resolver & DB converter
    ├── class-nwd-ml-media.php           # Media translation tracker
    ├── class-nwd-ml-cms-nav.php         # Breadcrumbs & sidebar page-tree nav
    ├── class-nwd-ml-tm.php              # Editor metabox, list columns & 1-click translation
    ├── class-nwd-ml-migrator.php        # Automatic WPML -> NWD ML migrator & cleanup
    ├── class-nwd-ml-compat.php          # WPML hooks, functions & global $sitepress shim
    └── class-nwd-ml-admin.php           # WP-Admin dashboard UI
```

---

## Requirements

- WordPress `5.8+`
- PHP `7.4+` (tested on PHP `8.5`)
- MySQL `5.7+` / MariaDB `10.3+`

---

## Author & License

Built by [Nice Work Done](https://www.niceworkdone.com).  
Proprietary / Internal — [Nice Work Done](https://www.niceworkdone.com).
