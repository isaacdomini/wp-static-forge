<?php
/**
 * HTML post-processing: dynamic elements, URL rewriting, asset discovery.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

/**
 * Processes a fetched HTML page into its static form.
 */
class Html_Processor {

	/**
	 * Path mapper.
	 *
	 * @var Path_Mapper
	 */
	private $mapper;

	/**
	 * Dynamic element rules.
	 *
	 * @var array
	 */
	private $rules;

	/**
	 * Options: remove_scripts_for_blank (n/a), rewrite_external_same_host handled by mapper.
	 *
	 * @var array
	 */
	private $options;

	/**
	 * URL attributes that reference navigable pages.
	 *
	 * @var array
	 */
	private $page_attrs = array(
		'a'      => array( 'href' ),
		'area'   => array( 'href' ),
		'iframe' => array( 'src' ),
		'form'   => array( 'action' ),
		'link'   => array( 'href' ),
	);

	/**
	 * Constructor.
	 *
	 * @param Path_Mapper $mapper  Mapper.
	 * @param array       $rules   Dynamic rules.
	 * @param array       $options Options.
	 */
	public function __construct( Path_Mapper $mapper, array $rules = array(), array $options = array() ) {
		$this->mapper  = $mapper;
		$this->rules   = $rules;
		$this->options = $options;
	}

	/**
	 * Process a page.
	 *
	 * @param string $html     HTML source.
	 * @param string $page_url Absolute URL the page was fetched from.
	 * @return array { html, assets: string[], links: string[], dynamic: array, file: string }
	 */
	public function process( $html, $page_url ) {
		$doc       = Dom::load( $html );
		$from_file = $this->mapper->page_file( $page_url );
		if ( null === $from_file ) {
			$from_file = 'index.html';
		}

		// Base href affects resolution.
		$base_url = $page_url;
		$xpath    = new \DOMXPath( $doc );
		$base_el  = $xpath->query( '//base[@href]' )->item( 0 );
		if ( $base_el ) {
			$resolved = Url_Helper::resolve( $base_el->getAttribute( 'href' ), $page_url );
			if ( $resolved ) {
				$base_url = $resolved;
			}
		}

		// Links discovered before dynamic-element removal so blanked areas still
		// contribute to crawl coverage consistently (we discover from original).
		$links = Asset_Extractor::links_from_document( $doc );

		$dynamic = Dynamic_Elements::apply( $doc, $this->rules );

		$assets = Asset_Extractor::from_document( $doc );

		$this->rewrite_document( $doc, $base_url, $from_file );

		if ( $base_el && $base_el->parentNode ) {
			// <base> would break rewritten relative URLs.
			$base_el->parentNode->removeChild( $base_el );
		}

		return array(
			'html'    => Dom::save( $doc ),
			'assets'  => $this->resolve_all( $assets, $base_url ),
			'links'   => $this->resolve_all( $links, $base_url ),
			'dynamic' => $dynamic,
			'file'    => $from_file,
		);
	}

	/**
	 * Process a feed (XML): rewrite internal URLs textually.
	 *
	 * @param string $xml      Feed XML.
	 * @param string $feed_url Feed URL.
	 * @return array { content, links }
	 */
	public function process_feed( $xml, $feed_url ) {
		$from_file = $this->mapper->page_file( $feed_url );
		$from_file = null === $from_file ? 'feed/index.xml' : $from_file;
		$self      = $this;
		$links     = array();
		$origin    = preg_quote( $this->mapper->origin(), '#' );
		$out       = preg_replace_callback(
			'#' . $origin . '(?:/[^\\s"\'<>\\]]*)?#i',
			static function ( $m ) use ( $self, $from_file, &$links ) {
				$url = html_entity_decode( $m[0], ENT_QUOTES | ENT_XML1, 'UTF-8' );
				if ( ! $self->mapper_ref()->is_internal( $url ) ) {
					return $m[0];
				}
				$links[] = $url;
				$new     = $self->rewrite_any( $url, $from_file );
				return null === $new ? $m[0] : htmlspecialchars( $new, ENT_XML1 | ENT_COMPAT, 'UTF-8' );
			},
			$xml
		);
		return array(
			'content' => $out,
			'links'   => array_values( array_unique( $links ) ),
		);
	}

	/**
	 * Expose mapper to closure.
	 *
	 * @return Path_Mapper
	 */
	public function mapper_ref() {
		return $this->mapper;
	}

	/**
	 * Rewrite any internal URL (page or asset) — used for feeds/sitemaps/CSS.
	 *
	 * @param string $abs_url   Absolute URL.
	 * @param string $from_file Containing file.
	 * @return string|null
	 */
	public function rewrite_any( $abs_url, $from_file ) {
		if ( $this->looks_like_asset( $abs_url ) ) {
			return $this->mapper->rewrite_asset_url( $abs_url, $from_file );
		}
		return $this->mapper->rewrite_page_url( $abs_url, $from_file );
	}

	/**
	 * Resolve a list of references to absolute URLs.
	 *
	 * @param string[] $refs References.
	 * @param string   $base Base URL.
	 * @return string[]
	 */
	private function resolve_all( array $refs, $base ) {
		$out = array();
		foreach ( $refs as $ref ) {
			$abs = Url_Helper::resolve( $ref, $base );
			if ( $abs ) {
				$out[] = $abs;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Guess whether a URL is an asset rather than a page.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public function looks_like_asset( $url ) {
		$path = Url_Helper::path( $url );
		if ( preg_match( '#/(wp-content|wp-includes)/#', $path ) && ! preg_match( '#/wp-includes/(wlwmanifest|xmlrpc)#', $path ) ) {
			return true;
		}
		return (bool) preg_match( '/\.(css|js|mjs|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|otf|eot|mp4|webm|mp3|ogg|wav|pdf|zip|json|map)$/i', $path );
	}

	/**
	 * Rewrite URLs throughout a document.
	 *
	 * @param \DOMDocument $doc       Document.
	 * @param string       $base_url  Base URL for resolution.
	 * @param string       $from_file File being written.
	 */
	private function rewrite_document( \DOMDocument $doc, $base_url, $from_file ) {
		$xpath = new \DOMXPath( $doc );

		// Asset attributes.
		$asset_queries = array(
			'//link[@href]'             => 'href',
			'//script[@src]'            => 'src',
			'//img[@src]'               => 'src',
			'//img[@data-src]'          => 'data-src',
			'//img[@data-lazy-src]'     => 'data-lazy-src',
			'//img[@data-original]'     => 'data-original',
			'//source[@src]'            => 'src',
			'//video[@src]'             => 'src',
			'//video[@poster]'          => 'poster',
			'//video[@data-src]'        => 'data-src',
			'//audio[@src]'             => 'src',
			'//track[@src]'             => 'src',
			'//embed[@src]'             => 'src',
			'//object[@data]'           => 'data',
			'//input[@type="image"][@src]' => 'src',
		);
		foreach ( $asset_queries as $query => $attr ) {
			foreach ( $xpath->query( $query ) as $el ) {
				if ( 'link' === strtolower( $el->nodeName ) ) {
					$rels = preg_split( '/\s+/', strtolower( trim( $el->getAttribute( 'rel' ) ) ) );
					$is_asset_rel = (bool) array_intersect( $rels, array( 'stylesheet', 'icon', 'shortcut', 'apple-touch-icon', 'apple-touch-icon-precomposed', 'mask-icon', 'preload', 'modulepreload', 'manifest', 'prefetch' ) );
					if ( ! $is_asset_rel ) {
						continue; // Canonical, alternate, etc. handled as pages below.
					}
				}
				if ( 'iframe' === strtolower( $el->nodeName ) ) {
					continue;
				}
				$this->rewrite_attr( $el, $attr, $base_url, $from_file, 'asset' );
			}
		}

		foreach ( $xpath->query( '//*[@srcset or @data-srcset or @data-lazy-srcset]' ) as $el ) {
			foreach ( array( 'srcset', 'data-srcset', 'data-lazy-srcset' ) as $attr ) {
				if ( ! $el->hasAttribute( $attr ) ) {
					continue;
				}
				$candidates = Asset_Extractor::parse_srcset( $el->getAttribute( $attr ) );
				foreach ( $candidates as &$c ) {
					$new = $this->rewrite_ref( $c['url'], $base_url, $from_file, 'asset' );
					if ( null !== $new ) {
						$c['url'] = $new;
					}
				}
				unset( $c );
				$el->setAttribute( $attr, Asset_Extractor::build_srcset( $candidates ) );
			}
		}

		foreach ( $xpath->query( '//meta[@property="og:image" or @property="og:image:url" or @name="twitter:image" or @name="msapplication-TileImage"][@content]' ) as $meta ) {
			$this->rewrite_attr( $meta, 'content', $base_url, $from_file, 'asset' );
		}

		// Page attributes.
		foreach ( $this->page_attrs as $tag => $attrs ) {
			foreach ( $attrs as $attr ) {
				foreach ( $xpath->query( '//' . $tag . '[@' . $attr . ']' ) as $el ) {
					if ( 'link' === $tag ) {
						$rels = preg_split( '/\s+/', strtolower( trim( $el->getAttribute( 'rel' ) ) ) );
						if ( array_intersect( $rels, array( 'stylesheet', 'icon', 'shortcut', 'apple-touch-icon', 'apple-touch-icon-precomposed', 'mask-icon', 'preload', 'modulepreload', 'manifest', 'prefetch' ) ) ) {
							continue;
						}
						if ( array_intersect( $rels, array( 'dns-prefetch', 'preconnect' ) ) ) {
							continue;
						}
					}
					if ( 'form' === $tag && ! empty( $this->options['keep_form_actions'] ) ) {
						continue;
					}
					$this->rewrite_attr( $el, $attr, $base_url, $from_file, 'page' );
				}
			}
		}

		// Inline styles.
		foreach ( $xpath->query( '//*[@style]' ) as $el ) {
			$el->setAttribute( 'style', $this->rewrite_css( $el->getAttribute( 'style' ), $base_url, $from_file ) );
		}
		foreach ( $xpath->query( '//style' ) as $style ) {
			$css = $this->rewrite_css( $style->textContent, $base_url, $from_file );
			while ( $style->firstChild ) {
				$style->removeChild( $style->firstChild );
			}
			$style->appendChild( $doc->createTextNode( $css ) );
		}
	}

	/**
	 * Rewrite a single attribute.
	 *
	 * @param \DOMElement $el        Element.
	 * @param string      $attr      Attribute name.
	 * @param string      $base_url  Base URL.
	 * @param string      $from_file Containing file.
	 * @param string      $kind      asset|page.
	 */
	private function rewrite_attr( \DOMElement $el, $attr, $base_url, $from_file, $kind ) {
		$value = $el->getAttribute( $attr );
		$new   = $this->rewrite_ref( $value, $base_url, $from_file, $kind );
		if ( null !== $new ) {
			$el->setAttribute( $attr, $new );
		}
	}

	/**
	 * Rewrite one reference, returning null if it should stay unchanged.
	 *
	 * @param string $ref       Reference.
	 * @param string $base_url  Base URL.
	 * @param string $from_file Containing file.
	 * @param string $kind      asset|page.
	 * @return string|null
	 */
	public function rewrite_ref( $ref, $base_url, $from_file, $kind = 'page' ) {
		$ref = trim( (string) $ref );
		if ( Url_Helper::is_ignorable( $ref ) ) {
			return null;
		}
		$abs = Url_Helper::resolve( $ref, $base_url );
		if ( ! $abs ) {
			return null;
		}
		$internal = $this->mapper->is_internal( $abs );
		$extra    = ! $internal && $this->mapper->is_extra_host( $abs );
		if ( ! $internal && ! $extra ) {
			return null;
		}
		if ( $extra || 'asset' === $kind || $this->looks_like_asset( $abs ) ) {
			return $this->mapper->rewrite_asset_url( $abs, $from_file );
		}
		$new = $this->mapper->rewrite_page_url( $abs, $from_file );
		if ( null !== $new && '#' === $ref[0] ) {
			return null;
		}
		// Preserve a leading fragment-only? handled above.
		return $new;
	}

	/**
	 * Rewrite url(...) and @import references inside CSS.
	 *
	 * @param string $css          CSS text.
	 * @param string $base_url     Base URL the CSS is relative to.
	 * @param string $from_file    File containing (or being) the CSS.
	 * @return string
	 */
	public function rewrite_css( $css, $base_url, $from_file ) {
		$self = $this;
		$css  = preg_replace_callback(
			'/url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)"\'\s]*))\s*\)/i',
			static function ( $m ) use ( $self, $base_url, $from_file ) {
				$quote = '';
				if ( isset( $m[1] ) && '' !== $m[1] ) {
					$u     = $m[1];
					$quote = '"';
				} elseif ( isset( $m[2] ) && '' !== $m[2] ) {
					$u     = $m[2];
					$quote = "'";
				} else {
					$u = isset( $m[3] ) ? $m[3] : '';
				}
				$new = $self->rewrite_ref( $u, $base_url, $from_file, 'asset' );
				if ( null === $new ) {
					return $m[0];
				}
				return 'url(' . $quote . $new . $quote . ')';
			},
			(string) $css
		);
		$css = preg_replace_callback(
			'/@import\s+(["\'])([^"\']+)\1/i',
			static function ( $m ) use ( $self, $base_url, $from_file ) {
				$new = $self->rewrite_ref( $m[2], $base_url, $from_file, 'asset' );
				return null === $new ? $m[0] : '@import ' . $m[1] . $new . $m[1];
			},
			$css
		);
		return $css;
	}
}
