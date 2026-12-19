<?php
/**
 * URL parsing, resolution and normalization helpers.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

/**
 * Pure URL utilities (no WordPress dependencies).
 */
class Url_Helper {

	/**
	 * Whether a reference is something we never rewrite or fetch.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_ignorable( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || '#' === $url[0] ) {
			return true;
		}
		return (bool) preg_match( '#^(data|mailto|tel|sms|javascript|blob|about|ftp|skype|whatsapp|intent|magnet):#i', $url );
	}

	/**
	 * Split a URL into components (subset of parse_url, tolerant).
	 *
	 * @param string $url URL.
	 * @return array
	 */
	public static function parse( $url ) {
		$parts = parse_url( html_entity_decode( trim( (string) $url ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return is_array( $parts ) ? $parts : array();
	}

	/**
	 * Resolve a possibly relative reference against a base URL.
	 *
	 * @param string $ref  Reference.
	 * @param string $base Absolute base URL.
	 * @return string|null Absolute URL, or null if not resolvable/ignorable.
	 */
	public static function resolve( $ref, $base ) {
		$ref = trim( html_entity_decode( (string) $ref, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( self::is_ignorable( $ref ) ) {
			return null;
		}
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://#i', $ref ) ) {
			return $ref;
		}
		$b = self::parse( $base );
		if ( empty( $b['scheme'] ) || empty( $b['host'] ) ) {
			return null;
		}
		$origin = strtolower( $b['scheme'] ) . '://' . strtolower( $b['host'] ) . ( isset( $b['port'] ) ? ':' . $b['port'] : '' );

		if ( 0 === strpos( $ref, '//' ) ) {
			return strtolower( $b['scheme'] ) . ':' . $ref;
		}

		// Separate fragment/query.
		$fragment = '';
		$hash     = strpos( $ref, '#' );
		if ( false !== $hash ) {
			$fragment = substr( $ref, $hash );
			$ref      = substr( $ref, 0, $hash );
		}

		if ( '' === $ref ) {
			return null;
		}

		if ( '/' === $ref[0] ) {
			$path  = $ref;
			$query = '';
			$q     = strpos( $path, '?' );
			if ( false !== $q ) {
				$query = substr( $path, $q );
				$path  = substr( $path, 0, $q );
			}
			return $origin . self::remove_dot_segments( $path ) . $query . $fragment;
		}

		$query = '';
		$path  = $ref;
		if ( '?' === $ref[0] ) {
			$base_path = isset( $b['path'] ) && '' !== $b['path'] ? $b['path'] : '/';
			return $origin . $base_path . $ref . $fragment;
		}
		$q = strpos( $path, '?' );
		if ( false !== $q ) {
			$query = substr( $path, $q );
			$path  = substr( $path, 0, $q );
		}
		$base_path = isset( $b['path'] ) && '' !== $b['path'] ? $b['path'] : '/';
		$dir       = substr( $base_path, 0, strrpos( $base_path, '/' ) + 1 );
		if ( '' === $dir ) {
			$dir = '/';
		}
		return $origin . self::remove_dot_segments( $dir . $path ) . $query . $fragment;
	}

	/**
	 * RFC 3986 dot-segment removal.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function remove_dot_segments( $path ) {
		$trailing = ( '/' === substr( $path, -1 ) ) || (bool) preg_match( '#/\.\.?$#', $path );
		$out      = array();
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '.' === $segment ) {
				continue;
			}
			if ( '..' === $segment ) {
				array_pop( $out );
				continue;
			}
			$out[] = $segment;
		}
		$result = implode( '/', $out );
		if ( '' === $result || '/' !== $result[0] ) {
			$result = '/' . ltrim( $result, '/' );
		}
		if ( $trailing && '/' !== substr( $result, -1 ) ) {
			$result .= '/';
		}
		return $result;
	}

	/**
	 * Normalize host (lowercase, drop default ports) for comparisons.
	 *
	 * @param array $parts Parsed URL.
	 * @return string host[:port]
	 */
	public static function host_key( array $parts ) {
		if ( empty( $parts['host'] ) ) {
			return '';
		}
		$host = strtolower( $parts['host'] );
		if ( isset( $parts['port'] ) ) {
			$scheme  = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
			$default = ( 'https' === $scheme && 443 === (int) $parts['port'] ) || ( 'http' === $scheme && 80 === (int) $parts['port'] );
			if ( ! $default ) {
				$host .= ':' . $parts['port'];
			}
		}
		return $host;
	}

	/**
	 * Canonical string for an absolute URL used as a queue key.
	 * Drops fragments, lowercases scheme/host, normalizes empty path.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function normalize( $url ) {
		$p = self::parse( $url );
		if ( empty( $p['host'] ) ) {
			return (string) $url;
		}
		$scheme = isset( $p['scheme'] ) ? strtolower( $p['scheme'] ) : 'http';
		$path   = isset( $p['path'] ) && '' !== $p['path'] ? $p['path'] : '/';
		$path   = self::remove_dot_segments( $path );
		$out    = $scheme . '://' . self::host_key( $p ) . $path;
		if ( isset( $p['query'] ) && '' !== $p['query'] ) {
			$out .= '?' . $p['query'];
		}
		return $out;
	}

	/**
	 * Get path of URL, defaulting to '/'.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function path( $url ) {
		$p = self::parse( $url );
		return isset( $p['path'] ) && '' !== $p['path'] ? $p['path'] : '/';
	}

	/**
	 * Compute a relative path from a directory to a target path.
	 * Both are absolute ("/a/b/") site paths without leading scheme.
	 *
	 * @param string $from_dir Directory path ending in '/'. e.g. "/blog/post/".
	 * @param string $to       Target path e.g. "/about/index.html".
	 * @return string
	 */
	public static function relative_path( $from_dir, $to ) {
		$from_parts = array_values( array_filter( explode( '/', trim( $from_dir, '/' ) ), 'strlen' ) );
		$to_parts   = array_values( array_filter( explode( '/', ltrim( $to, '/' ) ), 'strlen' ) );
		$trailing   = '/' === substr( $to, -1 );

		// For directory targets every segment is a directory name and may be shared.
		$keep = $trailing ? 0 : 1;
		while ( count( $from_parts ) > 0 && count( $to_parts ) > $keep && $from_parts[0] === $to_parts[0] ) {
			array_shift( $from_parts );
			array_shift( $to_parts );
		}
		$rel = str_repeat( '../', count( $from_parts ) ) . implode( '/', $to_parts );
		if ( $trailing && '' !== $rel && '/' !== substr( $rel, -1 ) ) {
			$rel .= '/';
		}
		if ( '' === $rel ) {
			$rel = './';
		} elseif ( '.' === $rel[0] && ( ! isset( $rel[1] ) || '.' !== $rel[1] ) ) {
			$rel = './' . $rel;
		}
		return $rel;
	}

	/**
	 * Sanitize a URL path into a safe relative filesystem path.
	 * Rejects traversal; decodes percent-encoding.
	 *
	 * @param string $path URL path.
	 * @return string|null Relative path without leading slash, or null if unsafe.
	 */
	public static function safe_relative_path( $path ) {
		$path = rawurldecode( (string) $path );
		$path = str_replace( '\\', '/', $path );
		$path = preg_replace( '#/+#', '/', $path );
		$segments = array();
		foreach ( explode( '/', $path ) as $seg ) {
			if ( '' === $seg || '.' === $seg ) {
				continue;
			}
			if ( '..' === $seg ) {
				return null;
			}
			// Remove characters unsafe on common filesystems.
			$seg = preg_replace( '/[\x00-\x1F<>:"|?*]/', '_', $seg );
			$segments[] = $seg;
		}
		return implode( '/', $segments );
	}
}
