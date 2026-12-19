=== WP Static Forge ===
Contributors: isaacdomini
Tags: static, export, static site generator, html
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generate a full static version of your WordPress site, with options to capture dynamic elements or leave them blank.

== Description ==

WP Static Forge crawls your WordPress site and writes a static copy that can be hosted anywhere: GitHub Pages, Cloudflare Pages, Netlify, S3, or any plain web server.

Features:

* Discovers posts, pages, custom post types, categories, tags, custom taxonomies, archives, the front page, feeds and the XML sitemap, and follows internal links recursively.
* Extra URLs and exclude patterns.
* Downloads CSS, JS, images (including srcset and lazy-loaded images), fonts, favicons and uploads, and follows CSS url() references.
* Relative, root-relative or custom destination base URL rewriting.
* Directory and/or ZIP output, batched processing with live progress and logs.
* Dynamic element handling per element type and with custom CSS/XPath rules: capture the rendered HTML, leave it blank (empty the wrapper or strip the element), or insert a static placeholder.
* Presets for comments, search forms, contact forms, the admin bar and edit links, login/account/cart widgets, dynamic head links and nonce fields.
* WP-CLI support.

== Installation ==

1. Upload the plugin folder to /wp-content/plugins/.
2. Activate the plugin.
3. Go to Tools > Static Forge.

== Frequently Asked Questions ==

= Where are exports stored? =

In wp-content/uploads/wp-static-forge/ by default. You can choose another directory inside uploads or wp-content.

= Can I use WP-CLI? =

Yes: wp static-forge generate --zip --url-mode=relative

== Changelog ==

= 1.0.0 =
* Initial release.
