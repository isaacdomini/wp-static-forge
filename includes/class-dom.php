<?php
/**
 * DOM helpers with safe UTF-8 handling.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

/**
 * Loads and serializes HTML documents consistently.
 */
class Dom {

	/**
	 * Whether each loaded document originally had a doctype.
	 *
	 * @var array<int,bool>
	 */
	private static $doctypes = array();

	/**
	 * Parse an HTML string into a DOMDocument.
	 *
	 * A leading XML encoding declaration forces libxml to treat the input as
	 * UTF-8 even when the document lacks a charset meta tag.
	 *
	 * @param string $html HTML source.
	 * @return \DOMDocument
	 */
	public static function load( $html ) {
		$doc      = new \DOMDocument( '1.0', 'UTF-8' );
		$previous = libxml_use_internal_errors( true );
		$html     = (string) $html;
		// Strip a BOM which would conflict with the injected declaration.
		$html = preg_replace( '/^\xEF\xBB\xBF/', '', $html );

		$has_doctype = (bool) preg_match( '/<!DOCTYPE/i', $html );
		$html        = self::normalize_void_tags( $html );

		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		// Remove the processing instruction we injected.
		$xp = new \DOMXPath( $doc );
		foreach ( $xp->query( '//processing-instruction("xml")' ) as $pi ) {
			if ( $pi->parentNode ) {
				$pi->parentNode->removeChild( $pi );
			}
		}
		self::$doctypes[ spl_object_id( $doc ) ] = $has_doctype;
		return $doc;
	}

	/**
	 * libxml's HTML parser does not treat HTML5 void elements such as <source>,
	 * <embed>, <track> and <wbr> as void, so following markup would be nested
	 * inside them. Make those tags self-closing before parsing (outside raw
	 * text elements such as script, style and textarea).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function normalize_void_tags( $html ) {
		$parts = preg_split( '#(<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<textarea\b[^>]*>.*?</textarea\s*>|<!--.*?-->)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return $html;
		}
		foreach ( $parts as $i => $part ) {
			if ( 1 === $i % 2 ) {
				continue; // Raw text / comment.
			}
			$parts[ $i ] = preg_replace_callback(
				'#<(source|embed|track|wbr|command|keygen)\b((?:"[^"]*"|\'[^\']*\'|[^>"\'])*?)\s*/?>#i',
				static function ( $m ) {
					return '<' . $m[1] . rtrim( $m[2] ) . ' />';
				},
				$part
			);
		}
		return implode( '', $parts );
	}

	/**
	 * Serialize a document back to HTML, preserving the doctype and decoding
	 * the non-ASCII entities libxml emits, while keeping HTML-significant
	 * entities (&amp; &lt; &gt; &quot;) intact.
	 *
	 * @param \DOMDocument $doc Document.
	 * @return string
	 */
	public static function save( \DOMDocument $doc ) {
		$doctype = '';
		$id           = spl_object_id( $doc );
		$keep_doctype = ! isset( self::$doctypes[ $id ] ) || self::$doctypes[ $id ];
		if ( $doc->doctype && $keep_doctype ) {
			$doctype = '<!DOCTYPE ' . $doc->doctype->name;
			if ( $doc->doctype->publicId ) {
				$doctype .= ' PUBLIC "' . $doc->doctype->publicId . '"';
				if ( $doc->doctype->systemId ) {
					$doctype .= ' "' . $doc->doctype->systemId . '"';
				}
			} elseif ( $doc->doctype->systemId ) {
				$doctype .= ' SYSTEM "' . $doc->doctype->systemId . '"';
			}
			$doctype .= '>' . "\n";
		}

		$html = '';
		foreach ( $doc->childNodes as $child ) {
			if ( XML_DOCUMENT_TYPE_NODE === $child->nodeType ) {
				continue;
			}
			$html .= $doc->saveHTML( $child );
		}

		$html = preg_replace( '#</(source|embed|track|wbr|img|br|hr|input|meta|link|col|param|area|base)>#i', '', $html );
		return $doctype . self::decode_entities( $html );
	}

	/**
	 * Decode numeric and named entities except the five XML predefined ones.
	 *
	 * @param string $html Serialized HTML.
	 * @return string
	 */
	public static function decode_entities( $html ) {
		return preg_replace_callback(
			'/&(#x[0-9a-fA-F]+|#[0-9]+|[a-zA-Z][a-zA-Z0-9]+);/',
			static function ( $m ) {
				$entity = $m[1];
				if ( in_array( strtolower( $entity ), array( 'amp', 'lt', 'gt', 'quot', 'apos' ), true ) ) {
					return $m[0];
				}
				if ( '#' === $entity[0] ) {
					$code = ( 'x' === strtolower( $entity[1] ) ) ? hexdec( substr( $entity, 2 ) ) : (int) substr( $entity, 1 );
					if ( $code < 0x80 || $code > 0x10FFFF || ( $code >= 0xD800 && $code <= 0xDFFF ) ) {
						return $m[0];
					}
					return self::chr_utf8( $code );
				}
				$decoded = html_entity_decode( $m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				if ( $decoded === $m[0] ) {
					return $m[0];
				}
				// Never let decoding re-introduce markup characters.
				if ( preg_match( '/[<>&"\']/', $decoded ) ) {
					return $m[0];
				}
				return $decoded;
			},
			$html
		);
	}

	/**
	 * Convert a Unicode code point to UTF-8.
	 *
	 * @param int $code Code point.
	 * @return string
	 */
	private static function chr_utf8( $code ) {
		if ( function_exists( 'mb_chr' ) ) {
			return mb_chr( $code, 'UTF-8' );
		}
		return html_entity_decode( '&#' . $code . ';', ENT_NOQUOTES, 'UTF-8' );
	}

	/**
	 * Get the inner HTML of an element.
	 *
	 * @param \DOMNode $node Element.
	 * @return string
	 */
	public static function inner_html( \DOMNode $node ) {
		$html = '';
		foreach ( $node->childNodes as $child ) {
			$html .= $node->ownerDocument->saveHTML( $child );
		}
		return self::decode_entities( $html );
	}

	/**
	 * Replace the children of an element with parsed HTML (or nothing).
	 *
	 * @param \DOMElement $node Element.
	 * @param string      $html New inner HTML.
	 */
	public static function set_inner_html( \DOMElement $node, $html ) {
		while ( $node->firstChild ) {
			$node->removeChild( $node->firstChild );
		}
		if ( '' === trim( (string) $html ) ) {
			return;
		}
		$fragment_doc = self::load( '<!DOCTYPE html><html><body><div id="wpsf-fragment-root">' . $html . '</div></body></html>' );
		$root         = $fragment_doc->getElementById( 'wpsf-fragment-root' );
		if ( ! $root ) {
			return;
		}
		foreach ( iterator_to_array( $root->childNodes ) as $child ) {
			$node->appendChild( $node->ownerDocument->importNode( $child, true ) );
		}
	}

	/**
	 * Whether an element is a void (empty) HTML element.
	 *
	 * @param \DOMNode $node Node.
	 * @return bool
	 */
	public static function is_void( \DOMNode $node ) {
		static $void = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );
		return XML_ELEMENT_NODE === $node->nodeType && in_array( strtolower( $node->nodeName ), $void, true );
	}
}
