<?php
/**
 * Finds asset references in HTML and CSS.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

/**
 * Extracts asset URLs from HTML documents and CSS text.
 */
class Asset_Extractor {

	/**
	 * Link rel values that reference downloadable assets.
	 *
	 * @var string[]
	 */
	private static $asset_rels = array( 'stylesheet', 'icon', 'shortcut', 'apple-touch-icon', 'apple-touch-icon-precomposed', 'mask-icon', 'preload', 'modulepreload', 'manifest', 'prefetch' );

	/**
	 * Extract asset references from a document.
	 *
	 * @param \DOMDocument $doc Document.
	 * @return string[] Raw URL references (as they appear, entities decoded).
	 */
	public static function from_document( \DOMDocument $doc ) {
		$xpath = new \DOMXPath( $doc );
		$urls  = array();

		$add = static function ( $value ) use ( &$urls ) {
			$value = trim( html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			if ( '' !== $value && ! Url_Helper::is_ignorable( $value ) ) {
				$urls[] = $value;
			}
		};

		foreach ( $xpath->query( '//link[@href]' ) as $link ) {
			$rels = preg_split( '/\s+/', strtolower( trim( $link->getAttribute( 'rel' ) ) ) );
			if ( array_intersect( $rels, self::$asset_rels ) ) {
				$add( $link->getAttribute( 'href' ) );
			}
		}

		$attrs = array(
			'//script[@src]'                                  => array( 'src' ),
			'//img'                                           => array( 'src', 'data-src', 'data-lazy-src', 'data-original' ),
			'//source'                                        => array( 'src' ),
			'//video'                                         => array( 'src', 'poster', 'data-src' ),
			'//audio'                                         => array( 'src' ),
			'//track[@src]'                                   => array( 'src' ),
			'//embed[@src]'                                   => array( 'src' ),
			'//object[@data]'                                 => array( 'data' ),
			'//input[@type="image"][@src]'                    => array( 'src' ),
			'//*[local-name()="image"]'                       => array( 'href', 'xlink:href' ),
			'//use'                                           => array( 'href', 'xlink:href' ),
		);
		foreach ( $attrs as $query => $names ) {
			foreach ( $xpath->query( $query ) as $el ) {
				foreach ( $names as $name ) {
					if ( $el->hasAttribute( $name ) ) {
						$add( $el->getAttribute( $name ) );
					}
				}
			}
		}

		foreach ( $xpath->query( '//*[@srcset or @data-srcset or @data-lazy-srcset]' ) as $el ) {
			foreach ( array( 'srcset', 'data-srcset', 'data-lazy-srcset' ) as $name ) {
				if ( $el->hasAttribute( $name ) ) {
					foreach ( self::parse_srcset( $el->getAttribute( $name ) ) as $candidate ) {
						$add( $candidate['url'] );
					}
				}
			}
		}

		foreach ( $xpath->query( '//meta[@property="og:image" or @property="og:image:url" or @name="twitter:image" or @name="msapplication-TileImage"][@content]' ) as $meta ) {
			$add( $meta->getAttribute( 'content' ) );
		}

		// Inline styles and <style> blocks.
		foreach ( $xpath->query( '//*[@style]' ) as $el ) {
			foreach ( self::from_css( $el->getAttribute( 'style' ) ) as $u ) {
				$add( $u );
			}
		}
		foreach ( $xpath->query( '//style' ) as $style ) {
			foreach ( self::from_css( $style->textContent ) as $u ) {
				$add( $u );
			}
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * Extract URLs from CSS: url(...) and @import "...".
	 *
	 * @param string $css CSS text.
	 * @return string[]
	 */
	public static function from_css( $css ) {
		$urls = array();
		if ( preg_match_all( '/url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)"\'\s]*))\s*\)/i', (string) $css, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $match ) {
				$u = '';
				if ( isset( $match[1] ) && '' !== $match[1] ) {
					$u = $match[1];
				} elseif ( isset( $match[2] ) && '' !== $match[2] ) {
					$u = $match[2];
				} elseif ( isset( $match[3] ) ) {
					$u = $match[3];
				}
				$u = trim( $u );
				if ( '' !== $u && ! Url_Helper::is_ignorable( $u ) ) {
					$urls[] = $u;
				}
			}
		}
		if ( preg_match_all( '/@import\s+(?:"([^"]+)"|\'([^\']+)\')/i', (string) $css, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $match ) {
				$u = ! empty( $match[1] ) ? $match[1] : $match[2];
				if ( ! Url_Helper::is_ignorable( $u ) ) {
					$urls[] = trim( $u );
				}
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Parse a srcset attribute into candidates.
	 *
	 * @param string $srcset Srcset value.
	 * @return array[] Each: { url, descriptor }.
	 */
	public static function parse_srcset( $srcset ) {
		$srcset     = html_entity_decode( (string) $srcset, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$candidates = array();
		$len        = strlen( $srcset );
		$i          = 0;
		while ( $i < $len ) {
			// Skip whitespace and commas.
			while ( $i < $len && ( ctype_space( $srcset[ $i ] ) || ',' === $srcset[ $i ] ) ) {
				++$i;
			}
			if ( $i >= $len ) {
				break;
			}
			$start = $i;
			while ( $i < $len && ! ctype_space( $srcset[ $i ] ) ) {
				++$i;
			}
			$url = substr( $srcset, $start, $i - $start );
			// A URL ending in commas has no descriptor.
			if ( ',' === substr( $url, -1 ) ) {
				$url = rtrim( $url, ',' );
				if ( '' !== $url ) {
					$candidates[] = array(
						'url'        => $url,
						'descriptor' => '',
					);
				}
				continue;
			}
			while ( $i < $len && ctype_space( $srcset[ $i ] ) ) {
				++$i;
			}
			$dstart = $i;
			while ( $i < $len && ',' !== $srcset[ $i ] ) {
				++$i;
			}
			$descriptor = trim( substr( $srcset, $dstart, $i - $dstart ) );
			if ( '' !== $url ) {
				$candidates[] = array(
					'url'        => $url,
					'descriptor' => $descriptor,
				);
			}
		}
		return $candidates;
	}

	/**
	 * Build a srcset string from candidates.
	 *
	 * @param array[] $candidates Candidates.
	 * @return string
	 */
	public static function build_srcset( array $candidates ) {
		$parts = array();
		foreach ( $candidates as $c ) {
			$parts[] = '' !== $c['descriptor'] ? $c['url'] . ' ' . $c['descriptor'] : $c['url'];
		}
		return implode( ', ', $parts );
	}

	/**
	 * Whether a URL likely points to a CSS file.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_css( $url ) {
		return (bool) preg_match( '/\.css$/i', Url_Helper::path( $url ) );
	}

	/**
	 * Extract internal page links from a document (anchors, area).
	 *
	 * @param \DOMDocument $doc Document.
	 * @return string[]
	 */
	public static function links_from_document( \DOMDocument $doc ) {
		$xpath = new \DOMXPath( $doc );
		$links = array();
		foreach ( $xpath->query( '//a[@href] | //area[@href] | //iframe[@src]' ) as $el ) {
			$href = $el->hasAttribute( 'href' ) ? $el->getAttribute( 'href' ) : $el->getAttribute( 'src' );
			$href = trim( html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			if ( '' !== $href && ! Url_Helper::is_ignorable( $href ) ) {
				$links[] = $href;
			}
		}
		return array_values( array_unique( $links ) );
	}
}
