# WP Static Forge

A WordPress plugin that generates a **full static version** of a WordPress site, with configurable options to **capture dynamic elements or leave them blank**.

- URL discovery from posts, pages, custom post types, categories/tags/custom taxonomies, post type and date archives, author archives, the front page, feeds and the WordPress XML sitemap, plus recursive internal-link crawling and custom extra/excluded URLs.
- Asset harvesting: stylesheets, scripts, images (`src`, `srcset`, `data-src`, `data-lazy-src`), `<picture><source>`, video/audio/posters, inline styles and `<style>` blocks, CSS `url(...)` and `@import` (including fonts referenced from CSS), favicons/touch icons, manifests, uploads, and optional extra CDN hosts.
- URL rewriting modes: **relative**, **root-relative**, or a **custom destination base URL** (GitHub Pages project sites, Cloudflare Pages, S3, Netlify, ...).
- Output: local directory, downloadable `.zip`, or both. Builds run in batches (admin AJAX, with WP-Cron as a fallback) with live progress and a build log.
- Dynamic element handling per element type and via custom CSS/XPath rules (see below).
- Admin UI under **Tools > Static Forge** and WP-CLI commands.

## Installation

1. Download or clone this repository into `wp-content/plugins/wp-static-forge`.
2. Activate **WP Static Forge** on the Plugins screen.
3. Open **Tools > Static Forge**.

Requires WordPress 6.0+ and PHP 7.4+. `ext-zip` is optional: a pure-PHP ZIP writer is used when it is missing.

## Dynamic elements

Each built-in element type and each custom rule can use one of three modes:

| Mode | Effect |
| --- | --- |
| **Capture** | Keep the HTML exactly as rendered at generation time. |
| **Leave blank** | Either *empty* the element's inner HTML (keeping the wrapper and its attributes for layout) or *strip* the element node completely. |
| **Static placeholder** | Replace the element's inner HTML with your own fallback HTML/text. |

Built-in presets:

| Preset | Selectors | Default |
| --- | --- | --- |
| Admin bar & edit links | `#wpadminbar`, `.post-edit-link` | blank (strip) |
| Comments & comment forms | `#comments`, `.comments-area`, `#respond`, `.comment-respond` | capture |
| Search forms & widgets | `form[role="search"]`, `.wp-block-search`, `.widget_search`, `form.search-form` | capture |
| Contact & interactive forms | `.wpcf7`, `.wpforms-container`, `.gform_wrapper`, `.nf-form-cont`, `form:not([role="search"]):not(.search-form)` | capture |
| Login / account / cart | `a[href*="wp-login.php"]`, `#loginform`, `.widget_shopping_cart`, `.widget_shopping_cart_content`, `.wc-block-mini-cart`, `.woocommerce-cart-form`, ... | blank (strip) |
| Dynamic `<head>` links | REST API, JSON/oEmbed alternates, `EditURI`, `wlwmanifest`, `pingback`, `shortlink`, `meta[name="generator"]` | blank (strip) |
| Nonce fields | `input[name="_wpnonce"]`, `input[name$="nonce"]`, `input[id$="nonce"]`, `input[name="_wp_http_referer"]` | blank (strip) |

Custom rules accept a CSS selector or an XPath expression and are applied after the presets.

HTML is processed with PHP `DOMDocument`/`DOMXPath` with UTF-8-safe loading and serialization (including HTML5 void elements such as `<source>` that libxml does not treat as empty). CSS selectors are converted to XPath by the bundled converter, which supports type, `*`, `#id`, `.class`, attribute selectors (`=`, `~=`, `|=`, `^=`, `$=`, `*=`, `i` flag), combinators (descendant, `>`, `+`, `~`), groups, and pseudo-classes such as `:not()`, `:nth-child()`, `:first-child`, `:last-child` and `:empty`.

## Output layout

Pretty permalinks are exported as directories with `index.html`:

    /                -> index.html
    /about/          -> about/index.html
    /category/news/  -> category/news/index.html
    /feed/           -> feed/index.xml
    /wp-sitemap.xml  -> wp-sitemap.xml

Assets keep their site paths (`wp-content/...`, `wp-includes/...`). A `wpsf-manifest.json` describing the build is written to the export root.

The default output directory is `wp-content/uploads/wp-static-forge/export`; ZIP archives go to `wp-content/uploads/wp-static-forge/zips/`. The plugin folder under uploads is protected with `.htaccess`/`web.config` deny rules; ZIPs are downloaded through the admin screen (capability + nonce checked).

## WP-CLI

    wp static-forge generate [--output-dir=<dir>] [--zip] [--zip-only] \
        [--url-mode=<relative|root|absolute>] [--base-url=<url>] \
        [--dynamic-mode=<capture|blank|placeholder>] [--blank=<empty|strip>] [--batch=<n>]
    wp static-forge status [--format=json]
    wp static-forge cancel
    wp static-forge history
    wp static-forge settings

## Architecture

    wp-static-forge.php            Plugin bootstrap, header, autoloader, lifecycle hooks
    uninstall.php                  Cleanup on uninstall
    includes/
      class-plugin.php             Hook wiring
      class-activator.php          Activation/deactivation
      class-settings.php           Defaults, storage, sanitization
      class-storage.php            Export paths, safe path handling, file writing
      class-generator.php          Batched build engine, state, progress, logs, history
      class-url-discovery.php      Seed URL discovery and allow/exclude rules
      class-html-processor.php     Page processing: dynamic elements + URL rewriting
      class-dynamic-elements.php   Presets, rules, capture/blank/placeholder modes
      class-css-selector.php       CSS selector to XPath converter
      class-dom.php                UTF-8 DOM loading/saving helpers
      class-asset-extractor.php    Asset and link extraction from HTML/CSS
      class-path-mapper.php        URL to file mapping and URL rewriting modes
      class-url-helper.php         URL resolution/normalization utilities
      class-zip-exporter.php       ZIP creation (ZipArchive or pure-PHP writer)
      cli/class-command.php        WP-CLI commands
    admin/
      class-admin-page.php         Admin screen, settings save, AJAX, ZIP download
      views/{generate,settings,history}.php
      css/admin.css, js/admin.js
    tests/run.php                  Standalone test suite (no WordPress needed)

## Development and tests

    # Lint
    find . -name '*.php' -exec php -l {} \;

    # Tests
    php tests/run.php

## License

GPL-2.0-or-later. Copyright Isaac Domini.
