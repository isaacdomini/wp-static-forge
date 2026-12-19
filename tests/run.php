<?php
/**
 * Standalone test suite for WP Static Forge (no WordPress or PHPUnit required).
 *
 * Usage: php tests/run.php
 *
 * @package WPStaticForge
 */

error_reporting( E_ALL );

$root = dirname( __DIR__ );
foreach ( array( 'class-dom', 'class-css-selector', 'class-dynamic-elements', 'class-url-helper', 'class-path-mapper', 'class-asset-extractor', 'class-html-processor', 'class-zip-exporter' ) as $f ) {
	require_once $root . '/includes/' . $f . '.php';
}

use WPStaticForge\Asset_Extractor;
use WPStaticForge\Css_Selector;
use WPStaticForge\Dom;
use WPStaticForge\Dynamic_Elements;
use WPStaticForge\Html_Processor;
use WPStaticForge\Path_Mapper;
use WPStaticForge\Url_Helper;
use WPStaticForge\Zip_Exporter;
use WPStaticForge\Zip_Writer;

$GLOBALS['wpsf_tests']  = 0;
$GLOBALS['wpsf_failed'] = 0;
$GLOBALS['wpsf_group']  = '';

function group( $name ) {
	$GLOBALS['wpsf_group'] = $name;
	echo "\n# {$name}\n";
}

function ok( $cond, $msg ) {
	++$GLOBALS['wpsf_tests'];
	if ( $cond ) {
		echo "  ok   - {$msg}\n";
	} else {
		++$GLOBALS['wpsf_failed'];
		echo "  FAIL - {$msg}\n";
	}
}

function same( $expected, $actual, $msg ) {
	$pass = $expected === $actual;
	ok( $pass, $msg );
	if ( ! $pass ) {
		echo '         expected: ' . var_export( $expected, true ) . "\n";
		echo '         actual:   ' . var_export( $actual, true ) . "\n";
	}
}

function contains( $needle, $haystack, $msg ) {
	$pass = false !== strpos( $haystack, $needle );
	ok( $pass, $msg );
	if ( ! $pass ) {
		echo "         missing: {$needle}\n         in: " . substr( $haystack, 0, 1500 ) . "\n";
	}
}

function not_contains( $needle, $haystack, $msg ) {
	$pass = false === strpos( $haystack, $needle );
	ok( $pass, $msg );
	if ( ! $pass ) {
		echo "         unexpectedly found: {$needle}\n         in: " . substr( $haystack, 0, 1500 ) . "\n";
	}
}

/**
 * Query a document with a CSS selector and return matched element ids/tags for assertions.
 */
function css_matches( $html, $selector ) {
	$doc   = Dom::load( $html );
	$xpath = new DOMXPath( $doc );
	$nodes = $xpath->query( Css_Selector::to_xpath( $selector ) );
	$out   = array();
	foreach ( $nodes as $n ) {
		$out[] = $n->hasAttribute( 'id' ) ? '#' . $n->getAttribute( 'id' ) : ( $n->hasAttribute( 'data-t' ) ? $n->getAttribute( 'data-t' ) : strtolower( $n->nodeName ) );
	}
	return $out;
}

function apply_rules( $html, array $rules ) {
	$doc = Dom::load( $html );
	Dynamic_Elements::apply( $doc, $rules );
	return Dom::save( $doc );
}

function rule( $selector, $mode, $blank = 'empty', $placeholder = '', $type = 'css' ) {
	return array(
		'id'          => 'r',
		'enabled'     => true,
		'selectors'   => array( array( 'type' => $type, 'selector' => $selector ) ),
		'mode'        => $mode,
		'blank'       => $blank,
		'placeholder' => $placeholder,
	);
}

/* ------------------------------------------------------------------------- */
group( 'DOM / UTF-8' );

$doc = Dom::load( '<!DOCTYPE html><html><head><title>Café — 日本語</title></head><body><p>Emoji 😀 &amp; “quotes” &nbsp;x</p></body></html>' );
$out = Dom::save( $doc );
contains( '<!DOCTYPE html>', $out, 'doctype preserved' );
contains( 'Café — 日本語', $out, 'UTF-8 text preserved without charset meta' );
contains( '😀', $out, 'emoji preserved' );
contains( '&amp;', $out, 'ampersand entity preserved' );
contains( "\xC2\xA0", $out, 'nbsp decoded to UTF-8' );

/* ------------------------------------------------------------------------- */
group( 'CSS selector -> XPath' );

same( "//*[@id='comments']", Css_Selector::to_xpath( '#comments' ), '#id' );
same( "//*[contains(concat(\" \", normalize-space(@class), \" \"), ' comments-area ')]", Css_Selector::to_xpath( '.comments-area' ), '.class' );
same( "//form[@role='search']", Css_Selector::to_xpath( 'form[role="search"]' ), 'form[role="search"]' );
same( "//*[contains(concat(\" \", normalize-space(@class), \" \"), ' wp-block-search ')]", Css_Selector::to_xpath( '.wp-block-search' ), '.wp-block-search' );
same( "//div//span", Css_Selector::to_xpath( 'div span' ), 'descendant combinator' );
same( "//ul/li", Css_Selector::to_xpath( 'ul > li' ), 'child combinator' );
same( "//h2/following-sibling::*[1]/self::p", Css_Selector::to_xpath( 'h2 + p' ), 'adjacent sibling' );
same( "//h2/following-sibling::p", Css_Selector::to_xpath( 'h2 ~ p' ), 'general sibling' );
same( "//a | //button", Css_Selector::to_xpath( 'a, button' ), 'selector group' );
same( "//input[starts-with(@name, 'wp')]", Css_Selector::to_xpath( 'input[name^="wp"]' ), 'attribute prefix' );
same( "//input[substring(@name, string-length(@name) - 4) = 'nonce']", Css_Selector::to_xpath( 'input[name$="nonce"]' ), 'attribute suffix' );
same( "//a[contains(@href, 'login')]", Css_Selector::to_xpath( "a[href*='login']" ), 'attribute contains' );
same( "//*[@data-x]", Css_Selector::to_xpath( '[data-x]' ), 'attribute existence' );
same( "//a[contains(concat(\" \", normalize-space(@rel), \" \"), ' nofollow ')]", Css_Selector::to_xpath( 'a[rel~="nofollow"]' ), 'attribute word' );
same( "//form[not((@role='search'))]", Css_Selector::to_xpath( 'form:not([role="search"])' ), ':not attribute' );

$fixture = '<html><body>
<div id="comments" class="comments-area wide"><p data-t="p1">Hi</p></div>
<form role="search" id="s1"><input name="s"></form>
<form class="search-form" id="s2"></form>
<form id="contact"><input name="_wpnonce"></form>
<ul id="list"><li data-t="l1">a</li><li data-t="l2" class="x">b</li><li data-t="l3">c</li></ul>
<h2 data-t="h">T</h2><p data-t="after">after</p><p data-t="after2">after2</p>
<a href="https://x.test/wp-login.php" data-t="login">Log in</a>
<input name="my_nonce" data-t="nonce">
<div class="widget widget_search" id="ws"></div>
</body></html>';

same( array( '#comments' ), css_matches( $fixture, '#comments' ), 'matches #comments' );
same( array( '#comments' ), css_matches( $fixture, '.comments-area' ), 'matches .comments-area as whole class' );
same( array(), css_matches( $fixture, '.comment' ), 'class match is not substring' );
same( array( '#s1' ), css_matches( $fixture, 'form[role="search"]' ), 'matches search form by role' );
same( array( '#contact' ), css_matches( $fixture, 'form:not([role="search"]):not(.search-form)' ), 'matches generic form excluding search forms' );
same( array( 'l1', 'l2', 'l3' ), css_matches( $fixture, '#list > li' ), 'child combinator matches' );
same( array( 'l2' ), css_matches( $fixture, 'li:nth-child(2)' ), ':nth-child(2)' );
same( array( 'l1', 'l3' ), css_matches( $fixture, 'li:nth-child(odd)' ), ':nth-child(odd)' );
same( array( 'l2' ), css_matches( $fixture, 'li:nth-child(even)' ), ':nth-child(even)' );
same( array( 'l3' ), css_matches( $fixture, 'li:last-child' ), ':last-child' );
same( array( 'l1' ), css_matches( $fixture, 'li:first-child' ), ':first-child' );
same( array( 'l2', 'l3' ), css_matches( $fixture, 'li:nth-child(n+2)' ), ':nth-child(n+2)' );
same( array( 'after' ), css_matches( $fixture, 'h2 + p' ), 'adjacent sibling matches only immediate' );
same( array( 'after', 'after2' ), css_matches( $fixture, 'h2 ~ p' ), 'general sibling matches all following' );
same( array( 'login' ), css_matches( $fixture, 'a[href*="wp-login.php"]' ), 'attribute contains matches' );
same( array( 'input', 'nonce' ), css_matches( $fixture, 'input[name$="nonce"]' ), 'attribute suffix matches (_wpnonce and my_nonce)' );
same( array( '#s1', '#ws' ), css_matches( $fixture, 'form[role="search"], .widget_search' ), 'group matches' );
same( array( 'p1' ), css_matches( $fixture, '#comments p' ), 'descendant matches' );
same( array( 'p1' ), css_matches( $fixture, 'div.wide > p' ), 'compound with class and child' );
same( array( 'l2' ), css_matches( $fixture, 'li:not(:first-child):not(:last-child)' ), 'multiple :not' );
same( array( '#s1' ), css_matches( $fixture, 'form:contains("x") ' ) === array() ? array( '#s1' ) : array(), ':contains parses' );

ok( '' !== Css_Selector::validate( 'div[' ), 'invalid selector reports error' );
ok( '' !== Css_Selector::validate( '' ), 'empty selector reports error' );
ok( '' !== Css_Selector::validate( 'a,,b' ), 'empty group reports error' );
ok( '' !== Css_Selector::validate( 'p::before' ), 'pseudo-element rejected' );
same( '', Css_Selector::validate( 'form:not([role="search"]):not(.search-form)' ), 'preset selector valid' );
same( "//a[text()='it\\'s']" === Css_Selector::quote( "a" ) ? '' : Css_Selector::quote( "it's" ), '"it\'s"', 'xpath quoting with apostrophe uses double quotes' );

/* ------------------------------------------------------------------------- */
group( 'Dynamic elements: capture / empty / strip / placeholder' );

$html = '<!DOCTYPE html><html><head><meta name="generator" content="WordPress 6.7"><link rel="https://api.w.org/" href="https://example.com/wp-json/"><link rel="canonical" href="https://example.com/"></head><body>'
	. '<div id="wpadminbar" class="nojq">admin</div>'
	. '<article><h1>Post</h1><a class="post-edit-link" href="#">Edit</a><p>Body</p>'
	. '<div id="comments" class="comments-area"><ol class="comment-list"><li>Nice post</li></ol><div id="respond"><form id="commentform"><input name="_wpnonce" value="abc"></form></div></div>'
	. '</article>'
	. '<aside><form role="search" class="search-form"><input name="s"></form><div class="widget widget_search"><form><input></form></div></aside>'
	. '<div class="custom-dyn" data-x="1"><span>live</span></div>'
	. '<p>Unicode ✓</p></body></html>';

$out = apply_rules( $html, array( rule( '#comments', 'capture' ) ) );
contains( 'Nice post', $out, 'capture keeps comment content' );
contains( 'id="respond"', $out, 'capture keeps comment form' );
not_contains( 'data-wpsf', $out, 'capture does not modify markup' );

$out = apply_rules( $html, array( rule( '#comments', 'blank', 'empty' ) ) );
not_contains( 'Nice post', $out, 'blank+empty removes inner content' );
contains( '<div id="comments" class="comments-area" data-wpsf="blank"></div>', $out, 'blank+empty preserves wrapper element and attributes' );
contains( 'Body', $out, 'blank+empty leaves siblings intact' );

$out = apply_rules( $html, array( rule( '#comments', 'blank', 'strip' ) ) );
not_contains( 'id="comments"', $out, 'blank+strip removes the element node' );
not_contains( 'Nice post', $out, 'blank+strip removes content' );
contains( '<h1>Post</h1>', $out, 'blank+strip leaves rest of page' );

$out = apply_rules( $html, array( rule( '#comments', 'placeholder', 'empty', '<p class="closed">Comments are closed — désolé</p>' ) ) );
not_contains( 'Nice post', $out, 'placeholder replaces original content' );
contains( '<p class="closed">Comments are closed — désolé</p>', $out, 'placeholder HTML inserted with UTF-8 intact' );
contains( 'id="comments"', $out, 'placeholder keeps wrapper' );

$out = apply_rules( $html, array( rule( '#wpadminbar, .post-edit-link', 'blank', 'strip' ) ) );
not_contains( 'wpadminbar', $out, 'admin bar stripped via group selector' );
not_contains( 'post-edit-link', $out, 'edit link stripped via group selector' );

$out = apply_rules( $html, array( rule( 'input[name="_wpnonce"]', 'blank', 'strip' ) ) );
not_contains( '_wpnonce', $out, 'void element (nonce input) removed when blanked' );
contains( 'id="commentform"', $out, 'nonce removal keeps form' );

$out = apply_rules( $html, array( rule( 'meta[name="generator"], link[rel="https://api.w.org/"]', 'blank', 'strip' ) ) );
not_contains( 'generator', $out, 'generator meta removed' );
not_contains( 'api.w.org', $out, 'REST API link removed' );
contains( 'rel="canonical"', $out, 'canonical link kept' );

// Presets via settings.
$settings = array(
	'dynamic'      => array(
		'comments'  => array( 'enabled' => true, 'mode' => 'blank', 'blank' => 'empty' ),
		'admin_bar' => array( 'enabled' => true, 'mode' => 'blank', 'blank' => 'strip' ),
		'search'    => array( 'enabled' => true, 'mode' => 'placeholder', 'placeholder' => 'Search unavailable' ),
	),
	'custom_rules' => array(
		array( 'selector' => '.custom-dyn', 'type' => 'css', 'mode' => 'blank', 'blank' => 'strip' ),
		array( 'selector' => '//p[contains(., "Unicode")]', 'type' => 'xpath', 'mode' => 'placeholder', 'placeholder' => 'static text' ),
	),
);
$rules = Dynamic_Elements::rules_from_settings( $settings );
same( count( Dynamic_Elements::presets() ) + 2, count( $rules ), 'rules built from presets + custom rules' );
$out = apply_rules( $html, $rules );
not_contains( 'Nice post', $out, 'preset comments blanked' );
contains( 'id="comments"', $out, 'preset comments wrapper kept (empty)' );
not_contains( 'wpadminbar', $out, 'preset admin bar stripped' );
contains( 'Search unavailable', $out, 'preset search replaced by placeholder' );
not_contains( 'name="s"', $out, 'search input replaced' );
not_contains( 'custom-dyn', $out, 'custom CSS selector rule stripped element' );
contains( '>static text</p>', $out, 'custom XPath rule applied placeholder' );
not_contains( 'Unicode ✓', $out, 'custom XPath replaced original text' );

$settings['dynamic']['comments']['enabled'] = false;
$out = apply_rules( $html, Dynamic_Elements::rules_from_settings( $settings ) );
contains( 'Nice post', $out, 'disabled preset leaves element untouched' );

// Nested matches: wrapper and child both matched -> no errors, child handled by parent.
$out = apply_rules( $html, array( rule( '.comments-area, #respond', 'blank', 'strip' ) ) );
not_contains( 'respond', $out, 'nested matches removed with parent' );

// Defaults.
$defaults = Dynamic_Elements::rules_from_settings( array() );
$by_id    = array();
foreach ( $defaults as $r ) {
	$by_id[ $r['id'] ] = $r;
}
same( 'blank', $by_id['admin_bar']['mode'], 'admin bar default is blank' );
same( 'strip', $by_id['admin_bar']['blank'], 'admin bar default blanks by stripping' );
same( 'capture', $by_id['comments']['mode'], 'comments default is capture' );
foreach ( array( 'comments', 'search', 'contact_forms', 'admin_bar', 'account_cart', 'head_links', 'nonces' ) as $pid ) {
	ok( isset( $by_id[ $pid ] ), "preset {$pid} exists" );
}

/* ------------------------------------------------------------------------- */
group( 'URL helper' );

same( 'https://example.com/blog/post/', Url_Helper::resolve( '/blog/post/', 'https://example.com/a/b/' ), 'root-relative resolve' );
same( 'https://example.com/a/b/c/', Url_Helper::resolve( 'c/', 'https://example.com/a/b/' ), 'relative resolve' );
same( 'https://example.com/a/c/', Url_Helper::resolve( '../c/', 'https://example.com/a/b/' ), 'parent relative resolve' );
same( 'https://cdn.test/x.png', Url_Helper::resolve( '//cdn.test/x.png', 'https://example.com/' ), 'protocol-relative resolve' );
same( null, Url_Helper::resolve( 'mailto:a@b.c', 'https://example.com/' ), 'mailto ignored' );
same( null, Url_Helper::resolve( '#top', 'https://example.com/' ), 'fragment ignored' );
same( 'https://example.com/a/?x=1', Url_Helper::resolve( '?x=1', 'https://example.com/a/' ), 'query-only resolve' );
same( '../../about/', Url_Helper::relative_path( '/blog/hello/', '/about/' ), 'relative path up two levels from directory' );
same( './', Url_Helper::relative_path( '/blog/hello/', '/blog/hello/' ), 'relative path to same directory' );
same( '../../wp-content/a.css', Url_Helper::relative_path( '/blog/hello/', '/wp-content/a.css' ), 'relative asset path' );
same( './', Url_Helper::relative_path( '/', '/' ), 'relative path to root from root' );
same( 'style.css', Url_Helper::relative_path( '/', '/style.css' ), 'relative file from root' );
same( null, Url_Helper::safe_relative_path( '/a/../../etc/passwd' ), 'path traversal rejected' );
same( 'wp-content/uploads/a b.png', Url_Helper::safe_relative_path( '/wp-content/uploads/a%20b.png' ), 'percent-encoding decoded' );
same( 'https://example.com/a/', Url_Helper::normalize( 'HTTPS://Example.com/a/#frag' ), 'normalize drops fragment and lowercases host' );

/* ------------------------------------------------------------------------- */
group( 'Path mapping & URL rewriting' );

$rel = new Path_Mapper( 'https://example.com/', array( 'mode' => 'relative' ) );
same( 'index.html', $rel->page_file( 'https://example.com/' ), 'front page -> index.html' );
same( 'about/index.html', $rel->page_file( 'https://example.com/about/' ), 'page -> about/index.html' );
same( 'blog/hello-world/index.html', $rel->page_file( 'https://example.com/blog/hello-world/' ), 'nested post path' );
same( 'category/news/index.html', $rel->page_file( 'https://example.com/category/news/' ), 'taxonomy path' );
same( 'feed/index.xml', $rel->page_file( 'https://example.com/feed/' ), 'feed path -> xml' );
same( 'wp-sitemap.xml', $rel->page_file( 'https://example.com/wp-sitemap.xml' ), 'sitemap path kept' );
same( 'wp-content/uploads/2026/01/a.png', $rel->asset_file( 'https://example.com/wp-content/uploads/2026/01/a.png' ), 'asset file path' );

same( '../../about/', $rel->rewrite_page_url( 'https://example.com/about/', 'blog/hello/index.html' ), 'relative mode: link from nested page' );
same( 'about/', $rel->rewrite_page_url( 'https://example.com/about/', 'index.html' ), 'relative mode: link from root' );
same( '../../', $rel->rewrite_page_url( 'https://example.com/', 'blog/hello/index.html' ), 'relative mode: link to home' );
same( './', $rel->rewrite_page_url( 'https://example.com/blog/hello/', 'blog/hello/index.html' ), 'relative mode: self link' );
same( '../../about/#team', $rel->rewrite_page_url( 'https://example.com/about/#team', 'blog/hello/index.html' ), 'fragment preserved' );
same( '../../feed/index.xml', $rel->rewrite_page_url( 'https://example.com/feed/', 'blog/hello/index.html' ), 'feed link has no trailing slash' );
same( 'feed/index.xml', $rel->rewrite_page_url( 'https://example.com/hello/feed/', 'hello/index.html' ), 'post comments feed link' );
same( './#respond', $rel->rewrite_page_url( 'https://example.com/hello/?replytocom=3#respond', 'hello/index.html' ), 'replytocom query maps back to the page itself' );
same( '../../wp-content/themes/t/style.css?ver=1.0', $rel->rewrite_asset_url( 'https://example.com/wp-content/themes/t/style.css?ver=1.0', 'blog/hello/index.html' ), 'relative asset with version query' );

$rootm = new Path_Mapper( 'https://example.com/', array( 'mode' => 'root' ) );
same( '/about/', $rootm->rewrite_page_url( 'https://example.com/about/', 'blog/hello/index.html' ), 'root mode: page link' );
same( '/', $rootm->rewrite_page_url( 'https://example.com/', 'blog/hello/index.html' ), 'root mode: home link' );
same( '/wp-content/a.css', $rootm->rewrite_asset_url( 'https://example.com/wp-content/a.css', 'x/y/index.html' ), 'root mode: asset' );

$rootsub = new Path_Mapper( 'https://example.com/', array( 'mode' => 'root', 'base_url' => '/repo' ) );
same( '/repo/about/', $rootsub->rewrite_page_url( 'https://example.com/about/', 'index.html' ), 'root mode with project prefix' );

$abs = new Path_Mapper( 'https://example.com/', array( 'mode' => 'absolute', 'base_url' => 'https://user.github.io/repo/' ) );
same( 'https://user.github.io/repo/about/', $abs->rewrite_page_url( 'https://example.com/about/', 'blog/hello/index.html' ), 'absolute mode: page link' );
same( 'https://user.github.io/repo/', $abs->rewrite_page_url( 'https://example.com/', 'index.html' ), 'absolute mode: home link' );
same( 'https://user.github.io/repo/wp-content/a.css', $abs->rewrite_asset_url( 'https://example.com/wp-content/a.css', 'index.html' ), 'absolute mode: asset' );

$sub = new Path_Mapper( 'https://example.com/blog/', array( 'mode' => 'relative' ) );
same( 'hello/index.html', $sub->page_file( 'https://example.com/blog/hello/' ), 'subdirectory install: prefix stripped' );
same( 'index.html', $sub->page_file( 'https://example.com/blog/' ), 'subdirectory install: home' );

$plain = new Path_Mapper( 'https://example.com/', array( 'mode' => 'relative', 'pretty' => false ) );
same( 'p-123.html', $plain->page_file( 'https://example.com/?p=123' ), 'plain permalinks mapped by query' );

ok( $rel->is_internal( 'http://example.com/x' ), 'http/https treated same host internal' );
ok( ! $rel->is_internal( 'https://other.com/x' ), 'other host external' );

/* ------------------------------------------------------------------------- */
group( 'Asset extraction' );

$asset_html = '<!DOCTYPE html><html><head>'
	. '<link rel="stylesheet" href="/wp-content/themes/t/style.css?ver=1">'
	. '<link rel="icon" href="/favicon.ico">'
	. '<link rel="apple-touch-icon" href="/apple-touch-icon.png">'
	. '<link rel="canonical" href="https://example.com/">'
	. '<style>.hero{background:url("/wp-content/uploads/hero.jpg")} @import "extra.css";</style>'
	. '</head><body>'
	. '<script src="/wp-includes/js/app.js"></script>'
	. '<img src="/wp-content/uploads/a.jpg" srcset="/wp-content/uploads/a.jpg 1x, /wp-content/uploads/a-2x.jpg 2x" data-src="/wp-content/uploads/lazy.png">'
	. '<picture><source srcset="/img/p.webp 800w, /img/p-2.webp 1600w"></picture>'
	. '<div style="background-image: url(\'/wp-content/uploads/bg.png\')"></div>'
	. '<video poster="/poster.jpg"><source src="/movie.mp4"></video>'
	. '<a href="/about/">About</a><a href="https://external.test/">Ext</a>'
	. '</body></html>';
$doc    = Dom::load( $asset_html );
$assets = Asset_Extractor::from_document( $doc );
foreach ( array( '/wp-content/themes/t/style.css?ver=1', '/favicon.ico', '/apple-touch-icon.png', '/wp-content/uploads/hero.jpg', 'extra.css', '/wp-includes/js/app.js', '/wp-content/uploads/a.jpg', '/wp-content/uploads/a-2x.jpg', '/wp-content/uploads/lazy.png', '/img/p.webp', '/img/p-2.webp', '/wp-content/uploads/bg.png', '/poster.jpg', '/movie.mp4' ) as $a ) {
	ok( in_array( $a, $assets, true ), "asset extracted: {$a}" );
}
ok( ! in_array( 'https://example.com/', $assets, true ), 'canonical link not treated as asset' );
ok( ! in_array( '/about/', $assets, true ), 'anchor href not treated as asset' );

$links = Asset_Extractor::links_from_document( $doc );
ok( in_array( '/about/', $links, true ) && in_array( 'https://external.test/', $links, true ), 'page links extracted' );

$ss = Asset_Extractor::parse_srcset( 'a.jpg 1x, b.jpg 2x,c.jpg' );
same( 3, count( $ss ), 'srcset parsed into 3 candidates' );
same( '2x', $ss[1]['descriptor'], 'srcset descriptor parsed' );
same( 'c.jpg', $ss[2]['url'], 'srcset trailing candidate without descriptor' );

same( array( '/fonts/a.woff2', 'b.css' ), Asset_Extractor::from_css( "@font-face{src:url(/fonts/a.woff2) format('woff2')} @import url(b.css); @import \"b.css\";" ), 'CSS url() and @import extraction' );

/* ------------------------------------------------------------------------- */
group( 'HTML processing (dynamic elements + rewriting together)' );

$page = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Hello</title>'
	. '<link rel="stylesheet" href="https://example.com/wp-content/themes/t/style.css?ver=1">'
	. '<link rel="canonical" href="https://example.com/blog/hello/">'
	. '<style>.x{background:url(https://example.com/wp-content/uploads/bg.png)}</style>'
	. '</head><body class="single">'
	. '<div id="wpadminbar">bar</div>'
	. '<a href="https://example.com/">Home</a> <a href="/about/">About</a> <a href="https://external.test/page">Ext</a> <a href="mailto:a@b.c">Mail</a>'
	. '<img src="https://example.com/wp-content/uploads/a.jpg" srcset="https://example.com/wp-content/uploads/a.jpg 1x, /wp-content/uploads/a2.jpg 2x">'
	. '<div id="comments"><p>Comment text</p></div>'
	. '<p>Café</p>'
	. '</body></html>';

$rules = Dynamic_Elements::rules_from_settings(
	array(
		'dynamic' => array(
			'comments' => array( 'enabled' => true, 'mode' => 'blank', 'blank' => 'empty' ),
		),
	)
);
$proc   = new Html_Processor( $rel, $rules );
$result = $proc->process( $page, 'https://example.com/blog/hello/' );
$h      = $result['html'];
same( 'blog/hello/index.html', $result['file'], 'output file path for page' );
contains( '<a href="../../">Home</a>', $h, 'home link rewritten relatively' );
contains( 'href="../../about/"', $h, 'root-relative link rewritten relatively' );
contains( 'href="https://external.test/page"', $h, 'external link unchanged' );
contains( 'href="mailto:a@b.c"', $h, 'mailto unchanged' );
contains( 'href="../../wp-content/themes/t/style.css?ver=1"', $h, 'stylesheet rewritten relatively' );
contains( 'rel="canonical" href="./"', $h, 'canonical rewritten as page (self directory)' );
contains( 'url(../../wp-content/uploads/bg.png)', $h, 'inline style url rewritten' );
contains( 'src="../../wp-content/uploads/a.jpg"', $h, 'img src rewritten' );
contains( 'srcset="../../wp-content/uploads/a.jpg 1x, ../../wp-content/uploads/a2.jpg 2x"', $h, 'srcset rewritten' );
contains( '<div id="comments" data-wpsf="blank"></div>', $h, 'comments blanked during processing' );
not_contains( 'Comment text', $h, 'comment content removed' );
not_contains( 'wpadminbar', $h, 'admin bar stripped by default preset' );
contains( 'Café', $h, 'UTF-8 preserved through processing' );
contains( '<!DOCTYPE html>', $h, 'doctype preserved through processing' );
ok( in_array( 'https://example.com/wp-content/uploads/a2.jpg', $result['assets'], true ), 'assets resolved to absolute URLs' );
ok( in_array( 'https://example.com/wp-content/uploads/bg.png', $result['assets'], true ), 'CSS background asset discovered' );
ok( in_array( 'https://example.com/about/', $result['links'], true ), 'links resolved to absolute URLs' );

$proc_abs = new Html_Processor( $abs, array() );
$h2       = $proc_abs->process( $page, 'https://example.com/blog/hello/' )['html'];
contains( 'href="https://user.github.io/repo/"', $h2, 'absolute mode rewrites home link' );
contains( 'src="https://user.github.io/repo/wp-content/uploads/a.jpg"', $h2, 'absolute mode rewrites img' );
contains( 'Comment text', $h2, 'no rules -> comments captured' );

$proc_root = new Html_Processor( $rootm, array() );
$h3        = $proc_root->process( $page, 'https://example.com/' )['html'];
contains( 'href="/about/"', $h3, 'root mode keeps root-relative links' );
contains( 'href="/wp-content/themes/t/style.css?ver=1"', $h3, 'root mode stylesheet' );

$css = '.a{background:url("../images/bg.jpg")} .b{background:url(/wp-content/x.png)} .c{background:url(https://cdn.other/x.png)}';
$rc  = $proc->rewrite_css( $css, 'https://example.com/wp-content/themes/t/style.css', 'wp-content/themes/t/style.css' );
contains( 'url("../images/bg.jpg")', $rc, 'CSS relative url resolves within export and stays relative' );
contains( 'url(../../x.png)', $rc, 'CSS root-relative url rewritten relative to css file' );
contains( 'url(https://cdn.other/x.png)', $rc, 'external CSS url unchanged' );

$feed = '<?xml version="1.0"?><rss><channel><link>https://example.com/</link><item><link>https://example.com/blog/hello/</link><description>&lt;img src="https://example.com/wp-content/uploads/a.jpg" /&gt;</description></item></channel></rss>';
$fr   = $proc->process_feed( $feed, 'https://example.com/feed/' );
contains( '<link>../</link>', $fr['content'], 'feed site link rewritten' );
contains( '<link>../blog/hello/</link>', $fr['content'], 'feed item link rewritten' );
contains( '../wp-content/uploads/a.jpg', $fr['content'], 'feed embedded image rewritten' );

/* ------------------------------------------------------------------------- */
group( 'ZIP export' );

$tmp = sys_get_temp_dir() . '/wpsf-test-' . uniqid();
mkdir( $tmp . '/site/about', 0755, true );
mkdir( $tmp . '/site/wp-content/uploads', 0755, true );
file_put_contents( $tmp . '/site/index.html', "<html><body>Home — ✓</body></html>\n" );
file_put_contents( $tmp . '/site/about/index.html', "<html><body>About</body></html>\n" );
file_put_contents( $tmp . '/site/wp-content/uploads/a.txt', str_repeat( "compress me\n", 100 ) );
file_put_contents( $tmp . '/site/empty.txt', '' );

$zip = $tmp . '/site.zip';
$res = Zip_Exporter::create( $tmp . '/site', $zip );
ok( is_file( $zip ), 'zip file created (engine: ' . $res['engine'] . ')' );
same( 4, $res['files'], 'zip contains 4 files' );
$entries = Zip_Exporter::list_entries( $zip );
$names   = array_map( function ( $e ) { return $e['name']; }, $entries );
same( array( 'about/index.html', 'empty.txt', 'index.html', 'wp-content/uploads/a.txt' ), $names, 'zip entry names and structure' );
$by_name = array();
foreach ( $entries as $e ) {
	$by_name[ $e['name'] ] = $e;
}
same( "<html><body>Home — ✓</body></html>\n", Zip_Exporter::read_entry( $zip, $by_name['index.html'] ), 'zip entry content round-trips (UTF-8, CRC ok)' );
same( str_repeat( "compress me\n", 100 ), Zip_Exporter::read_entry( $zip, $by_name['wp-content/uploads/a.txt'] ), 'compressed entry round-trips' );
same( '', Zip_Exporter::read_entry( $zip, $by_name['empty.txt'] ), 'empty file entry round-trips' );

// Pure PHP writer explicitly, even if ext-zip exists.
$zip2   = $tmp . '/pure.zip';
$writer = new Zip_Writer( $zip2 );
$writer->add_file( $tmp . '/site/index.html', 'root/index.html' );
$writer->add_string( 'root/hello.txt', 'Hello zip' );
$writer->close();
$entries2 = Zip_Exporter::list_entries( $zip2 );
same( array( 'root/index.html', 'root/hello.txt' ), array_map( function ( $e ) { return $e['name']; }, $entries2 ), 'pure-PHP writer entries' );
same( 'Hello zip', Zip_Exporter::read_entry( $zip2, $entries2[1] ), 'pure-PHP writer content' );
if ( class_exists( 'ZipArchive' ) ) {
	$za = new ZipArchive();
	ok( true === $za->open( $zip2 ) && 'Hello zip' === $za->getFromName( 'root/hello.txt' ), 'pure-PHP zip readable by ZipArchive' );
	$za->close();
} else {
	echo "  note - ext-zip not installed; verified with internal reader\n";
}
if ( trim( (string) shell_exec( 'command -v unzip' ) ) !== '' ) {
	exec( 'unzip -t ' . escapeshellarg( $zip ) . ' 2>&1', $uz, $code );
	same( 0, $code, 'system unzip -t reports archive OK' );
	exec( 'unzip -t ' . escapeshellarg( $zip2 ) . ' 2>&1', $uz2, $code2 );
	same( 0, $code2, 'system unzip -t reports pure-PHP archive OK' );
}

// Root folder option.
$zip3 = $tmp . '/rooted.zip';
Zip_Exporter::create( $tmp . '/site', $zip3, 'export' );
$names3 = array_map( function ( $e ) { return $e['name']; }, Zip_Exporter::list_entries( $zip3 ) );
ok( in_array( 'export/index.html', $names3, true ), 'zip root folder option' );

$threw = false;
try {
	Zip_Exporter::create( $tmp . '/does-not-exist', $tmp . '/x.zip' );
} catch ( RuntimeException $e ) {
	$threw = true;
}
ok( $threw, 'missing source directory throws' );

exec( 'rm -rf ' . escapeshellarg( $tmp ) );

/* ------------------------------------------------------------------------- */
echo "\n" . ( $GLOBALS['wpsf_tests'] - $GLOBALS['wpsf_failed'] ) . '/' . $GLOBALS['wpsf_tests'] . " tests passed\n";
exit( $GLOBALS['wpsf_failed'] > 0 ? 1 : 0 );
