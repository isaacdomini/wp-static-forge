<?php
/**
 * Maps site URLs to static file paths and computes rewritten references.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

/**
 * URL -> file mapping and link rewriting for the three URL modes.
 */
class Path_Mapper {

	const MODE_RELATIVE = 'relative';
	const MODE_ROOT     = 'root';
	const MODE_ABSOLUTE = 'absolute';

	/**
	 * Site origin, e.g. https://example.com (no trailing slash).
	 *
	 * @var string
	 */
	private $origin;

	/**
	 * Host key of the site.
	 *
	 * @var string
	 */
	private $host_key;

	/**
	 * Path prefix if WordPress is installed in a subdirectory ('' or '/blog').
	 *
	 * @var string
	 */
	private $prefix;

	/**
	 * Additional host keys treated as internal (e.g. CDN hosts for assets).
	 *
	 * @var string[]
	 */
	private $extra_hosts = array();

	/**
	 * URL mode.
	 *
	 * @var string
	 */
	private $mode;

	/**
	 * Destination base URL for absolute mode, e.g. https://user.github.io/repo.
	 *
	 * @var string
	 */
	private $base_url;

	/**
	 * Whether pretty permalinks are enabled.
	 *
	 * @var bool
	 */
	private $pretty;

	/**
	 * Constructor.
	 *
	 * @param string $home_url   Home URL of the site.
	 * @param array  $options    { mode, base_url, pretty, extra_hosts }.
	 */
	public function __construct( $home_url, array $options = array() ) {
		$p            = Url_Helper::parse( $home_url );
		$scheme       = isset( $p['scheme'] ) ? strtolower( $p['scheme'] ) : 'http';
		$this->host_key = Url_Helper::host_key( $p );
		$this->origin = $scheme . '://' . $this->host_key;
		$this->prefix = isset( $p['path'] ) ? '/' . trim( $p['path'], '/' ) : '';
		if ( '/' === $this->prefix ) {
			$this->prefix = '';
		}
		$this->mode     = isset( $options['mode'] ) && in_array( $options['mode'], array( self::MODE_RELATIVE, self::MODE_ROOT, self::MODE_ABSOLUTE ), true ) ? $options['mode'] : self::MODE_RELATIVE;
		$this->base_url = isset( $options['base_url'] ) ? rtrim( (string) $options['base_url'], '/' ) : '';
		$this->pretty   = ! isset( $options['pretty'] ) || (bool) $options['pretty'];
		if ( ! empty( $options['extra_hosts'] ) && is_array( $options['extra_hosts'] ) ) {
			foreach ( $options['extra_hosts'] as $h ) {
				$this->extra_hosts[] = strtolower( trim( $h ) );
			}
		}
	}

	/**
	 * Site origin.
	 *
	 * @return string
	 */
	public function origin() {
		return $this->origin;
	}

	/**
	 * Home URL (origin + prefix).
	 *
	 * @return string
	 */
	public function home_url() {
		return $this->origin . $this->prefix . '/';
	}

	/**
	 * URL mode.
	 *
	 * @return string
	 */
	public function mode() {
		return $this->mode;
	}

	/**
	 * Whether an absolute URL belongs to this site.
	 *
	 * @param string $url Absolute URL.
	 * @return bool
	 */
	public function is_internal( $url ) {
		$p = Url_Helper::parse( $url );
		if ( empty( $p['host'] ) ) {
			return false;
		}
		if ( isset( $p['scheme'] ) && ! in_array( strtolower( $p['scheme'] ), array( 'http', 'https' ), true ) ) {
			return false;
		}
		return Url_Helper::host_key( $p ) === $this->host_key;
	}

	/**
	 * Whether an absolute URL is on an additional asset host.
	 *
	 * @param string $url Absolute URL.
	 * @return bool
	 */
	public function is_extra_host( $url ) {
		$p = Url_Helper::parse( $url );
		return ! empty( $p['host'] ) && in_array( Url_Helper::host_key( $p ), $this->extra_hosts, true );
	}

	/**
	 * Path of a URL relative to the site root (prefix stripped), starting with '/'.
	 *
	 * @param string $url Absolute URL.
	 * @return string|null
	 */
	public function site_path( $url ) {
		$path = Url_Helper::path( $url );
		if ( '' !== $this->prefix ) {
			if ( $path === $this->prefix ) {
				$path = '/';
			} elseif ( 0 === strpos( $path, $this->prefix . '/' ) ) {
				$path = substr( $path, strlen( $this->prefix ) );
			}
		}
		return $path;
	}

	/**
	 * Relative file path (no leading slash) where the HTML for a page URL is stored.
	 *
	 * Examples (pretty permalinks):
	 *   /                  -> index.html
	 *   /about/            -> about/index.html
	 *   /feed/             -> feed/index.xml
	 *   /wp-sitemap.xml    -> wp-sitemap.xml
	 *   /style.css         -> style.css
	 *
	 * @param string $url Absolute page URL.
	 * @return string|null
	 */
	public function page_file( $url ) {
		$p    = Url_Helper::parse( $url );
		$path = $this->site_path( $url );
		$rel  = Url_Helper::safe_relative_path( $path );
		if ( null === $rel ) {
			return null;
		}

		$query = isset( $p['query'] ) ? $p['query'] : '';
		if ( '' !== $query && ! $this->pretty ) {
			// Plain permalinks: /?p=123, /?page_id=2, /?cat=3 ...
			parse_str( $query, $q );
			$slug = array();
			foreach ( $q as $k => $v ) {
				if ( is_scalar( $v ) ) {
					$slug[] = sanitize_slug( $k . '-' . $v );
				}
			}
			$base = '' === $rel ? '' : rtrim( $rel, '/' ) . '/';
			return $base . ( $slug ? implode( '_', $slug ) : 'index' ) . '.html';
		}
		if ( '' !== $query ) {
			// Pretty permalinks: query args such as ?replytocom=1 do not change the
			// underlying page, so map to the page itself.
			if ( '' === $rel ) {
				return 'index.html';
			}
			if ( preg_match( '/\.(xml|xsl|txt|json)$/i', $rel ) ) {
				return $rel;
			}
			return rtrim( $rel, '/' ) . '/index.' . ( $this->is_feed_path( $path ) ? 'xml' : 'html' );
		}

		if ( '' === $rel ) {
			return 'index.html';
		}
		if ( preg_match( '/\.(xml|xsl|txt|json|html?)$/i', $rel ) ) {
			return $rel;
		}
		if ( preg_match( '/\.[a-z0-9]{2,5}$/i', $rel ) && ! preg_match( '#/$#', $path ) ) {
			// Looks like a file with another extension (e.g. .php) - keep as asset-like file.
			return $rel;
		}
		return rtrim( $rel, '/' ) . '/index.' . ( $this->is_feed_path( $path ) ? 'xml' : 'html' );
	}

	/**
	 * Whether a path is a feed.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public function is_feed_path( $path ) {
		return (bool) preg_match( '#/feed(/|$)|/feed$#', $path );
	}

	/**
	 * Relative file path for an asset URL.
	 *
	 * @param string $url Absolute asset URL.
	 * @return string|null
	 */
	public function asset_file( $url ) {
		$p = Url_Helper::parse( $url );
		if ( $this->is_extra_host( $url ) ) {
			$rel = Url_Helper::safe_relative_path( Url_Helper::path( $url ) );
			if ( null === $rel || '' === $rel ) {
				return null;
			}
			return '_cdn/' . Url_Helper::host_key( $p ) . '/' . $rel;
		}
		$rel = Url_Helper::safe_relative_path( $this->site_path( $url ) );
		if ( null === $rel || '' === $rel ) {
			return null;
		}
		if ( '/' === substr( Url_Helper::path( $url ), -1 ) ) {
			$rel .= '/index.html';
		}
		if ( ! empty( $p['query'] ) && preg_match( '/\.php$/i', $rel ) ) {
			// e.g. dynamic CSS from admin-ajax/plugins: give a unique name.
			$rel = preg_replace( '/\.php$/i', '-' . substr( md5( $p['query'] ), 0, 8 ) . '.php', $rel );
		}
		return $rel;
	}

	/**
	 * Directory (site path, starting and ending with '/') that contains a file.
	 *
	 * @param string $file Relative file path.
	 * @return string
	 */
	public static function dir_of( $file ) {
		$dir = dirname( '/' . $file );
		return rtrim( $dir, '/' ) . '/';
	}

	/**
	 * Build the rewritten reference to a target file from the file being written.
	 *
	 * @param string $target_file Target relative file path ('' for site root).
	 * @param string $from_file   Relative file path of the document containing the reference.
	 * @param bool   $directory   Whether the target is a directory URL (keep trailing slash, drop index.html).
	 * @param string $suffix      Query/fragment suffix to append.
	 * @return string
	 */
	public function link_to( $target_file, $from_file, $directory = false, $suffix = '' ) {
		$target = $target_file;
		if ( $directory ) {
			$target = preg_replace( '#(^|/)index\.html$#', '$1', $target );
			if ( '' !== $target && '/' !== substr( $target, -1 ) ) {
				$target .= '/';
			}
		}

		switch ( $this->mode ) {
			case self::MODE_ROOT:
				$base = $this->root_prefix();
				return $base . '/' . $target . $suffix;
			case self::MODE_ABSOLUTE:
				if ( '' !== $this->base_url ) {
					return $this->base_url . '/' . $target . $suffix;
				}
				return '/' . $target . $suffix;
			case self::MODE_RELATIVE:
			default:
				$rel = Url_Helper::relative_path( self::dir_of( $from_file ), '/' . $target );
				return $rel . $suffix;
		}
	}

	/**
	 * Path prefix of the destination base URL (for root-relative mode on project pages).
	 *
	 * @return string
	 */
	private function root_prefix() {
		if ( '' === $this->base_url ) {
			return '';
		}
		$path = Url_Helper::path( $this->base_url );
		return rtrim( $path, '/' );
	}

	/**
	 * Rewrite an internal page URL reference.
	 *
	 * @param string $abs_url   Absolute target URL.
	 * @param string $from_file File containing the reference.
	 * @return string|null Rewritten URL or null if it cannot be mapped.
	 */
	public function rewrite_page_url( $abs_url, $from_file ) {
		$file = $this->page_file( $abs_url );
		if ( null === $file ) {
			return null;
		}
		$p      = Url_Helper::parse( $abs_url );
		$path   = Url_Helper::path( $abs_url );
		$is_dir = '/' === substr( $path, -1 ) || ( '' !== $this->prefix && $path === $this->prefix );
		if ( ! preg_match( '#(^|/)index\.html$#', $file ) ) {
			// Feeds and XML/text files are files, not directories, even if the URL ends with a slash.
			$is_dir = false;
		}
		$suffix = '';
		if ( ! empty( $p['query'] ) && $this->pretty && 'index.html' === basename( $file ) ) {
			// Query args are not meaningful for static page files.
		} elseif ( ! empty( $p['query'] ) && preg_match( '/\.(xml|txt|json)$/i', $file ) ) {
			$suffix .= '?' . $p['query'];
		}
		if ( isset( $p['fragment'] ) && '' !== $p['fragment'] ) {
			$suffix .= '#' . $p['fragment'];
		}
		return $this->link_to( $file, $from_file, $is_dir, $suffix );
	}

	/**
	 * Rewrite an asset URL reference.
	 *
	 * @param string $abs_url   Absolute asset URL.
	 * @param string $from_file File containing the reference.
	 * @return string|null
	 */
	public function rewrite_asset_url( $abs_url, $from_file ) {
		$file = $this->asset_file( $abs_url );
		if ( null === $file ) {
			return null;
		}
		$p      = Url_Helper::parse( $abs_url );
		$suffix = '';
		if ( ! empty( $p['query'] ) && ! preg_match( '/\.php/i', $file ) ) {
			$suffix .= '?' . $p['query'];
		}
		if ( isset( $p['fragment'] ) && '' !== $p['fragment'] ) {
			$suffix .= '#' . $p['fragment'];
		}
		return $this->link_to( $file, $from_file, false, $suffix );
	}
}

/**
 * Slugify helper used by the mapper (kept local to avoid WP dependency).
 *
 * @param string $value Value.
 * @return string
 */
function sanitize_slug( $value ) {
	$value = strtolower( rawurldecode( (string) $value ) );
	$value = preg_replace( '/[^a-z0-9_-]+/', '-', $value );
	return trim( $value, '-' );
}
